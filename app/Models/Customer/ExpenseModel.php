<?php
/**
 * ExpenseModel - every expense is one row in the transactions table.
 * The dashboard, analytics, household and cart pages all read from there.
 */
class ExpenseModel {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    public function recordExpense($userId, $householdId, $categoryId, $amount, $date, $description, $loanId = null) {
        $stmt = $this->db->prepare(
            "INSERT INTO transactions (household_id, user_id, category_id, type, amount, transaction_date, description, loan_id)
             VALUES (?, ?, ?, 'expense', ?, ?, ?, ?)"
        );
        return $stmt->execute([$householdId, $userId, $categoryId, $amount, date('Y-m-d', strtotime($date)),
            mb_substr($description, 0, 255), $loanId]);
    }

    public function getExpense($id, $householdId) {
        $stmt = $this->db->prepare(
            "SELECT id, user_id, loan_id, amount, category_id AS category, transaction_date AS expense_date, description
             FROM transactions WHERE id = ? AND household_id = ? AND type = 'expense'"
        );
        $stmt->execute([$id, $householdId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // The newest 100 expenses, for the list on Add Expense.
    public function getRecentExpenses($householdId) {
        $stmt = $this->db->prepare(
            "SELECT t.id, t.user_id, t.loan_id, t.amount, t.transaction_date, t.description, c.name AS category, u.name AS person
             FROM transactions t JOIN transaction_categories c ON c.id = t.category_id JOIN users u ON u.id = t.user_id
             WHERE t.household_id = ? AND t.type = 'expense' ORDER BY t.transaction_date DESC, t.id DESC LIMIT 100"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateExpense($id, $categoryId, $amount, $date, $description) {
        $this->db->prepare('UPDATE transactions SET category_id = ?, amount = ?, transaction_date = ?, description = ? WHERE id = ?')
            ->execute([$categoryId, $amount, $date, mb_substr($description, 0, 255), $id]);
    }

    public function deleteExpense($id) {
        $this->db->prepare('DELETE FROM transactions WHERE id = ?')->execute([$id]);
    }

    // Used by the cart checkout. Keeps the discount as it was at the time of purchase.
    public function recordGroceryCheckout(int $user, int $household, array $cart): void {
        $summary = 'Grocery Purchase: ';
        if ($cart['discount'] > 0) {
            $summary .= 'Original ' . formatMoney($cart['original']) . ', discount ' . formatMoney($cart['discount']) . '. ';
        }
        $names = array_column($cart['items'], 'product_name');
        $summary .= implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? '…' : '');
        $category = $this->db->query("SELECT id, CURRENT_DATE AS paid_on FROM transaction_categories
            WHERE name = 'Grocery' AND type = 'expense' AND household_id IS NULL ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$category) throw new DomainException('Grocery category unavailable. Your cart was kept.');
        $this->recordExpense($user, $household, $category['id'], $cart['subtotal'], $category['paid_on'], $summary);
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
             ORDER BY c.name = 'Other', c.id"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Used by the cart. $month is 'YYYY-MM'.
    public function getTotalExpensesByCategory($userId, $category, $month, $householdId) {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(t.amount), 0) FROM transactions t JOIN transaction_categories c ON c.id = t.category_id
             WHERE t.household_id = ? AND c.name = ? AND t.type = 'expense' AND DATE_FORMAT(t.transaction_date, '%Y-%m') = ?"
        );
        $stmt->execute([$householdId, $category, $month]);
        return (float) $stmt->fetchColumn();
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
}
