<?php
require_once APPROOT . '/Models/Customer/BudgetModel.php';

/** The Budgets page. /customer/budgets runs this controller. */
class BudgetController extends Controller {
    private $budgetModel;

    public function __construct() {
        $this->budgetModel = new BudgetModel();
    }

    // The "Paid it" buttons. /budget/pay runs this.
    public function pay() {
        $householdId = CustomerSession::requireSpender('customer/budgets');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $userId = (int) $_SESSION['user_id'];
            $paid = isset($_POST['bill'])
                ? $this->budgetModel->payUtility($userId, $householdId, $_POST['bill'], $_POST['amount'] ?? 0)
                : $this->budgetModel->markBudgetAsPaid((int) ($_POST['budget_id'] ?? 0), $userId, $householdId, CustomerSession::isHead());
            if ($paid) Flash::set('customer_flash', 'Payment recorded.', 'success');
            else Flash::set('customer_error', 'This payment could not be recorded. Check the amount, or it may already be paid.');
        }
        Redirect::to('customer/budgets');
    }

    public function index() {
        $householdId = CustomerSession::requireHousehold();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            CustomerSession::requireHead('customer/budgets');
            if (($_POST['action'] ?? '') === 'income') {
                $changed = $this->budgetModel->saveIncomes($householdId, $_POST['income'] ?? []);
                Flash::set('customer_flash', $changed
                    ? 'Income saved. Your total income changed, so the variable expenses are back to 0. Click Suggest Plan for a new plan.'
                    : 'Income saved.', 'success');
                Redirect::to('customer/budgets');
            }
            try {
                $fixed = ($_POST['action'] ?? '') === 'fixed';
                $this->budgetModel->save((int) $_SESSION['user_id'], $householdId, $_POST, $fixed);
                Flash::set('customer_flash', $fixed ? 'Fixed expenses saved.' : 'Variable expenses and savings saved.', 'success');
                $over = $this->budgetModel->getOverPlanned($householdId);
                if ($over > 0) {
                    Flash::set('customer_error', 'Your expenses and savings are ' . formatMoney($over) . ' more than your income. '
                        . ($fixed ? 'Click Suggest Plan, then Save Variable Expenses, to fit the plan to your new fixed expenses.' : 'Lower some of them.'));
                }
            } catch (DomainException $e) {
                Flash::set('customer_error', $e->getMessage());
            }
            Redirect::to('customer/budgets');
        }

        $this->view('customer/budgets', [
            'is_head'     => CustomerSession::isHead(),
            'incomes'     => $this->budgetModel->getIncomes($householdId),
            'rows'        => $this->budgetModel->getRows($householdId),
            'loans'       => $this->budgetModel->getLoans($householdId),
            'extras'      => $this->budgetModel->getExtras($householdId),
            'savings'     => $this->budgetModel->getSavings($householdId),
            'history'     => $this->budgetModel->getHistory($householdId),
            'percentages' => $this->budgetModel->getPlanPercentages(),
            'flash'       => Flash::pullMessage('customer_flash'),
            'error'       => Flash::pull('customer_error'),
        ]);
    }
}
