<?php
require_once APPROOT . '/Models/Customer/PaymentReminder.php';
class DashboardService {
    private $budgetModel;
    private $expenseModel;

    public function __construct(BudgetModel $budgetModel, ExpenseModel $expenseModel) {
        $this->budgetModel = $budgetModel;
        $this->expenseModel = $expenseModel;
    }

    public function pageData($userId, $householdId) {
        // Belongs to notifications: creates the due date reminders when the customer visits.
        try { (new PaymentReminder())->generate((int) $userId); }
        catch (Throwable $e) { error_log('Payment reminders: ' . $e->getMessage()); }

        $totalIncome = $this->budgetModel->getTotalIncome($householdId);
        $savings     = $this->budgetModel->getSavings($householdId);
        $available   = max(0, $totalIncome - $savings);

        $spending = $this->expenseModel->getSpendingByCategory($householdId);
        $spent    = array_sum(array_column($spending, 'total'));
        $budget   = array_sum(array_column($this->budgetModel->getRows($householdId), 'amount'));

        $remaining = ($budget > 0 ? $budget : $available) - $spent;

        return [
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
