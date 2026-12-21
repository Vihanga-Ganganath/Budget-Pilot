<?php
require_once APPROOT . '/Models/Customer/Household.php';
/**
 * ExpenseModel
 * Handles Module: Expenses (Tracking, Categories, and Totals).
 * Interconnects with BudgetModel (to calculate Remaining Budget) and Live Cart checkout.
 * Tables used: expenses, transactions, transaction_categories, users
 */

class ExpenseModel {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    // Saves one expense (the person who adds it is recorded in user_id).
    public function recordTransactionOnly($householdId, $userId, $categoryId, $amount, $date, $description) {
        $stmt = $this->db->prepare(
            "INSERT INTO transactions (household_id, user_id, category_id, type, amount, transaction_date, description)
             VALUES (?, ?, ?, 'expense', ?, ?, ?)"
        );
        return $stmt->execute([$householdId, $userId, $categoryId, $amount, $date, $description]);
    }

    // This month's spending for every category (0 when nothing was spent).
    public function getSpendingByCategory($householdId) {
        $stmt = $this->db->prepare(
            "SELECT c.id, c.name, COALESCE(SUM(t.amount), 0) AS total
             FROM transaction_categories c
             LEFT JOIN transactions t ON t.category_id = c.id AND t.household_id = ? AND t.type = 'expense'
                  AND DATE_FORMAT(t.transaction_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
             WHERE c.household_id IS NULL AND c.type = 'expense' AND c.is_active = 1
             GROUP BY c.id, c.name
             ORDER BY c.id"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Every transaction of the household (expenses and income), newest first.
    public function getTransactions($householdId) {
        $stmt = $this->db->prepare(
            "SELECT type, amount, transaction_date, description, category, person
             FROM view_household_transactions
             WHERE household_id = ?
             ORDER BY transaction_date DESC, id DESC"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Resolves household_id for a given user if not provided.
     *
     * @param int $userId
     * @param int|null $householdId
     * @return int|null
     */
    private function resolveHouseholdId($userId, $householdId = null) {
        if (!empty($householdId)) {
            return (int)$householdId;
        }

        if (!empty($userId)) {
            return (new Household($this->db))->getHouseholdId($userId);
        }

        return null;
    }

    /**
     * Add a new expense record.
     * Inserts into the expenses table and keeps transactions table synchronized.
     *
     * @param int $userId
     * @param string|int $category Category name or category ID
     * @param float $amount
     * @param string|null $date Date in 'YYYY-MM-DD' format (defaults to CURDATE())
     * @param string $description
     * @param int|null $householdId
     * @return bool
     */
    public function addExpense($userId, $category, $amount = null, $date = null, $description = '', $householdId = null, $customName = null) {
        // Older callers supplied household, user, category, amount, date, description.
        // Active routes use recordExpense() directly.
        if (func_num_args() >= 6 && is_numeric($date) && is_string($description) && strtotime($description) !== false) {
            return $this->recordExpense($category, $amount, $date, $description, $householdId, $userId, $customName);
        }
        return $this->recordExpense((int)$userId, $category, (float)$amount, $date, $description, $householdId, $customName);
    }

    /**
     * Record a user-first expense and mirror it to the transaction ledger.
     */
    public function recordExpense($userId, $category, $amount, $date = null, $description = '', $householdId = null, $customName = null) {
        $userId = (int)$userId;
        $amount = max(0.00, (float)$amount);
        $date = !empty($date) && strtotime($date) ? date('Y-m-d', strtotime($date)) : date('Y-m-d');
        $householdId = $this->resolveHouseholdId($userId, $householdId);
        $description = trim((string)$description);
        $cleanCustomName = !empty($customName) ? trim((string)$customName) : null;

        $categoryId = null;
        $categoryName = 'General';

        if (is_numeric($category)) {
            $categoryId = (int)$category;
            $stmt = $this->db->prepare("SELECT name FROM transaction_categories WHERE id = ? LIMIT 1");
            $stmt->execute([$categoryId]);
            $categoryName = $stmt->fetchColumn() ?: 'Category #' . $categoryId;
        } else {
            $categoryName = !empty($category) ? trim((string)$category) : 'General';
            $stmt = $this->db->prepare("SELECT id FROM transaction_categories WHERE name LIKE ? LIMIT 1");
            $stmt->execute(['%' . $categoryName . '%']);
            $categoryId = $stmt->fetchColumn() ?: null;

            if (!$categoryId) {
                // Default to first active expense category
                $defStmt = $this->db->query("SELECT id FROM transaction_categories WHERE type = 'expense' LIMIT 1");
                $categoryId = $defStmt ? (int)$defStmt->fetchColumn() : 1;
            }
        }

        $txDesc = !empty($cleanCustomName) ? "{$cleanCustomName} - {$description}" : $description;
        if (empty($description) && !empty($cleanCustomName)) {
            $txDesc = $cleanCustomName;
        }
        return $this->recordCategorizedExpense($userId, $householdId, $categoryId, $categoryName, $amount, $date, $description, $cleanCustomName, $txDesc);
    }

    public function recordCategorizedExpense($userId, $householdId, $categoryId, $categoryName, $amount, $date, $description, $cleanCustomName, $txDesc) {
        // 1. Insert into expenses table
        $query = "
            INSERT INTO expenses (
                household_id, user_id, category_id, category, custom_name, amount, expense_date, description, created_at
            ) VALUES (
                :household_id, :user_id, :category_id, :category, :custom_name, :amount, :expense_date, :description, NOW()
            )
        ";

        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':household_id', $householdId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':category', $categoryName, PDO::PARAM_STR);
        $stmt->bindValue(':custom_name', $cleanCustomName, $cleanCustomName !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':amount', $amount);
        $stmt->bindValue(':expense_date', $date, PDO::PARAM_STR);
        $stmt->bindValue(':description', $description, PDO::PARAM_STR);
        $this->db->beginTransaction();
        try {
            if (!$stmt->execute() ||
                !$this->recordTransactionOnly($householdId, $userId, $categoryId, $amount, $date, $txDesc)) {
                throw new RuntimeException('Could not save both expense records.');
            }
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Calculate the total SUM of expenses for a specific category and month.
     *
     * @param int $userId
     * @param string|int $category Category name or category ID
     * @param string|null $month Month format 'YYYY-MM' (defaults to current month)
     * @param int|null $householdId
     * @return float Total spent
     */
    public function getTotalExpensesByCategory($userId, $category, $month = null, $householdId = null) {
        $userId = (int)$userId;
        $householdId = $this->resolveHouseholdId($userId, $householdId);

        if (empty($month)) {
            $month = date('Y-m');
        } else {
            $month = substr($month, 0, 7); // Ensure YYYY-MM
        }

        $categoryId = is_numeric($category) ? (int)$category : null;
        $categoryName = is_numeric($category) ? '' : trim((string)$category);

        // 1. Query expenses table
        $query = "
            SELECT COALESCE(SUM(amount), 0.00) AS total 
            FROM expenses 
            WHERE (
                user_id = :user_id 
                OR (:household_id IS NOT NULL AND household_id = :household_id)
            )
            AND (
                (:category_id IS NOT NULL AND category_id = :category_id)
                OR (:category_name != '' AND (category = :category_name OR category LIKE :category_like))
            )
            AND DATE_FORMAT(expense_date, '%Y-%m') = :month
        ";

        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':household_id', $householdId, PDO::PARAM_INT);
        $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':category_name', $categoryName, PDO::PARAM_STR);
        $stmt->bindValue(':category_like', '%' . $categoryName . '%', PDO::PARAM_STR);
        $stmt->bindValue(':month', $month, PDO::PARAM_STR);
        $stmt->execute();

        $total = (float)$stmt->fetchColumn();

        // 2. If expenses table total is 0, check transactions table as fallback
        if ($total <= 0.00) {
            $txQuery = "
                SELECT COALESCE(SUM(t.amount), 0.00) AS total
                FROM transactions t
                LEFT JOIN transaction_categories tc ON t.category_id = tc.id
                WHERE (t.user_id = :user_id OR (:household_id IS NOT NULL AND t.household_id = :household_id))
                  AND t.type = 'expense'
                  AND DATE_FORMAT(t.transaction_date, '%Y-%m') = :month
                  AND (
                      (:category_id IS NOT NULL AND t.category_id = :category_id)
                      OR (:category_name != '' AND (tc.name LIKE :category_like OR t.description LIKE :category_like))
                  )
            ";
            $txStmt = $this->db->prepare($txQuery);
            $txStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $txStmt->bindValue(':household_id', $householdId, PDO::PARAM_INT);
            $txStmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
            $txStmt->bindValue(':category_name', $categoryName, PDO::PARAM_STR);
            $txStmt->bindValue(':category_like', '%' . $categoryName . '%', PDO::PARAM_STR);
            $txStmt->bindValue(':month', $month, PDO::PARAM_STR);
            $txStmt->execute();

            $total = (float)$txStmt->fetchColumn();
        }

        return round($total, 2);
    }
}
?>
