<?php
class ExpenseService {
    private $expenseModel;
    private $budgetModel;

    public function __construct(ExpenseModel $expenseModel, BudgetModel $budgetModel) {
        $this->expenseModel = $expenseModel;
        $this->budgetModel = $budgetModel;
    }

    public function recordCategoryExpense($userId, $householdId, $categoryId, $amount, $date, $description) {
        $this->expenseModel->recordExpense($userId, $categoryId, $amount, $date, $description, $householdId);
        $this->budgetModel->markBudgetPaidIfCovered($userId, $categoryId, $date, $householdId);
    }

    public function pageData($userId, $householdId, array $categories) {
        $spending = $plan = [];
        foreach ($categories as $c) {
            $catId = (int) $c['id'];
            $limit = $this->budgetModel->getBudgetByCategory($userId, $catId, date('Y-m-01'), $householdId);
            $spent = $this->expenseModel->getTotalExpensesByCategory($userId, $catId, date('Y-m'), $householdId);
            $plan[$catId] = $limit;
            $spending[]   = ['id' => $catId, 'name' => $c['name'], 'total' => $spent, 'limit' => $limit, 'remaining' => round($limit - $spent, 2)];
        }

        $data['categories']    = $categories;
        $data['spending']      = $spending;
        $data['plan']          = $plan;
        $data['pending_fixed'] = $this->budgetModel->getPendingFixedBudgets($userId, $householdId);
        return $data;
    }
}
