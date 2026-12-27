<?php
require_once APPROOT . '/Models/Shared/AccountEmail.php';
require_once APPROOT . '/Models/Customer/IncomeModel.php';
require_once APPROOT . '/Models/Customer/Household.php';
/*
 * CustomerAuth model - customer LOGIN and CREATE ACCOUNT.
 * Tables used: users, user_profiles, incomes, login_history
 */
class CustomerAuth {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }

    // ===================== LOGIN =====================

    // Find a customer by email. Returns the users row, or false.
    public function findByEmail($email) {
        return AccountEmail::forLogin($this->db, $email, 'customer');
    }

    // Checks email + password.
    // Only a verified, active customer returns an authenticated user row.
    public function login($email, $password) {
        $user = $this->findByEmail($email);

        if (!$user) {
            return 'Email or password is incorrect.';
        }
        if ($this->tooManyFailures($user['id'])) {
            return 'Too many wrong passwords. Please try again in 15 minutes.';
        }
        if (!password_verify($password, $user['password_hash'])) {
            $this->saveLoginHistory($user['id'], 'failed');
            return 'Email or password is incorrect.';
        }
        if ($user['account_status'] != 'active') {
            $this->saveLoginHistory($user['id'], 'locked_out');
            return 'Your account is ' . $user['account_status'] . '. Please contact support.';
        }

        if ($user['email_verification_pending']) return 'verify_email';
        $stmt = $this->db->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);
        $this->saveLoginHistory($user['id'], 'success');

        return $user;
    }

    // True after 5 wrong passwords in 15 minutes. A successful login starts the count again.
    private function tooManyFailures($userId) {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM login_history WHERE user_id = ? AND login_status = 'failed' AND attempted_at > NOW() - INTERVAL 15 MINUTE
             AND id > COALESCE((SELECT MAX(id) FROM login_history WHERE user_id = ? AND login_status = 'success'), 0)"
        );
        $stmt->execute([$userId, $userId]);
        return $stmt->fetchColumn() >= 5;
    }

    // Adds one row to login_history (success / failed / locked_out).
    private function saveLoginHistory($userId, $status) {
        $stmt = $this->db->prepare(
            "INSERT INTO login_history (user_id, ip_address, device_info, login_status) VALUES (?, ?, ?, ?)"
        );
        $ip     = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $device = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
        $stmt->execute([$userId, $ip, $device, $status]);
    }

    // ===================== CREATE ACCOUNT =====================

    public function emailExists($email) {
        return AccountEmail::exists($this->db, $email);
    }

    public function checkEmailAvailability($email, int $exceptId = 0) {
        return AccountEmail::checkAvailability($this->db, $email, $exceptId);
    }

    // Household setup runs after login. Only the customer ID exists at signup.
    public function register($owner) {
        $owner['email'] = AccountEmail::normalize($owner['email']);
        if ($this->checkEmailAvailability($owner['email']) !== true) return false;

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                "INSERT INTO users (role, name, email, password_hash, nic, household_id, household_role, email_verification_pending)
                 VALUES ('customer', ?, ?, ?, NULL, NULL, NULL, 1)"
            );
            $stmt->execute([$owner['name'], $owner['email'], password_hash($owner['password'], PASSWORD_DEFAULT)]);
            $userId = (int) $this->db->lastInsertId();

            $profile = $this->db->prepare(
                "INSERT INTO user_profiles (user_id, monthly_income, financial_goals, preferred_currency)
                 VALUES (?, 0.00, 0, ?)"
            );
            $profile->execute([$userId, CURRENCY_CODE]);
            if (!(new IncomeModel($this->db))->saveIncome($userId, 'Primary Income', 0.00)) {
                $this->db->rollBack();
                return false;
            }
            $this->db->commit();
            return $userId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return false;
        }
    }
}
