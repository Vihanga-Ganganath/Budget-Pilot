<?php
require_once APPROOT . '/Models/Shared/AccountEmail.php';
require_once APPROOT . '/Models/Shared/Notification.php';
require_once APPROOT . '/Models/Customer/IncomeModel.php';
/*
 * Household model - creating a household, inviting people and removing them.
 * Two roles only: 'head' (created the household) and 'member'.
 * Tables used: households, household_invites, users, incomes, budgets, transactions
 *
 * The methods that change something return '' when they worked, or the error to show.
 */
class Household {
    private const HAS_HOUSEHOLD = 'You already belong to a household. You can only be in one at a time.';

    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    // ===================== WHO IS IN WHAT =====================

    // Login check: household and role of an ACTIVE customer. False when the account is
    // suspended, locked or deleted. Both values are null when they have no household.
    public function getMembership($userId) {
        $stmt = $this->db->prepare(
            "SELECT household_id, household_role FROM users
             WHERE id = ? AND role = 'customer' AND account_status = 'active'"
        );
        $stmt->execute([(int) $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // The household a person belongs to, whatever their account status is.
    // Income records use this, so a suspended member's months stay with the household.
    public function getHouseholdId($userId) {
        $stmt = $this->db->prepare("SELECT household_id FROM users WHERE id = ? AND role = 'customer'");
        $stmt->execute([(int) $userId]);
        return ((int) $stmt->fetchColumn()) ?: null;
    }

    // Everyone in the household (head first).
    public function getMembers($householdId) {
        $stmt = $this->db->prepare(
            "SELECT id, name, email, household_role FROM users
             WHERE household_id = ? ORDER BY household_role = 'head' DESC, name"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ===================== CREATE =====================

    // Makes a household with its own code. The person who creates it is the head.
    public function createHousehold($userId, $name) {
        return $this->transaction(function () use ($userId, $name) {
            if (!$this->lockCustomer($userId)) return 'Your account is not active.';
            if ($this->getHouseholdId($userId)) return self::HAS_HOUSEHOLD;

            $stmt = $this->db->prepare('INSERT INTO households (name, created_by_user_id) VALUES (?, ?)');
            $stmt->execute([$name, (int) $userId]);
            $householdId = (int) $this->db->lastInsertId();
            $this->getJoinCode($householdId);
            $this->putInHousehold($userId, $householdId, 'head');
            return '';
        });
    }

    // The household code. Households made before codes existed get one here.
    public function getJoinCode($householdId) {
        $stmt = $this->db->prepare('SELECT join_code FROM households WHERE id = ?');
        $stmt->execute([(int) $householdId]);
        $code = $stmt->fetchColumn();
        if ($code) return $code;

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

    // ===================== INVITES =====================

    // Step 1: the head enters an email. Saves a pending invite and notifies that person.
    public function sendInvite($householdId, $headId, $email) {
        return $this->transaction(function () use ($householdId, $headId, $email) {
            $person = AccountEmail::forLogin($this->db, $email, 'customer');
            if (!$person || $person['email_verification_pending'] || !$this->lockCustomer($person['id'])) {
                return 'No active customer account uses this email. Ask them to sign up first.';
            }
            if ($this->getHouseholdId($person['id'])) return 'This person already belongs to a household.';

            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM household_invites WHERE household_id = ? AND invited_user_id = ? AND status = 'pending'"
            );
            $stmt->execute([$householdId, $person['id']]);
            if ($stmt->fetchColumn()) return 'You already sent a request to this person.';

            $code = $this->getJoinCode($householdId);
            $stmt = $this->db->prepare(
                'INSERT INTO household_invites (household_id, invited_user_id, invited_by_user_id, join_code) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$householdId, $person['id'], $headId, $code]);
            $inviteId = (int) $this->db->lastInsertId();

            $stmt = $this->db->prepare(
                'SELECT u.name AS head, h.name AS household FROM users u JOIN households h ON h.id = u.household_id WHERE u.id = ?'
            );
            $stmt->execute([$headId]);
            $from = $stmt->fetch(PDO::FETCH_ASSOC);
            (new Notification($this->db))->createForUser(
                (int) $person['id'],
                'Household request',
                "{$from['head']} asked you to join \"{$from['household']}\". Your household code is "
                    . self::formatCode($code) . '. Enter it on your Household page to join.',
                'family_invite',
                'household_invite:' . $inviteId
            );
            return '';
        });
    }

    // Step 2: the invited person enters the code from their notification and becomes a member.
    public function acceptInvite($inviteId, $userId, $code) {
        return $this->transaction(function () use ($inviteId, $userId, $code) {
            if (!$this->lockCustomer($userId)) return 'Your account is not active.';
            if ($this->getHouseholdId($userId)) return self::HAS_HOUSEHOLD;

            $stmt = $this->db->prepare(
                "SELECT household_id, invited_by_user_id, join_code FROM household_invites
                 WHERE id = ? AND invited_user_id = ? AND status = 'pending' FOR UPDATE"
            );
            $stmt->execute([(int) $inviteId, (int) $userId]);
            $invite = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$invite) return 'This request is no longer available.';

            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)); // "abcd-2345" is fine too
            if ($code !== $invite['join_code']) return 'This code is not correct. Check it in your notifications.';

            $stmt = $this->db->prepare("UPDATE household_invites SET status = 'accepted' WHERE id = ?");
            $stmt->execute([(int) $inviteId]);
            $this->putInHousehold($userId, (int) $invite['household_id'], 'member');

            $stmt = $this->db->prepare('SELECT name FROM users WHERE id = ?');
            $stmt->execute([(int) $userId]);
            (new Notification($this->db))->createForUser(
                (int) $invite['invited_by_user_id'],
                'Household member joined',
                $stmt->fetchColumn() . ' joined your household.',
                'family_invite'
            );
            return '';
        });
    }

    // The head takes back a request, for example after a wrong email.
    public function cancelInvite($inviteId, $householdId) {
        $stmt = $this->db->prepare(
            "UPDATE household_invites SET status = 'cancelled' WHERE id = ? AND household_id = ? AND status = 'pending'"
        );
        $stmt->execute([(int) $inviteId, (int) $householdId]);
        return $stmt->rowCount() ? '' : 'This request is no longer pending.';
    }

    // Requests this household has sent (head's page).
    public function getSentInvites($householdId) {
        $stmt = $this->db->prepare(
            "SELECT i.id, u.name, u.email FROM household_invites i JOIN users u ON u.id = i.invited_user_id
             WHERE i.household_id = ? AND i.status = 'pending' ORDER BY i.id DESC"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Requests waiting for this customer ("Not assigned" page).
    public function getReceivedInvites($userId) {
        $stmt = $this->db->prepare(
            "SELECT i.id, h.name AS household, u.name AS head FROM household_invites i
             JOIN households h ON h.id = i.household_id JOIN users u ON u.id = i.invited_by_user_id
             WHERE i.invited_user_id = ? AND i.status = 'pending' ORDER BY i.id DESC"
        );
        $stmt->execute([(int) $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ===================== REMOVE =====================

    // Takes a member out. This month's income leaves with them (A04). Past months stay here.
    public function removeMember($id, $householdId) {
        return $this->transaction(function () use ($id, $householdId) {
            $stmt = $this->db->prepare(
                "SELECT id FROM users WHERE id = ? AND household_id = ? AND household_role = 'member' FOR UPDATE"
            );
            $stmt->execute([$id, $householdId]);
            if (!$stmt->fetchColumn()) return 'This person could not be removed.';

            $incomes = new IncomeModel($this->db);
            $incomes->fillMissingMonths($id);
            $stmt = $this->db->prepare('UPDATE users SET household_id = NULL, household_role = NULL WHERE id = ?');
            $stmt->execute([$id]);
            $incomes->moveCurrentMonth($id, null);
            return '';
        });
    }

    // ===================== SUMMARY =====================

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

    // ===================== HELPERS =====================

    // ABCD2345 -> ABCD-2345
    public static function formatCode($code) {
        return implode('-', str_split($code, 4));
    }

    // Locks the user's row, so two clicks at once cannot give them two households.
    private function lockCustomer($userId) {
        $stmt = $this->db->prepare(
            "SELECT id FROM users WHERE id = ? AND role = 'customer' AND account_status = 'active' FOR UPDATE"
        );
        $stmt->execute([(int) $userId]);
        return (bool) $stmt->fetchColumn();
    }

    // Past months of income stay as they were. This month goes to the new household.
    // Other requests to this person are closed, because they can only be in one household.
    private function putInHousehold($userId, $householdId, $role) {
        $incomes = new IncomeModel($this->db);
        $incomes->fillMissingMonths($userId);
        $stmt = $this->db->prepare('UPDATE users SET household_id = ?, household_role = ? WHERE id = ?');
        $stmt->execute([$householdId, $role, (int) $userId]);
        $incomes->moveCurrentMonth($userId, $householdId);

        $stmt = $this->db->prepare("UPDATE household_invites SET status = 'cancelled' WHERE invited_user_id = ? AND status = 'pending'");
        $stmt->execute([(int) $userId]);
    }

    // Saves everything together, or nothing when there is an error.
    private function transaction(callable $work) {
        $this->db->beginTransaction();
        try {
            $error = $work();
            $error === '' ? $this->db->commit() : $this->db->rollBack();
            return $error;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}
