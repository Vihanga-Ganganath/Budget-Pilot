<?php
/** Authenticated, read-only endpoint used by the shared topbar. */
final class NotificationController extends Controller {
    public function index() {
        http_response_code(404);
    }

    public function count() {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            http_response_code(405);
            header('Allow: GET');
            echo json_encode(['error'=>'Method not allowed']);
            return;
        }
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $role = $_SESSION['user_role'] ?? '';
        if ($userId <= 0 || !in_array($role, ['customer','supplier','admin'], true)) {
            http_response_code(401);
            echo json_encode(['error'=>'Authentication required']);
            return;
        }
        session_write_close();
        try {
            $db = (new Database())->getConnection();
            $stmt = $db->prepare("SELECT id FROM users WHERE id=? AND role=? AND account_status='active'");
            $stmt->execute([$userId,$role]);
            if (!$stmt->fetchColumn()) {
                http_response_code(403);
                echo json_encode(['error'=>'Account unavailable']);
                return;
            }
            require_once APPROOT . '/Models/Shared/Notification.php';
            echo json_encode(['unread'=>(new Notification($db))->getUnreadCount($userId)]);
        } catch (Throwable $e) {
            error_log('Unread count: '.$e->getMessage());
            http_response_code(503);
            echo json_encode(['error'=>'Notifications unavailable']);
        }
    }
}
