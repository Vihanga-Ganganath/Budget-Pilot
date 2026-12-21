<?php
class Notification {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }

    public function getForUser($userId) {
        $stmt = $this->db->prepare("SELECT id, title, message, type, is_read, created_at
            FROM notifications WHERE user_id = :user_id
            ORDER BY created_at DESC, id DESC");
        $stmt->bindValue(':user_id', (int)$userId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function markAllAsRead($userId) {
        $stmt = $this->db->prepare("UPDATE notifications SET is_read = 1
            WHERE user_id = :user_id AND is_read = 0");
        $stmt->bindValue(':user_id', (int)$userId, PDO::PARAM_INT);
        return $stmt->execute();
    }
}
