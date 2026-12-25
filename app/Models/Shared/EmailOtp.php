<?php
require_once APPROOT . '/Models/Shared/AccountEmail.php';
require_once APPROOT . '/Libraries/mailer.php';

final class EmailOtp {
    private $db;
    private $issueFailure;

    public function issueFailure(): ?string {
        return $this->issueFailure;
    }

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    private function run(string $sql, array $params): PDOStatement {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function account(string $email, string $role) {
        return AccountEmail::forLogin($this->db, $email, $role);
    }

    private function eligible(array $user, string $purpose): bool {
        if ($purpose === 'verify_email') {
            return $user['email_verification_pending'] && in_array($user['role'], ['customer', 'supplier'], true)
                && in_array($user['account_status'], ['active', 'pending'], true);
        }
        return $purpose === 'password_reset' && $user['account_status'] === 'active'
            && !$user['email_verification_pending'];
    }

    public function resend($userId, $email, $purpose): bool {
        return $this->issue($userId, $email, $purpose);
    }

    // Apply the same cooldown to repeated login, initial requests and explicit resends.
    public function issue($userId, $email, $purpose): bool {
        $this->issueFailure = null;
        $email = AccountEmail::normalize($email);
        $this->db->beginTransaction();
        try {
            $user = $this->run('SELECT email, role, account_status, email_verification_pending FROM users
                WHERE id = ? AND LOWER(TRIM(email)) = ? FOR UPDATE', [$userId, $email])->fetch(PDO::FETCH_ASSOC);
            if (!$user || !$this->eligible($user, $purpose)) {
                $this->db->rollBack();
                return false;
            }
            // Always deliver to the stored account address, even with a permissive SQL collation.
            $email = AccountEmail::normalize($user['email']);
            $args = [$userId, $purpose];
            $recent = $this->run('SELECT COUNT(*) AS issued, MAX(created_at) > NOW() - INTERVAL 60 SECOND AS cooling
                FROM email_otps WHERE user_id = ? AND purpose = ? AND created_at > NOW() - INTERVAL 15 MINUTE',
                $args)->fetch(PDO::FETCH_ASSOC);
            if ($recent['cooling'] || $recent['issued'] >= 5) {
                $this->issueFailure = $recent['issued'] >= 5 ? 'limit' : 'cooldown';
                $this->db->rollBack();
                return false;
            }
            $this->run('UPDATE email_otps SET consumed_at = NOW()
                WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL', $args);
            $code = sprintf('%06d', random_int(0, 999999));
            $this->run('INSERT INTO email_otps (user_id, email, purpose, otp_code, expires_at, max_attempts)
                VALUES (?, ?, ?, ?, NOW() + INTERVAL 5 MINUTE, 5)', [$userId, $email, $purpose, $code]);
            $id = $this->db->lastInsertId();
            if ($purpose === 'password_reset') {
                $this->run('INSERT INTO password_resets (user_id, ip_address, expires_at)
                    VALUES (?, ?, NOW() + INTERVAL 5 MINUTE)', [$userId, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Budget Pilot OTP issuance failed.');
            return false;
        }

        // Do not hold a database transaction open while the mail transport runs.
        if (sendOtpEmail($email, $code)) return true;
        // The rate counters include consumed rows. Remove only this rejected handoff,
        // preserving the limits for accepted codes, even after use or five wrong guesses.
        $this->issueFailure = 'mail';
        try {
            $this->run('DELETE FROM email_otps WHERE id = ? AND user_id = ? AND purpose = ?',
                [$id, $userId, $purpose]);
        } catch (PDOException $e) {
            error_log('Budget Pilot OTP cleanup failed after mail failure.');
            $this->issueFailure = 'cleanup';
        }
        return false;
    }

    public function verify($email, $purpose, $otpInput): bool {
        $email = AccountEmail::normalize($email);
        $input = is_string($otpInput) ? trim($otpInput) : '';
        $this->db->beginTransaction();
        try {
            // Use the same lock order as issue(). Never accept ambiguous legacy accounts.
            $users = $this->run('SELECT id, role, account_status, email_verification_pending FROM users
                WHERE LOWER(TRIM(email)) = ? LIMIT 2 FOR UPDATE', [$email])->fetchAll(PDO::FETCH_ASSOC);
            if (count($users) !== 1 || !$this->eligible($users[0], $purpose)) {
                $this->db->rollBack();
                return false;
            }
            $userId = $users[0]['id'];
            $otp = $this->run('SELECT id, otp_code, attempts, max_attempts, expires_at <= NOW() AS expired
                FROM email_otps WHERE email = ? AND purpose = ? AND user_id = ? AND consumed_at IS NULL
                ORDER BY id DESC LIMIT 1 FOR UPDATE', [$email, $purpose, $userId])->fetch(PDO::FETCH_ASSOC);
            if (!$otp || $otp['expired'] || $otp['attempts'] >= $otp['max_attempts']) {
                $this->db->rollBack();
                return false;
            }
            if (!preg_match('/^[0-9]{6}$/D', $input) || $input !== $otp['otp_code']) {
                $this->run('UPDATE email_otps SET
                    consumed_at = CASE WHEN attempts + 1 >= max_attempts THEN NOW() ELSE NULL END,
                    attempts = attempts + 1 WHERE id = ?', [$otp['id']]);
                $this->db->commit();
                return false;
            }
            $this->run('UPDATE email_otps SET consumed_at = NOW() WHERE id = ?', [$otp['id']]);
            if ($purpose === 'verify_email') {
                $this->run('UPDATE users SET email_verification_pending = 0 WHERE id = ?', [$userId]);
            }
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Budget Pilot OTP verification failed.');
            return false;
        }
    }

    public function resetPassword(array $user, string $password): bool {
        $stmt = $this->run("UPDATE users SET password_hash = ?
            WHERE id = ? AND role = ? AND email = ? AND password_hash = ?
            AND account_status = 'active' AND email_verification_pending = 0",
            [password_hash($password, PASSWORD_DEFAULT), $user['id'], $user['role'], $user['email'], $user['password_hash']]);
        return $stmt->rowCount() === 1;
    }
}
