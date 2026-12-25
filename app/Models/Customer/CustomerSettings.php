<?php
class CustomerSettings {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }

    public function getProfile($userId) {
        $stmt = $this->db->prepare(
            "SELECT u.id, u.name, u.email, u.password_hash, p.profile_picture_url
             FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
             WHERE u.id = ? AND u.role = 'customer' AND u.account_status = 'active'"
        );
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateName($userId, $name) {
        $stmt = $this->db->prepare(
            "UPDATE users SET name = ? WHERE id = ? AND role = 'customer' AND account_status = 'active'"
        );
        return $stmt->execute([$name, $userId]);
    }

    public function updatePhoto($userId, $filename) {
        $stmt = $this->db->prepare(
            "INSERT INTO user_profiles (user_id, profile_picture_url)
             VALUES (?, ?) ON DUPLICATE KEY UPDATE profile_picture_url = ?"
        );
        return $stmt->execute([$userId, $filename, $filename]);
    }

    // A successful change also invalidates outstanding recovery requests.
    public function updatePassword($userId, $currentHash, $new) {
        $stmt = $this->db->prepare(
            "UPDATE users SET password_hash = ?
             WHERE id = ? AND role = 'customer' AND account_status = 'active' AND password_hash = ?"
        );
        $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $userId, $currentHash]);
        return $stmt->rowCount() === 1;
    }
}
