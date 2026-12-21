<?php
class DashboardService {
    private $budgetModel;
    private $expenseModel;
    private $noticeModel;

    public function __construct(BudgetModel $budgetModel, ExpenseModel $expenseModel, Notice $noticeModel) {
        $this->budgetModel = $budgetModel;
        $this->expenseModel = $expenseModel;
        $this->noticeModel = $noticeModel;
    }

    public function pageData($userId, $householdId) {
        $month       = (int) date('m');
        $year        = (int) date('Y');

        $this->budgetModel->checkEarlyReminders($userId, $month, $year);
        $this->budgetModel->checkOverdueBudgets($userId, $month, $year);

        $totalIncome = $this->budgetModel->getTotalMonthlyIncome($userId, $month, $year);
        $incomes = $this->budgetModel->getIncomes($householdId);
        $extras = $this->budgetModel->getAdditionalIncomes($householdId);
        $totalIncome = max($totalIncome, array_sum(array_column($incomes, 'monthly_income')) + array_sum(array_column($extras, 'amount')));
        $savings     = (float) ($this->budgetModel->getSavingsGoal($householdId)['target_amount'] ?? 0);
        $available   = max(0, $totalIncome - $savings);

        $spending = $this->expenseModel->getSpendingByCategory($householdId);
        $spent    = array_sum(array_column($spending, 'total'));
        $budget   = array_sum($this->budgetModel->getPlan($householdId));

        $remaining = ($budget > 0 ? $budget : $available) - $spent;

        return [
            'notices'            => $this->noticeModel->getActiveForAudience('customer'),
            'total_income'       => $totalIncome,
            'savings_goal'       => $savings,
            'available_to_spend' => $available,
            'total_expenses'     => $spent,
            'remaining_budget'   => $remaining,
            'spending'           => $spending,
            'transactions'       => $this->expenseModel->getTransactions($householdId),
        ];
    }
}
