<?php
require_once APPROOT . '/Libraries/CsvExport.php';

class AdminController extends Controller
{

    private const AVATAR_DIR = APPROOT . '/../public/assets/avatars/admin/';

    private $userModel;
    private $noticeModel;

    public function __construct()
    {
        $this->userModel = $this->model('User');
        $this->noticeModel = $this->model('Notice');
    }
    // Default method (If someone just types /admin)
    public function index()
    {
        $this->dashboard();
    }

    public function dashboard()
    {
        $this->requireAdmin();
        $model = $this->model('AdminDashboard');
        $data = $model->getData();
        $data['user_name'] = $_SESSION['user_name'] ?? 'Admin';
        $this->view('admin/dashboard', $data);
    }

    public function users()
    {
        $this->requireAdmin();
        $search = trim(substr((string)($_GET['q'] ?? ''), 0, 100));
        $role = (string)($_GET['role'] ?? 'all');
        $status = (string)($_GET['status'] ?? 'all');
        $limit = 10;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $stats = $this->userModel->getUserStats();
        $result = $this->userModel->searchManagedUsers($search, $role, $status, $limit, ($page - 1) * $limit);
        $pages = max(1, (int)ceil($result['total'] / $limit));
        $page = min($page, $pages);
        if ($page !== max(1, (int)($_GET['page'] ?? 1))) $result = $this->userModel->searchManagedUsers($search, $role, $status, $limit, ($page - 1) * $limit);
        $data = [
            'users'         => $result['users'],
            'stats'         => $stats,
            'current_page'  => $page,
            'total_pages'   => $pages,
            'limit'         => $limit,
            'offset'        => ($page - 1) * $limit,
            'total_users'   => $result['total'],
            'search'        => $search,
            'role_filter'   => $role,
            'status_filter' => $status,
            'flash'         => Flash::pull('admin_flash'),
            'flash_type'    => Flash::pull('admin_flash_type', 'success'),
            'modal_error'   => $_SESSION['admin_modal_error'] ?? ''
        ];

        unset($_SESSION['admin_modal_error']);
        if (empty($_SESSION['user_manage_csrf'])) $_SESSION['user_manage_csrf'] = bin2hex(random_bytes(32));
        $this->view('admin/admin_user_management', $data);
    }

    public function manageUser()
    {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['user_manage_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403);
            exit('Invalid request or security token.');
        }
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $action = (string)($_POST['action'] ?? '');
        $existing = $id ? $this->userModel->findManagedUser($id) : false;
        $message = 'User not found.';
        $type = 'error';
        if ($existing) {
            try {
                if ($action === 'update') {
                    // Account roles are immutable through User Management.
                    $status = $_POST['status'] ?? '';
                    if (!is_string($status) || !in_array($status, ['active', 'suspended', 'locked', 'pending'], true)) {
                        $message = 'Invalid account status.';
                    } elseif ((int)$id === (int)$_SESSION['user_id'] && $status !== 'active') {
                        $message = 'You cannot disable your own admin account.';
                    } else {
                        $this->userModel->updateManagedUser($id, $status);
                        $message = 'User status updated successfully.';
                        $type = 'success';
                    }
                } elseif ($action === 'delete') {
                    if ($existing['role'] === 'admin') $message = 'Admin accounts cannot be deleted.';
                    else {
                        $this->userModel->deleteManagedUser($id);
                        $message = 'User deleted successfully.';
                        $type = 'success';
                    }
                }
            } catch (PDOException $e) {
                $message = 'Unable to save. The account may have related records.';
            }
        }
        Flash::set('admin_flash', $message, $type);
        Redirect::to('admin/users');
    }

    // ─── Add Admin User ───────────────────────────────────────────────────────
    public function addAdmin()
    {
        $this->requireAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Redirect::to('admin/users');
        }

        $name     = trim($_POST['full_name']  ?? '');
        $email    = trim($_POST['email']      ?? '');
        $password = $_POST['password']        ?? '';
        $confirm  = $_POST['password_confirm'] ?? '';

        // ── Server-side validation ────────────────────────────────────────────
        $errors = [];

        if (empty($name)) {
            $errors[] = 'Full name is required.';
        }
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email address is required.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (!empty($errors)) {
            $_SESSION['admin_modal_error'] = implode(' ', $errors);
            Redirect::to('admin/users?open_modal=1');
        }

        // ── Persist ───────────────────────────────────────────────────────────
        $result = $this->userModel->createAdmin([
            'name'          => $name,
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        if ($result === true) {
            Flash::set('admin_flash', "Admin account for <strong>{$name}</strong> ({$email}) has been created successfully.", 'success');
        } elseif ($result === 'duplicate') {
            Flash::set('admin_flash', "An admin account already exists for <strong>{$email}</strong>. No changes were made.", 'warning');
        } else {
            Flash::set('admin_flash', 'Something went wrong. Please try again.', 'error');
        }

        Redirect::to('admin/users');
    }


    public function suppliers()
    {
        $this->requireAdmin();

        $data = [
            'pending'          => $this->userModel->getPendingSuppliers(),
            'recent_decisions' => $this->userModel->getRecentSupplierDecisions(),
            'pending_count'    => $this->userModel->countPendingSuppliers(),
            'flash'            => Flash::pull('admin_flash')
        ];


        $this->view('admin/admin_supplier_approvals', $data);
    }

    public function approveSupplier()
    {
        $this->decideSupplier('active', 'Supplier approved successfully.');
    }

    public function rejectSupplier()
    {
        $this->decideSupplier('suspended', 'Supplier registration rejected.');
    }

    private function decideSupplier(string $status, string $message): void
    {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] == 'POST' && !empty($_POST['supplier_id'])) {
            $this->userModel->updateSupplierStatus((int) $_POST['supplier_id'], $status);
            Flash::set('admin_flash', $message);
        }
        Redirect::to('admin/suppliers');
    }


    public function products()
    {
        $this->requireAdmin();
        $model = $this->model('AdminProductModeration');
        $search = trim(substr((string)($_GET['q'] ?? ''), 0, 100));
        $status = (string)($_GET['status'] ?? 'Pending');
        if (!in_array($status, ['all', 'Pending', 'Approved', 'Rejected'], true)) $status = 'Pending';
        $category = max(0, (int)($_GET['category'] ?? 0));
        $sort = ($_GET['sort'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest';
        $incomplete = ($_GET['incomplete'] ?? '') === '1';
        if (empty($_SESSION['product_moderation_csrf'])) $_SESSION['product_moderation_csrf'] = bin2hex(random_bytes(32));
        $filters = [$search, $status, $category, $incomplete, $sort];
        if (($_GET['export'] ?? '') === 'csv') {
            $rows = $model->listing(...array_merge($filters, [1, 10000]))['rows'];
            $output = CsvExport::open('product-moderation.csv');
            fputcsv($output, ['ID', 'Product', 'SKU(s)', 'Category', 'Supplier', 'Supplier Email', 'Status', 'Created']);
            foreach ($rows as $r) {
                $cells = [$r['id'], $r['name'], $r['skus'], $r['category_name'], $r['supplier_name'], $r['supplier_email'], $r['admin_verification'], $r['created_at']];
                fputcsv($output, CsvExport::escapeCells($cells, CsvExport::MODERATION_PREFIX));
            }
            fclose($output);
            exit;
        }
        $data = [
            'stats' => $model->stats(),
            'categories' => $model->categories(),
            'duplicateCandidates' => $model->duplicateCandidates(),
            'filters' => ['q' => $search, 'status' => $status, 'category' => $category, 'incomplete' => $incomplete, 'sort' => $sort],
            'results' => $model->listing(...array_merge($filters, [max(1, (int)($_GET['page'] ?? 1))])),
            'flash' => Flash::pull('product_moderation_flash'),
            'flash_type' => Flash::pull('product_moderation_flash_type', 'success'),
            'csrf' => $_SESSION['product_moderation_csrf']
        ];

        $this->view('admin/admin_product_moderation', $data);
    }

    public function moderateProduct()
    {
        $this->requireAdmin();
        if (
            $_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['product_moderation_csrf']) ||
            !hash_equals($_SESSION['product_moderation_csrf'], (string)($_POST['csrf'] ?? ''))
        ) {
            http_response_code(403);
            exit('Invalid request or security token.');
        }
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $action = (string)($_POST['action'] ?? '');
        $type = 'error';
        $message = 'Invalid moderation request.';
        if ($id && in_array($action, ['approve', 'reject'], true)) {
            try {
                $message = $this->model('AdminProductModeration')->moderate((int)$id, $action);
                $type = 'success';
            } catch (Throwable $e) {
                $message = $e instanceof RuntimeException ? $e->getMessage() : 'Could not update product. Please check the database.';
                error_log('Product moderation: ' . $e->getMessage());
            }
        }
        Flash::set('product_moderation_flash', $message, $type);
        Redirect::to('admin/products');
    }

    public function deactivateDuplicateProduct()
    {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['product_moderation_csrf']) || !hash_equals($_SESSION['product_moderation_csrf'], (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403); exit('Invalid request or security token.');
        }
        $id=filter_var($_POST['id'] ?? null,FILTER_VALIDATE_INT);
        try {
            if (!$id) throw new RuntimeException('Invalid product ID.');
            $message=$this->model('AdminProductModeration')->deactivateDuplicate((int)$id);
            Flash::set('product_moderation_flash',$message,'success');
        } catch (Throwable $e) {
            Flash::set('product_moderation_flash',$e->getMessage(),'error');
        }
        Redirect::to('admin/products');
    }

    public function security()
    {
        $this->requireSecurityAdmin();
        try {
            $audit = $this->model('SecurityAudit');
            $data = $audit->overview();
            foreach ($data['alerts'] as &$alert) {
                $resolvedAt = $audit->resolved($alert['email'], $alert['role']);
                $alert['resolved'] = $resolvedAt && strtotime($resolvedAt) >= strtotime($alert['last_attempt']);
            }
            unset($alert);
            $data['error'] = '';
        } catch (Throwable $e) {
            error_log('Security page: ' . $e->getMessage());
            $data = ['error' => 'Security audit tables are not available. Run database/upgrade_notifications.sql first.', 'failed' => 0, 'resets' => 0, 'sessions' => 0, 'alerts' => [], 'recent' => []];
        }
        $data['flash'] = Flash::pull('security_flash');

        if (empty($_SESSION['security_csrf'])) $_SESSION['security_csrf'] = bin2hex(random_bytes(32));
        $this->view('admin/security', $data);
    }
    private function requireSecurityAdmin()
    {
        if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
            Redirect::to('admin/login');
        }
    }
    private function securityPost()
    {
        $this->requireSecurityAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['security_csrf']) || !hash_equals($_SESSION['security_csrf'], (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403);
            exit('Invalid request');
        }
    }
    public function resolveSecurityAlert()
    {
        $this->securityPost();
        $email = trim($_POST['email'] ?? '');
        $role = trim($_POST['role'] ?? '');
        if ($email !== '' && in_array($role, ['admin', 'supplier', 'customer'], true)) {
            $this->model('SecurityAudit')->resolve($email, $role, (int)$_SESSION['user_id']);
            Flash::set('security_flash', 'Alert marked as reviewed. New failures will appear again.');
        }
        Redirect::to('admin/security');
    }
    public function revokeSecuritySessions()
    {
        $this->securityPost();
        $count = $this->model('SecurityAudit')->revokeOthers((int)$_SESSION['user_id']);
        Flash::set('security_flash', $count . ' tracked sessions revoked (excluding your account).');
        Redirect::to('admin/security');
    }
    public function exportSecurityAudit()
    {
        $this->requireSecurityAdmin();
        $rows = $this->model('SecurityAudit')->exportRows();
        $out = CsvExport::open('security-audit.csv', 'no-store');
        fputcsv($out, ['Date and time', 'Email', 'Role', 'Result']);
        foreach ($rows as $row) {
            $row = CsvExport::escapeCells($row, CsvExport::SECURITY_PREFIX);
            $row['successful'] = $row['successful'] ? 'Success' : 'Failed';
            fputcsv($out, [$row['attempted_at'], $row['email'], $row['role'], $row['successful']]);
        }
        fclose($out);
        exit();
    }

    public function reports()
    {
        $this->requireSecurityAdmin();
        $days = filter_input(INPUT_GET, 'days', FILTER_VALIDATE_INT);
        $data = $this->model('AdminReports')->get($days ?: 30);
        $this->view('admin/admin_reports', $data);
    }

    public function settings()
    {
        $profile = $this->settingsAdmin();
        $userId = (int) $_SESSION['user_id'];
        if (empty($_SESSION['admin_settings_csrf'])) {
            $_SESSION['admin_settings_csrf'] = bin2hex(random_bytes(32));
        }

        $avatar = $this->userModel->getAvatarByUserId($userId);
        $this->syncAdminAvatar($avatar);

        $data = [
            'profile'    => $profile,
            'avatar_url' => $_SESSION['user_photo'],
            'csrf'       => $_SESSION['admin_settings_csrf'],
            'flash'      => Flash::pull('admin_settings_flash'),
            'flash_type' => Flash::pull('admin_settings_flash_type', 'success'),
        ];
        $this->view('admin/admin_settings', $data);
    }

    // Only the currently signed-in, active administrator can edit their settings.
    private function settingsAdmin()
    {
        $this->requireAdmin();
        $profile = $this->userModel->getAdminProfile((int) $_SESSION['user_id']);
        if (!$profile || $profile->account_status !== 'active') {
            $this->logout();
        }
        return $profile;
    }

    private function settingsPost()
    {
        $profile = $this->settingsAdmin();
        $token = $_SESSION['admin_settings_csrf'] ?? '';
        $submitted = $_POST['csrf'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $token === '' ||
            !is_string($submitted) || !hash_equals($token, $submitted)) {
            http_response_code(403);
            exit('Invalid request or security token. Please reopen Settings.');
        }
        return $profile;
    }

    private function settingsResult($message, $type = 'error')
    {
        Flash::set('admin_settings_flash', $message, $type);
        Redirect::to('admin/settings');
    }

    public function updateProfile()
    {
        $profile = $this->settingsPost();
        $userId = (int) $_SESSION['user_id'];
        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

        if ($name === '' || mb_strlen($name) > 100) {
            $this->settingsResult('Enter a full name of up to 100 characters.');
        }
        if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->settingsResult('Enter a valid email address of up to 150 characters.');
        }

        // The email is also the admin login identifier. Verify the password before changing it.
        if ($email !== $profile->email) {
            $password = $_POST['profile_password'] ?? '';
            $hash = $this->userModel->getAdminPasswordHash($userId);
            if (!is_string($password) || !$hash || !password_verify($password, $hash)) {
                $this->settingsResult('Enter your correct current password to change your email address.');
            }
        }

        try {
            // The database enforces uniqueness per role, not across all portals.
            $this->userModel->updateAdminProfile($userId, $name, $email);
        } catch (PDOException $e) {
            if ($e->getCode() == '23000') {
                $this->settingsResult('This email address is already used by another admin.');
            }
            error_log('Admin profile update failed: ' . $e->getMessage());
            $this->settingsResult('Could not save your profile. Please try again.');
        }

        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;
        $this->settingsResult('Profile updated successfully.', 'success');
    }

    public function updatePassword()
    {
        $this->settingsPost();
        $userId = (int) $_SESSION['user_id'];
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $hash = $this->userModel->getAdminPasswordHash($userId);

        if (!is_string($current) || !$hash || !password_verify($current, $hash)) {
            $this->settingsResult('Current password is incorrect.');
        }
        // PASSWORD_DEFAULT currently uses bcrypt, which accepts up to 72 bytes.
        if (!is_string($new) || strlen($new) < 8 || strlen($new) > 72 || strpos($new, "\0") !== false) {
            $this->settingsResult('New password must be at least 8 characters and no more than 72 bytes.');
        }
        if (!is_string($confirm) || $new !== $confirm) {
            $this->settingsResult('New passwords do not match.');
        }
        if (password_verify($new, $hash)) {
            $this->settingsResult('Choose a password different from your current password.');
        }

        try {
            if (!$this->userModel->updateAdminPassword($userId, $hash, $new)) {
                $this->settingsResult('Your password could not be updated. Please try again.');
            }
        } catch (PDOException $e) {
            error_log('Admin password update failed: ' . $e->getMessage());
            $this->settingsResult('Could not save your password. Please try again.');
        }
        session_regenerate_id(true);
        $_SESSION['admin_settings_csrf'] = bin2hex(random_bytes(32));
        $this->settingsResult('Password updated successfully.', 'success');
    }

    // Avatar: upload, replace, and delete only the signed-in admin's photo.
    public function uploadAvatar()
    {
        $this->settingsPost();
        $file = $_FILES['avatar'] ?? null;
        $userId = (int) $_SESSION['user_id'];
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $this->settingsResult('Upload failed. Please choose an image and try again.');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            $this->settingsResult('Image must be 2 MB or smaller.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
        if ($finfo) finfo_close($finfo);
        if (!isset($extensions[$mime]) || !@getimagesize($file['tmp_name'])) {
            $this->settingsResult('Only JPEG, PNG, GIF and WebP images are allowed.');
        }
        if (!is_dir(self::AVATAR_DIR) || !is_writable(self::AVATAR_DIR)) {
            $this->settingsResult('Could not save the image. Check avatar folder permissions.');
        }

        $oldAvatar = $this->userModel->getAvatarByUserId($userId);
        // Use the detected image type, never the extension from the uploaded filename.
        $filename = 'admin_' . $userId . '_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
        $dest = self::AVATAR_DIR . $filename;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            $this->settingsResult('Could not save the image. Please try again.');
        }

        try {
            $this->userModel->updateAdminAvatar($userId, $filename);
        } catch (PDOException $e) {
            $this->removeAvatarFile($filename);
            error_log('Admin avatar update failed: ' . $e->getMessage());
            $this->settingsResult('Could not save your profile picture. Please try again.');
        }
        $this->removeAvatarFile($oldAvatar);
        $this->syncAdminAvatar($filename);
        $this->settingsResult('Profile picture updated successfully.', 'success');
    }

    public function deleteAvatar()
    {
        $this->settingsPost();
        $userId = (int) $_SESSION['user_id'];
        $oldAvatar = $this->userModel->getAvatarByUserId($userId);
        if (!$oldAvatar) {
            $this->settingsResult('No profile picture to remove.', 'warning');
        }
        try {
            $this->userModel->clearAdminAvatar($userId);
        } catch (PDOException $e) {
            error_log('Admin avatar removal failed: ' . $e->getMessage());
            $this->settingsResult('Could not remove your profile picture. Please try again.');
        }
        $this->removeAvatarFile($oldAvatar);
        $this->syncAdminAvatar(null);
        $this->settingsResult('Profile picture removed.', 'success');
    }

    private function syncAdminAvatar($filename): void
    {
        $_SESSION['user_photo'] = '';
        if ($filename && basename($filename) === $filename && is_file(self::AVATAR_DIR . $filename)) {
            $_SESSION['user_photo'] = URLROOT . '/public/assets/avatars/admin/' . rawurlencode($filename);
        }
    }

    private function removeAvatarFile($filename): void
    {
        if (!$filename || basename($filename) !== $filename) {
            return;
        }
        $path = self::AVATAR_DIR . $filename;
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function requireAdmin()
    {
        if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
            Redirect::to('admin/login');
        }
    }

    public function notifications()
    {
        $this->requireAdmin();
        require_once APPROOT . '/Libraries/NotificationCenter.php';
        NotificationCenter::render($this,'admin',(int)$_SESSION['user_id']);
    }

    public function notices()
    {
        $this->requireAdmin();
        $data = [
            'notices' => $this->noticeModel->getAll(),
            'stats' => $this->noticeModel->getStats(),
            'flash' => Flash::pull('admin_flash'),
            'flash_type' => Flash::pull('admin_flash_type', 'success')
        ];

        $this->view('admin/admin_notice_management', $data);
    }

    private function noticePayload()
    {
        $audience = $_POST['audience'] ?? 'all';
        $status = $_POST['status'] ?? 'active';
        return [
            'title' => trim($_POST['title'] ?? ''),
            'message' => trim($_POST['message'] ?? ''),
            'audience' => in_array($audience, ['customer', 'supplier', 'all'], true) ? $audience : 'all',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : 'active',
            'expires_at' => !empty($_POST['expires_at']) ? $_POST['expires_at'] : null,
        ];
    }

    private function requireNoticePost(): void
    {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Redirect::to('admin/notices');
        }
    }

    public function createNotice()
    {
        $this->requireNoticePost();
        $data = $this->noticePayload();
        if ($data['title'] === '' || $data['message'] === '') {
            Flash::set('admin_flash', 'Title and message are required.', 'error');
        } else {
            $data['created_by'] = (int)$_SESSION['user_id'];
            $ok = $this->noticeModel->create($data);
            Flash::set('admin_flash', $ok ? 'Notice created successfully.' : 'Could not create the notice.', $ok ? 'success' : 'error');
        }
        Redirect::to('admin/notices');
    }

    public function updateNotice()
    {
        $this->requireNoticePost();
        $id = (int)($_POST['notice_id'] ?? 0);
        $data = $this->noticePayload();
        if (!$id || $data['title'] === '' || $data['message'] === '') {
            Flash::set('admin_flash', 'Invalid notice data.', 'error');
        } else {
            $ok = $this->noticeModel->update($id, $data);
            Flash::set('admin_flash', $ok ? 'Notice updated successfully.' : 'Could not update the notice.', $ok ? 'success' : 'error');
        }
        Redirect::to('admin/notices');
    }

    public function deleteNotice()
    {
        $this->requireNoticePost();
        $id = (int)($_POST['notice_id'] ?? 0);
        $ok = $id ? $this->noticeModel->delete($id) : false;
        Flash::set('admin_flash', $ok ? 'Notice deleted successfully.' : 'Could not delete the notice.', $ok ? 'success' : 'error');
        Redirect::to('admin/notices');
    }

    public function login()
    {
        // දත්ත යවන්න Array එකක් හදාගන්නවා
        $data = [
            'error' => '',
            'success' => ''
        ];

        // කවුරුහරි Form එක Submit කරලා නම් (POST Request එකක් නම්)
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $email = $_POST['email'];
            $password = $_POST['password'];

            // 🔴 3. මෙන්න මෙතන තමයි ඔයා ඇහුව වෙනස!
            // Hardcode කරපු කෑල්ල අයින් කරලා, Model එක හරහා Database එකෙන් චෙක් කරනවා.
            // Role එක විදිහට 'admin' කියලත් යවනවා.
            $loggedInUser = $this->userModel->login($email, $password, 'admin');
            $this->model('SecurityAudit')->record($email, 'admin', (bool)($loggedInUser && !isset($loggedInUser['error'])), $loggedInUser['id'] ?? null);

            // Check for successful login (must be a row array, not an error array)
            if ($loggedInUser && is_array($loggedInUser) && !isset($loggedInUser['error'])) {

                session_regenerate_id(true);
                $_SESSION['user_id'] = $loggedInUser['id'];
                $_SESSION['user_email'] = $loggedInUser['email'];
                $_SESSION['user_name'] = $loggedInUser['name'];
                $_SESSION['user_role'] = $loggedInUser['role'];
                unset($_SESSION['admin_settings_csrf']);
                $this->syncAdminAvatar($this->userModel->getAvatarByUserId((int) $loggedInUser['id']));

                $data['success'] = 'Signed in successfully. Redirecting...';
                Redirect::to('admin/dashboard');
            } else {
                $data['error'] = 'Invalid email or password! Please try again.';
            }
        }

        // View එක ලෝඩ් කරනකොට $data ටිකත් යවනවා
        $this->view('admin/login', $data);
    }


    public function logout()
    {
        // Session එකේ තියෙන ඔක්කොම දත්ත මකලා දානවා
        unset($_SESSION['user_id']);
        unset($_SESSION['user_email']);
        unset($_SESSION['user_name']);
        unset($_SESSION['user_role']);

        // මුළු Session එකම විනාශ කරලා දානවා
        session_destroy();

        // ආපහු බලෙන්ම Login පේජ් එකට යවනවා
        Redirect::to('admin/login');
    }
}
