<?php
require_once APPROOT . '/Models/Customer/IncomeModel.php';
/*
 * Household model - family members of the logged-in account holder.
 * Tables used: households, users, user_profiles, budgets, transactions
 */
class Household {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    // The user's confirmed household and role. Both are null when the user has none.
    // A household without a role is not a confirmed membership, so it gives no access.
    public function getMembership($userId) {
        $stmt = $this->db->prepare(
            "SELECT u.household_id, u.household_role, h.created_by_user_id
             FROM users u JOIN households h ON h.id = u.household_id
             WHERE u.id = ? AND u.role = 'customer'"
        );
        $stmt->execute([(int) $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && empty($row['household_role']) && (int) $row['created_by_user_id'] === (int) $userId) {
            $row['household_role'] = 'head';
            $stmt = $this->db->prepare("UPDATE users SET household_role = 'head' WHERE id = ? AND household_role IS NULL");
            $stmt->execute([(int) $userId]);
        }
        if (!$row || empty($row['household_role'])) {
            return ['household_id' => null, 'household_role' => null];
        }
        return ['household_id' => (int) $row['household_id'], 'household_role' => $row['household_role']];
    }

    public function getHouseholdId($userId) {
        return $this->getMembership($userId)['household_id'];
    }

    // Household used by the budget code. Null when the user has none: never pick another one.
    public function resolveBudgetHousehold($userId) {
        return empty($userId) ? null : $this->getHouseholdId($userId);
    }

    // ===================== CREATE / JOIN / LEAVE =====================

    // Creates a household for a user who has none and makes them the head.
    public function createHousehold($userId, $name) {
        return $this->changeMembership($userId, function () use ($userId, $name) {
            $stmt = $this->db->prepare('INSERT INTO households (name, created_by_user_id) VALUES (?, ?)');
            $stmt->execute([$name, (int) $userId]);
            return [(int) $this->db->lastInsertId(), 'head'];
        });
    }

    // Joins the household that owns this code, as a member. Returns its id, or null.
    public function joinHousehold($userId, $code) {
        $household = $this->findByJoinCode($code);
        if (!$household) return null;
        $id = $this->changeMembership($userId, function () use ($household) {
            return [$household, 'member'];
        });
        if ($id) $this->notifyJoined($id, $userId);
        return $id;
    }

    // Moves a user without a household into one. Past months of income stay where
    // they were earned; the current month goes with the user.
    private function changeMembership($userId, callable $target) {
        $userId = (int) $userId;
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer' FOR UPDATE");
            $lock->execute([$userId]);
            if (!$lock->fetchColumn() || $this->getHouseholdId($userId)) {
                $this->db->rollBack();
                return null;
            }
            $incomes = new IncomeModel($this->db);
            $incomes->fillMissingMonths($userId);
            [$householdId, $role] = $target();
            $stmt = $this->db->prepare('UPDATE users SET household_id = ?, household_role = ?, household_managed = 0 WHERE id = ?');
            $stmt->execute([$householdId, $role, $userId]);
            $incomes->moveCurrentMonth($userId, $householdId);
            $this->db->commit();
            return $householdId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function findByJoinCode($code) {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
        if (strlen($code) !== 8) return null;
        $stmt = $this->db->prepare('SELECT id FROM households WHERE join_code = ?');
        $stmt->execute([$code]);
        return ((int) $stmt->fetchColumn()) ?: null;
    }

    // The code the head shares. Created the first time it is needed.
    public function getJoinCode($householdId) {
        $stmt = $this->db->prepare('SELECT join_code FROM households WHERE id = ?');
        $stmt->execute([(int) $householdId]);
        return $stmt->fetchColumn() ?: $this->resetJoinCode($householdId);
    }

    // Replaces the code, so the old one stops working.
    public function resetJoinCode($householdId) {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no I, O, 0 or 1
        $stmt = $this->db->prepare('UPDATE households SET join_code = ? WHERE id = ?');
        for ($try = 0; ; $try++) {
            $code = '';
            for ($i = 0; $i < 8; $i++) $code .= $letters[random_int(0, 31)];
            try {
                $stmt->execute([$code, (int) $householdId]);
                return $code;
            } catch (PDOException $e) {
                if ($e->getCode() != 23000 || $try >= 4) throw $e; // retry a duplicate code
            }
        }
    }

    public function notifyJoined($householdId, $userId) {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO notifications (user_id, title, message, type, is_read, created_at)
                 SELECT h.id, 'Family member joined', CONCAT(m.name, ' joined your household with the household code.'), 'family_invite', 0, NOW()
                 FROM users h JOIN users m ON m.id = ?
                 WHERE h.household_id = ? AND h.household_role = 'head' AND h.id <> m.id"
            );
            $stmt->execute([(int) $userId, (int) $householdId]);
        } catch (Throwable $e) { error_log('Household notification failed: '.$e->getMessage()); }
    }

    // Everyone in the household (account holder first).
    public function getMembers($householdId) {
        $stmt = $this->db->prepare(
            "SELECT u.id, u.name, u.email, u.household_role, u.household_managed, p.profile_picture_url
             FROM users u
             LEFT JOIN user_profiles p ON p.user_id = u.id
             WHERE u.household_id = ? AND u.household_role IS NOT NULL
             ORDER BY u.household_role = 'head' DESC, u.name"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // One family member (a member or viewer of this household, never the head). Returns the row or false.
    public function getMember($id, $householdId) {
        $stmt = $this->db->prepare(
            "SELECT id, name, email, household_role, household_managed FROM users
             WHERE id = ? AND household_id = ? AND household_role IN ('member','viewer')"
        );
        $stmt->execute([$id, $householdId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // True if another customer already uses this email ($exceptId = the user being edited).
    public function emailUsed($email, $exceptId = 0) {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND role = 'customer' AND id <> ?");
        $stmt->execute([$email, $exceptId]);
        return $stmt->fetchColumn() > 0;
    }

    // Adds a family member under the account holder's household.
    public function addMember($householdId, $name, $email, $password, $role = 'member') {
        $stmt = $this->db->prepare(
            "INSERT INTO users (household_id, role, household_role, household_managed, name, email, password_hash)
             VALUES (?, 'customer', ?, 1, ?, ?, ?)"
        );
        $stmt->execute([$householdId, self::memberRole($role), $name, $email, password_hash($password, PASSWORD_DEFAULT)]);

        $newMemberId = (int)$this->db->lastInsertId();
        $stmt = $this->db->prepare("INSERT INTO user_profiles (user_id, preferred_currency) VALUES (?, ?)");
        $stmt->execute([$newMemberId, CURRENCY_CODE]);
        try {
            $notice = $this->db->prepare("INSERT INTO notifications (user_id,title,message,type,is_read,created_at) VALUES (?, 'Family account created', 'You have been added as a member of a Budget Pilot household.', 'family_invite', 0, NOW())");
            $notice->execute([$newMemberId]);
            $head = $this->db->prepare("INSERT INTO notifications (user_id,title,message,type,is_read,created_at) SELECT id,'Family member added',?, 'family_invite',0,NOW() FROM users WHERE household_id=? AND household_role='head' AND id<>?");
            $head->execute([$name . ' has been added to your household.', (int)$householdId, $newMemberId]);
        } catch (Throwable $e) { error_log('Household notification failed: '.$e->getMessage()); }
    }

    // The head can give 'member' or 'viewer' only.
    private static function memberRole($role) {
        return $role === 'viewer' ? 'viewer' : 'member';
    }

    // Updates the role of a member or viewer. The name, email and password change only when
    // the head created that login. People who joined with a code keep control of their account.
    public function updateMember($id, $householdId, $name, $email, $password, $role = 'member') {
        $where = "WHERE id = ? AND household_id = ? AND household_role IN ('member','viewer')";
        $stmt = $this->db->prepare("UPDATE users SET household_role = ? $where");
        $stmt->execute([self::memberRole($role), $id, $householdId]);

        $stmt = $this->db->prepare("UPDATE users SET name = ?, email = ? $where AND household_managed = 1");
        $stmt->execute([$name, $email, $id, $householdId]);
        if ($password != '') {
            $stmt = $this->db->prepare("UPDATE users SET password_hash = ? $where AND household_managed = 1");
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id, $householdId]);
        }
    }

    // Takes a person out of the household. Their account and all past records are kept.
    public function removeMember($id, $householdId) {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT id FROM users WHERE id = ? AND household_id = ? AND household_role IN ('member','viewer') FOR UPDATE"
            );
            $stmt->execute([$id, $householdId]);
            if (!$stmt->fetchColumn()) {
                $this->db->rollBack();
                return false;
            }
            (new IncomeModel($this->db))->fillMissingMonths($id);
            $stmt = $this->db->prepare('UPDATE users SET household_id = NULL, household_role = NULL, household_managed = 0 WHERE id = ?');
            $stmt->execute([$id]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    // This month's budget, money spent by everyone, and what is left.
    public function getSummary($householdId) {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM budgets
             WHERE household_id = ? AND budget_month = DATE_FORMAT(CURDATE(), '%Y-%m-01')"
        );
        $stmt->execute([$householdId]);
        $budget = (float) $stmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM transactions
             WHERE household_id = ? AND type = 'expense'
             AND DATE_FORMAT(transaction_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')"
        );
        $stmt->execute([$householdId]);
        $spent = (float) $stmt->fetchColumn();

        return ['budget' => $budget, 'spent' => $spent, 'left' => $budget - $spent];
    }
}
?>
