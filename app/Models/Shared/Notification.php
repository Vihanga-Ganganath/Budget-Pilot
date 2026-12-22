<?php
class Notification {
    private PDO $db;
    public function __construct(?PDO $db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    public function getForUser($userId, ?string $type = null, ?bool $read = null): array {
        $where = ['user_id = :user_id'];
        $params = [':user_id' => (int)$userId];
        if ($type !== null && $type !== '' && $type !== 'all') {
            $where[] = 'type = :type'; $params[':type'] = $type;
        }
        if ($read !== null) {
            $where[] = 'is_read = :is_read'; $params[':is_read'] = $read ? 1 : 0;
        }
        $stmt = $this->db->prepare('SELECT id,title,message,type,is_read,created_at FROM notifications WHERE '.implode(' AND ', $where).' ORDER BY created_at DESC,id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }
    public function getUnreadCount($userId): int {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
        $stmt->execute([(int)$userId]);
        return (int)$stmt->fetchColumn();
    }
    public function markAsRead($id, $userId): bool {
        $stmt = $this->db->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=? AND is_read=0');
        $stmt->execute([(int)$id,(int)$userId]);
        return $stmt->rowCount() > 0;
    }
    public function markAllAsRead($userId): bool {
        $stmt = $this->db->prepare('UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0');
        return $stmt->execute([(int)$userId]);
    }
    private function validType(string $type): bool {
        return in_array($type, ['budget_alert','promotion','family_invite','system'], true);
    }
    // NULL reference permits recurring distinct events; a stable reference deduplicates retries.
    public function createForUser(int $userId, string $title, string $message, string $type = 'system', ?string $reference = null): bool {
        if ($userId <= 0 || !$this->validType($type)) return false;
        $stmt = $this->db->prepare('INSERT INTO notifications (user_id,title,message,type,is_read,reference_key,created_at) VALUES (?,LEFT(?,150),?,?,0,?,NOW()) ON DUPLICATE KEY UPDATE id=id');
        $stmt->execute([$userId,$title,$message,$type,$reference]);
        return $stmt->rowCount() > 0;
    }
    public function createForRole(string $role, string $title, string $message, string $type = 'system', ?string $reference = null): int {
        if (!in_array($role,['customer','supplier','admin'],true) || !$this->validType($type)) return 0;
        $stmt = $this->db->prepare("INSERT INTO notifications (user_id,title,message,type,is_read,reference_key,created_at) SELECT u.id,LEFT(?,150),?,?,0,?,NOW() FROM users u WHERE u.role=? AND u.account_status='active' ON DUPLICATE KEY UPDATE id=notifications.id");
        $stmt->execute([$title,$message,$type,$reference,$role]);
        return $stmt->rowCount();
    }
    // Event notifications should not undo an already successful business operation.
    public function notifyUser(int $userId, string $title, string $message, string $type = 'system', ?string $reference = null): void {
        try { $this->createForUser($userId,$title,$message,$type,$reference); }
        catch (Throwable $e) { error_log('Notification event: '.$e->getMessage()); }
    }
    public function notifyRole(string $role, string $title, string $message, string $type = 'system', ?string $reference = null): void {
        try { $this->createForRole($role,$title,$message,$type,$reference); }
        catch (Throwable $e) { error_log('Notification event: '.$e->getMessage()); }
    }
}
