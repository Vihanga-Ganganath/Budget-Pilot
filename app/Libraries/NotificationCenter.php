<?php
require_once APPROOT . '/Models/Shared/Notification.php';
require_once APPROOT . '/Libraries/Redirect.php';

/** Shared MVC feed behavior; each role controller authenticates before calling it. */
final class NotificationCenter {
    public static function render(Controller $controller, string $role, int $userId): void {
        if ($userId <= 0 || (int)($_SESSION['user_id'] ?? 0) !== $userId ||
            ($_SESSION['user_role'] ?? '') !== $role ||
            !in_array($role,['admin','supplier','customer'],true)) {
            http_response_code(403);
            return;
        }
        $db = (new Database())->getConnection();
        $account = $db->prepare("SELECT id FROM users WHERE id=? AND role=? AND account_status='active'");
        $account->execute([$userId,$role]);
        if (!$account->fetchColumn()) {
            http_response_code(403);
            echo 'Your account is not active. Please contact the administrator.';
            return;
        }
        $model = new Notification($db);
        if (empty($_SESSION['notification_csrf_token'])) {
            $_SESSION['notification_csrf_token'] = bin2hex(random_bytes(32));
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $token = $_POST['csrf_token'] ?? '';
            if (!is_string($token) || !hash_equals($_SESSION['notification_csrf_token'], $token)) {
                Flash::set('notification_flash','Invalid request. Please try again.','error');
            } elseif (($_POST['action'] ?? '') === 'mark_all_read') {
                $ok = $model->markAllAsRead($userId);
                Flash::set('notification_flash',$ok ? 'All alerts marked as read.' : 'Could not update alerts.',$ok ? 'success' : 'error');
            } elseif (($_POST['action'] ?? '') === 'mark_read' && filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT)) {
                $ok = $model->markAsRead((int)$_POST['notification_id'],$userId);
                Flash::set('notification_flash',$ok ? 'Notification marked as read.' : 'Could not update notification.',$ok ? 'success' : 'error');
            }
            $category = $_POST['return_category'] ?? '';
            Redirect::to($role.'/notifications'.(is_string($category) && $category !== '' ? '?category='.rawurlencode($category) : ''));
        }
        $controller->view($role.'/notifications',[
            'notices' => $role === 'admin' ? [] : $controller->model('Notice')->getActiveForAudience($role,null),
            'notifications' => $model->getForUser($userId),
            'csrfToken' => $_SESSION['notification_csrf_token'],
            'flash' => Flash::pull('notification_flash'),
            'flash_type' => Flash::pull('notification_flash_type')
        ]);
    }
}
