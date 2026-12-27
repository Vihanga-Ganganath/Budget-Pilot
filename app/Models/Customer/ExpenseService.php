<?php
class ExpenseService {
    private $expenseModel;
    private $budgetModel;

    public function __construct(ExpenseModel $expenseModel, BudgetModel $budgetModel) {
        $this->expenseModel = $expenseModel;
        $this->budgetModel = $budgetModel;
    }

    public function recordCategoryExpense($userId, $householdId, $categoryId, $amount, $date, $description) {
        $this->expenseModel->recordExpense($userId, $householdId, $categoryId, $amount, $date, $description);
        $this->budgetModel->markPaidIfCovered($householdId, $categoryId, $date);
    }

    // One expense this person may change, with the form's field names. The head may change all of them, a member only their own.
    // Loan payments are left out, because they already lowered the loan balance.
    public function findEditable($id, $householdId, $userId, $isHead) {
        $expense = $this->expenseModel->getExpense($id, $householdId);
        return $expense && !$expense['loan_id'] && ($isHead || (int) $expense['user_id'] === $userId) ? $expense : null;
    }

    public function updateExpense(array $expense, $householdId, $categoryId, $amount, $date, $description) {
        $this->expenseModel->updateExpense($expense['id'], $categoryId, $amount, $date, $description);
        $this->budgetModel->unmarkIfNotCovered($householdId, $expense['category'], $expense['expense_date']);
        $this->budgetModel->markPaidIfCovered($householdId, $categoryId, $date);
    }

    public function deleteExpense(array $expense, $householdId) {
        $this->expenseModel->deleteExpense($expense['id']);
        $this->budgetModel->unmarkIfNotCovered($householdId, $expense['category'], $expense['expense_date']);
    }

    public function pageData($userId, $householdId, array $categories) {
        $limits = $this->budgetModel->getRows($householdId);
        $data = ['categories' => $categories, 'spending' => [], 'plan' => []];
        foreach ($this->expenseModel->getSpendingByCategory($householdId) as $c) {
            $limit = (float) ($limits[$c['id']]['amount'] ?? 0);
            $data['plan'][$c['id']] = $limit;
            $data['spending'][] = $c + ['limit' => $limit, 'remaining' => round($limit - $c['total'], 2)];
        }
        $data['expenses'] = $this->expenseModel->getRecentExpenses($householdId);
        $data['pending_fixed'] = $this->budgetModel->getPendingFixedBudgets($householdId);
        return $data;
    }
}
