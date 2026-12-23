<?php
require_once APPROOT . '/Models/Customer/Household.php';
/**
 * IncomeModel
 * Manages user income records (primary and secondary sources),
 * monthly aggregation, and synchronization with user_profiles.
 * Tables used: incomes, user_profiles, users, transactions
 */
class IncomeModel {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    // Id of a global category (household_id NULL), e.g. 'Additional Income'. Inserts it if missing.
    private function categoryId($name, $type) {
        $stmt = $this->db->prepare(
            "SELECT id FROM transaction_categories WHERE household_id IS NULL AND name = ? AND type = ?"
        );
        $stmt->execute([$name, $type]);
        $id = $stmt->fetchColumn();
        if ($id) return $id;

        $stmt = $this->db->prepare("INSERT INTO transaction_categories (household_id, name, type) VALUES (NULL, ?, ?)");
        $stmt->execute([$name, $type]);
        return $this->db->lastInsertId();
    }

    // ===================== INCOME =====================

    // 1 + 2: monthly income of the account holder and of each family member
    public function getIncomes($householdId) {
        if (!$householdId) {
            return [];
        }

        $this->fillHousehold($householdId);
        $stmt = $this->db->prepare(
            "SELECT u.id, u.name, u.household_role,
                    COALESCE(i.amount, p.monthly_income, 0.00) AS monthly_income
             FROM users u
             LEFT JOIN user_profiles p ON p.user_id = u.id
             LEFT JOIN incomes i ON i.user_id = u.id AND i.source = 'Primary Income' AND i.month = ? AND i.year = ?
             WHERE u.household_id = ? AND u.household_role IS NOT NULL
             ORDER BY u.household_role = 'head' DESC, u.name"
        );
        $stmt->execute([(int) date('n'), (int) date('Y'), $householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Changes one person's monthly income (only people in this household).
    public function updateIncome($userId, $householdId, $amount) {
        if (!$householdId || (new Household($this->db))->getHouseholdId($userId) !== (int) $householdId) return false;

        return $this->saveIncome($userId, 'Primary Income', $amount);
    }

    // ===================== MONTHLY HISTORY =====================

    /**
     * Gives every month since the first record its own 'Primary Income' row, copied from
     * the month before it. Existing rows are never changed. A person with only a profile
     * amount gets a row for the current month: older months are unknown, so not invented.
     */
    public function fillMissingMonths($userId, ?DateTimeInterface $today = null) {
        $userId = (int) $userId;
        $today = $today ?? new DateTimeImmutable('today');
        $now = (int) $today->format('Y') * 12 + (int) $today->format('n') - 1; // months as one number

        $stmt = $this->db->prepare(
            "SELECT year * 12 + month - 1 AS period, amount, household_id FROM incomes
             WHERE user_id = ? AND source = 'Primary Income' AND year * 12 + month - 1 <= ? ORDER BY year, month"
        );
        $stmt->execute([$userId, $now]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows && (int) end($rows)['period'] === $now && count($rows) === $now - (int) $rows[0]['period'] + 1) return;

        $current = (new Household($this->db))->getHouseholdId($userId);
        $insert = $this->db->prepare(
            "INSERT INTO incomes (user_id, household_id, source, amount, month, year) VALUES (?, ?, 'Primary Income', ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = id"
        );
        if (!$rows) {
            $profile = $this->db->prepare('SELECT monthly_income FROM user_profiles WHERE user_id = ?');
            $profile->execute([$userId]);
            $amount = (float) $profile->fetchColumn();
            if ($amount > 0) $insert->execute([$userId, $current, $amount, $now % 12 + 1, intdiv($now, 12)]);
            return;
        }

        $byPeriod = array_column($rows, null, 'period');
        $last = (int) end($rows)['period'];
        $amount = $household = null;
        for ($period = (int) $rows[0]['period']; $period <= $now; $period++) {
            if (isset($byPeriod[$period])) {
                $amount = $byPeriod[$period]['amount'];
                $household = $byPeriod[$period]['household_id'];
                continue;
            }
            // Months after the last record belong to the household the person is in now.
            $owner = $period > $last ? $current : $household;
            $insert->execute([$userId, $owner, $amount, $period % 12 + 1, intdiv($period, 12)]);
        }
    }

    // Fills missing months for everyone who is in the household now.
    public function fillHousehold($householdId, ?DateTimeInterface $today = null) {
        $stmt = $this->db->prepare('SELECT id FROM users WHERE household_id = ? AND household_role IS NOT NULL');
        $stmt->execute([(int) $householdId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId) {
            $this->fillMissingMonths($userId, $today);
        }
    }

    // When someone changes household, only the current month moves with them.
    public function moveCurrentMonth($userId, $householdId) {
        $stmt = $this->db->prepare('UPDATE incomes SET household_id = ? WHERE user_id = ? AND month = ? AND year = ?');
        $stmt->execute([$householdId, (int) $userId, (int) date('n'), (int) date('Y')]);
    }

    // 3: additional income for this month (saved in transactions as type 'income')
    public function getAdditionalIncomes($householdId) {
        if (!$householdId) {
            return [];
        }

        $stmt = $this->db->prepare(
            "SELECT id, description, amount FROM transactions
             WHERE household_id = ? AND type = 'income'
             AND DATE_FORMAT(transaction_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
             ORDER BY id"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function addAdditionalIncome($householdId, $userId, $name, $amount) {
        $stmt = $this->db->prepare(
            "INSERT INTO transactions (household_id, user_id, category_id, type, amount, transaction_date, description)
             VALUES (?, ?, ?, 'income', ?, CURDATE(), ?)"
        );
        $stmt->execute([$householdId, $userId, $this->categoryId('Additional Income', 'income'), $amount, $name]);
    }

    public function removeAdditionalIncome($id, $householdId) {
        $stmt = $this->db->prepare("DELETE FROM transactions WHERE id = ? AND household_id = ? AND type = 'income'");
        $stmt->execute([$id, $householdId]);
    }

    /**
     * Save or update an income record for a user.
     *
     * @param int $user_id
     * @param string $source (e.g., 'Salary', 'Primary Income', 'Freelance')
     * @param float $amount
     * @param int|null $month (1-12, defaults to current month)
     * @param int|null $year (defaults to current year)
     * @return bool
     */
    public function saveIncome($user_id, $source = 'Primary Income', $amount = 0.00, $month = null, $year = null) {
        $user_id = (int)$user_id;
        $amount = max(0.00, (float)$amount);
        $source = !empty($source) ? trim($source) : 'Primary Income';
        $month = !empty($month) ? (int)$month : (int)date('m');
        $year = !empty($year) ? (int)$year : (int)date('Y');

        if ($user_id <= 0) {
            return false;
        }

        // 1. Keep the months before this one, then save this month. The household is stored
        // when the row is created and stays the same when the amount is edited.
        $this->fillMissingMonths($user_id);
        $query = "
            INSERT INTO incomes (user_id, household_id, source, amount, month, year, created_at)
            VALUES (:user_id, :household_id, :source, :amount, :month, :year, NOW())
            ON DUPLICATE KEY UPDATE amount = :amount_update, updated_at = NOW()
        ";
        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
        $householdId = (new Household($this->db))->getHouseholdId($user_id);
        $stmt->bindValue(':household_id', $householdId, $householdId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':source', $source, PDO::PARAM_STR);
        $stmt->bindValue(':amount', $amount);
        $stmt->bindValue(':amount_update', $amount);
        $stmt->bindValue(':month', $month, PDO::PARAM_INT);
        $stmt->bindValue(':year', $year, PDO::PARAM_INT);
        $saved = $stmt->execute();

        // 2. The profile holds the current primary income only. Other sources and
        // corrections to past months must not replace it.
        if ($source !== 'Primary Income' || $month !== (int)date('n') || $year !== (int)date('Y')) {
            return $saved;
        }
        try {
            $upStmt = $this->db->prepare("
                INSERT INTO user_profiles (user_id, monthly_income, preferred_currency)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE monthly_income = ?
            ");
            $upStmt->execute([$user_id, $amount, CURRENCY_CODE, $amount]);
        } catch (Throwable $e) {
            error_log('IncomeModel user_profiles sync error: ' . $e->getMessage());
        }

        return $saved;
    }

    /**
     * Get the total monthly income for a user (and their household).
     *
     * @param int $user_id
     * @param int|null $month
     * @param int|null $year
     * @return float
     */
    public function getTotalMonthlyIncome($user_id, $month = null, $year = null) {
        $user_id = (int)$user_id;
        if ($user_id <= 0) return 0.00;

        $month = !empty($month) ? (int)$month : (int)date('m');
        $year = !empty($year) ? (int)$year : (int)date('Y');

        $householdId = (new Household($this->db))->getHouseholdId($user_id);
        if (!$householdId) {
            $this->fillMissingMonths($user_id);
            $stmt = $this->db->prepare('SELECT COALESCE(SUM(amount), 0) FROM incomes WHERE user_id = ? AND month = ? AND year = ?');
            $stmt->execute([$user_id, $month, $year]);
            return round((float)$stmt->fetchColumn(), 2);
        }

        // Each person has a row per month, so a past month never uses today's profile amount.
        $this->fillHousehold($householdId);
        $stmt = $this->db->prepare('SELECT COALESCE(SUM(amount), 0) FROM incomes WHERE household_id = ? AND month = ? AND year = ?');
        $stmt->execute([$householdId, $month, $year]);
        $total = (float)$stmt->fetchColumn();

        // Additional incomes are recorded in transactions
        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(amount), 0.00) FROM transactions
            WHERE household_id = ? AND type = 'income'
              AND MONTH(transaction_date) = ? AND YEAR(transaction_date) = ?
        ");
        $stmt->execute([$householdId, $month, $year]);
        $total += (float)$stmt->fetchColumn();

        return round($total, 2);
    }
}
?>
