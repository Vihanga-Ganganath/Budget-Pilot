<?php
require_once APPROOT . '/Libraries/Flash.php';
require_once APPROOT . '/Libraries/CustomerSession.php';

class Controller {
    protected function beginEmailVerification(string $email, string $role): void {
        require_once APPROOT . '/Models/Shared/EmailOtp.php';
        $otp = new EmailOtp();
        $user = $otp->account($email, $role);
        if (!$user || !$user['email_verification_pending']) Redirect::to($role . '/login');
        $_SESSION['signup_verification'] = ['id' => (int)$user['id'], 'email' => $email, 'role' => $role];
        $sent = $otp->issue($user['id'], $email, 'verify_email');
        $this->signupMailNotice($sent, $otp->issueFailure());
        Redirect::to('verify-email');
    }

    protected function signupMailNotice(bool $sent, ?string $failure): void {
        $messages = [
            'cooldown' => 'Check your latest email. You can resend 60 seconds after the last request.',
            'limit' => 'Five codes were requested in 15 minutes. Please try again later.',
            'mail' => 'We could not send the email. You can retry now. If this continues, ask the administrator to check mail settings.',
            'cleanup' => 'Email sending failed and the request could not be cleared. Please contact the administrator.'
        ];
        Flash::set('signup_notice', $sent ? 'Check your email for the latest six-digit code.'
            : ($messages[$failure] ?? 'Could not issue a code. Please try again later.'));
    }

    private const MODEL_FILES = [
        'AdminDashboard' => 'Admin/AdminDashboard.php',
        'AdminProductModeration' => 'Admin/AdminProductModeration.php',
        'AdminReports' => 'Admin/AdminReports.php',
        'BudgetModel' => 'Customer/BudgetModel.php',
        'CartModel' => 'Customer/CartModel.php',
        'CustomerAuth' => 'Customer/CustomerAuth.php',
        'CustomerSettings' => 'Customer/CustomerSettings.php',
        'ExpenseModel' => 'Customer/ExpenseModel.php',
        'Household' => 'Customer/Household.php',
        'IncomeModel' => 'Customer/IncomeModel.php',
        'Notice' => 'Shared/Notice.php',
        'Notification' => 'Shared/Notification.php',
        'Product' => 'Shared/Product.php',
        'RecommendationModel' => 'Shared/RecommendationModel.php',
        'SecurityAudit' => 'Shared/SecurityAudit.php',
        'SupplierPricing' => 'Supplier/SupplierPricing.php',
        'SupplierPromotions' => 'Supplier/SupplierPromotions.php',
        'SupplierVerification' => 'Supplier/SupplierVerification.php',
        'SupplierAnalytics' => 'Supplier/SupplierAnalytics.php',
        'User' => 'Shared/User.php',
    ];

    public function model($model) {
        if (!isset(self::MODEL_FILES[$model])) {
            throw new InvalidArgumentException('Unknown model.');
        }

        require_once APPROOT . '/Models/' . self::MODEL_FILES[$model];
        return new $model();
    }

    public function view($view, $data = []) {
        $path = APPROOT . '/Views/' . $view . '.php';
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $view) || !is_file($path)) {
            die("Error: The view '" . htmlspecialchars($view, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' does not exist.");
        }

        require_once $path;
    }
}
