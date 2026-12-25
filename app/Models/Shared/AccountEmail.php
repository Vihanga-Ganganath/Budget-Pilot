<?php
final class AccountEmail {
    public static function normalize(string $email): string {
        return strtolower(trim($email));
    }

    public static function exists(PDO $db, string $email, int $exceptId = 0): bool {
        $stmt = $db->prepare('SELECT 1 FROM users WHERE LOWER(TRIM(email)) = ? AND id <> ? LIMIT 1');
        $stmt->execute([self::normalize($email), $exceptId]);
        return (bool) $stmt->fetchColumn();
    }

    // Never let a portal select between legacy accounts with the same address.
    public static function forLogin(PDO $db, string $email, string $role) {
        $stmt = $db->prepare('SELECT * FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 2');
        $stmt->execute([self::normalize($email)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return count($rows) === 1 && $rows[0]['role'] === $role ? $rows[0] : false;
    }

    // True for an available address, false for invalid input, 'duplicate' for an existing account.
    public static function checkAvailability(PDO $db, string $email, int $exceptId = 0) {
        $email = self::normalize($email);
        if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
        return self::exists($db, $email, $exceptId) ? 'duplicate' : true;
    }
}
