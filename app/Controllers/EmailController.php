<?php
require_once APPROOT . '/Models/Shared/EmailOtp.php';

final class EmailController extends Controller {
    private const RESET_NOTICE = 'If this account is eligible, check your email for a six-digit code. Allow 60 seconds before resending.';

    public function index() {
        header('Cache-Control: no-store');
        $pending = $_SESSION['signup_verification'] ?? null;
        if (!$pending) Redirect::to('customer/login');
        $role = $pending['role'];
        $email = $pending['email'];
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $otp = new EmailOtp();
            $user = $otp->account($email, $role);
            if (!$user || (int)$user['id'] !== $pending['id'] || !$user['email_verification_pending']) {
                unset($_SESSION['signup_verification']);
                Redirect::to($role . '/login');
            }
            $action = $_POST['action'] ?? '';
            if ($action === 'resend') {
                $sent = $otp->resend($user['id'], $email, 'verify_email');
                $this->signupMailNotice($sent, $otp->issueFailure());
                Redirect::to('verify-email');
            }
            if ($action === 'verify' && $otp->verify($email, 'verify_email', $_POST['otp'] ?? '')) {
                unset($_SESSION['signup_verification']);
                Redirect::to($role . '/login?registered=1');
            }
            $error = 'Invalid or expired code. Check the latest email or request a new code.';
        }
        $this->view('customer/forgot-password', [
            'step' => 'verify', 'role' => $role, 'path' => 'verify-email',
            'notice' => Flash::pull('signup_notice'), 'error' => $error
        ]);
    }

    public function forgot($role = 'customer') {
        header('Cache-Control: no-store');
        if (!in_array($role, ['customer', 'supplier', 'admin'], true)) {
            http_response_code(404);
            return;
        }
        $path = $role === 'customer' ? 'customer/forgot' : 'email/forgot/' . $role;
        $request = $_SESSION['reset_challenge'] ?? [];
        if (($request['role'] ?? '') !== $role || ($request['until'] ?? 0) <= time()) $request = [];
        $step = !$request ? 'email' : (isset($request['verified']) ? 'password' : 'code');
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            if ($action === 'restart') {
                unset($_SESSION['reset_challenge']);
                Redirect::to($path);
            }
            $otp = new EmailOtp();
            if ($action === 'request' || ($step === 'code' && $action === 'resend')) {
                $email = $action === 'resend' ? $request['email'] :
                    (is_string($_POST['email'] ?? null) ? AccountEmail::normalize($_POST['email']) : '');
                if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = 'Enter a valid email address.';
                } else {
                    $user = $otp->account($email, $role);
                    $eligible = $user && $user['account_status'] === 'active' && !$user['email_verification_pending'];
                    // Identical browser flow for missing, ineligible, rate-limited and deliverable accounts.
                    $_SESSION['reset_challenge'] = [
                        'role' => $role, 'email' => $email, 'until' => time() + 900,
                        'id' => $eligible ? (int)$user['id'] : 0,
                        'version' => $eligible ? hash('sha256', $user['password_hash']) : ''
                    ];
                    if ($eligible) {
                        if ($action === 'resend') $otp->resend($user['id'], $email, 'password_reset');
                        else $otp->issue($user['id'], $email, 'password_reset');
                    }
                    Flash::set('reset_notice', self::RESET_NOTICE);
                    Redirect::to($path);
                }
            } elseif ($step === 'code' && $action === 'verify') {
                $user = $this->resetAccount($otp, $request);
                if ($user && $otp->verify($request['email'], 'password_reset', $_POST['otp'] ?? '')) {
                    session_regenerate_id(true);
                    $_SESSION['reset_challenge']['verified'] = true;
                    $_SESSION['reset_challenge']['until'] = time() + 600;
                    Redirect::to($path);
                }
                $error = 'Invalid or expired code. Check the latest email or request a new code.';
            } elseif ($step === 'password' && $action === 'change') {
                $user = $this->resetAccount($otp, $request);
                $new = $_POST['new_password'] ?? '';
                if (!$user) {
                    unset($_SESSION['reset_challenge']);
                    Redirect::to($path);
                }
                if (!is_string($new) || mb_strlen($new) < 8 || strlen($new) > 72 || strpos($new, "\0") !== false) {
                    $error = 'Use at least 8 characters and no more than 72 bytes.';
                } elseif ($new !== ($_POST['confirm_password'] ?? null)) {
                    $error = 'New passwords do not match.';
                } elseif (password_verify($new, $user['password_hash'])) {
                    $error = 'Choose a different password.';
                } elseif ($otp->resetPassword($user, $new)) {
                    unset($_SESSION['reset_challenge']);
                    session_regenerate_id(true);
                    Redirect::to($role . '/login?reset=1');
                } else {
                    $error = 'Password could not be changed. Request a new code.';
                }
            } else {
                $error = 'Your request expired. Please start again.';
            }
        }
        $this->view('customer/forgot-password', [
            'step' => $step, 'role' => $role, 'path' => $path,
            'notice' => Flash::pull('reset_notice'), 'error' => $error
        ]);
    }

    private function resetAccount(EmailOtp $otp, array $request) {
        $user = $otp->account($request['email'], $request['role']);
        return $user && (int)$user['id'] === $request['id'] && $user['account_status'] === 'active'
            && !$user['email_verification_pending']
            && hash_equals($request['version'], hash('sha256', $user['password_hash'])) ? $user : false;
    }
}
