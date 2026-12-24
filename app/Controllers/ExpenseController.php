<?php
require_once APPROOT . '/Models/Customer/ExpenseService.php';
require_once APPROOT . '/Models/Customer/ExpenseModel.php';
require_once APPROOT . '/Models/Customer/BudgetModel.php';

/**
 * ExpenseController
 * Handles Module: Expenses.
 * Interconnects with BudgetModel to calculate Remaining Budget dynamically (Allocated Budget - Total Expenses).
 */
class ExpenseController extends Controller {
    private $expenseModel;
    private $budgetModel;

    public function __construct() {
        $this->expenseModel = new ExpenseModel();
        $this->budgetModel = new BudgetModel();
    }

    /**
     * Display the expenses overview and record entry form.
     */
    public function index() {
        $this->add();
    }

    /**
     * Add Expense action and dynamic Category Spending / Remaining Budget display.
     */
    public function add() {
        $householdId = CustomerSession::requireHousehold();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') CustomerSession::requireSpender('customer/addExpense');

        $userId = (int)$_SESSION['user_id'];

        $service = new ExpenseService($this->expenseModel, $this->budgetModel);
        $categories = $this->budgetModel->getCategories();
        $data = ['error' => '', 'old' => $_POST];

        // One-click pay actions
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_as_paid') {
            $this->markAsPaid();
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_as_paid') {
            $this->markAllAsPaid();
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $amount      = (float)($_POST['amount'] ?? 0);
            $categoryId  = (int)($_POST['category'] ?? 0);
            $date        = $_POST['expense_date'] ?? date('Y-m-d');
            $description = trim($_POST['description'] ?? '');

            if ($amount <= 0) {
                $data['error'] = 'Please enter an expense amount greater than ' . formatMoney(0) . '.';
            } elseif (!in_array($categoryId, array_column($categories, 'id'))) {
                $data['error'] = 'Please select a valid expense category.';
            } elseif (!strtotime($date)) {
                $data['error'] = 'Please provide a valid date.';
            } else {
                $service->recordCategoryExpense($userId, $householdId, $categoryId, $amount, $date, $description, CustomerSession::isHead());
                Flash::set('customer_flash', 'Expense of ' . formatMoney($amount) . ' recorded successfully.');
                Redirect::to('customer/addExpense');
            }
        }

        $data += $service->pageData($userId, $householdId, $categories);
        $data['flash']        = Flash::pullMessage('customer_flash');
        $data['notice_error'] = Flash::pull('customer_error');


        $this->view('customer/addExpense', $data);
    }

    /**
     * One-click action to mark an individual fixed budget as paid and record the expense.
     */
    public function markAsPaid() {
        $householdId = CustomerSession::requireSpender('customer/addExpense');
        $userId = (int)$_SESSION['user_id'];
        $budgetId = (int)($_POST['budget_id'] ?? 0);

        if ($budgetId > 0) {
            $success = $this->budgetModel->markBudgetAsPaid($budgetId, $userId, $householdId, CustomerSession::isHead());
            if ($success) {
                Flash::set('customer_flash', 'Fixed payment recorded as an expense and marked as paid.');
            } else {
                Flash::set('customer_error', 'Could not mark payment as paid.');
            }
        }
        Redirect::to('customer/addExpense');
    }

    /**
     * One-click action to mark all pending fixed budgets as paid and record their expenses.
     */
    public function markAllAsPaid() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Redirect::to('customer/addExpense');
        }

        $householdId = CustomerSession::requireSpender('customer/addExpense');
        $userId = (int)$_SESSION['user_id'];

        $count = $this->budgetModel->markAllBudgetsAsPaid($userId, $householdId, null, null, CustomerSession::isHead());
        if ($count > 0) {
            Flash::set('customer_flash', "{$count} pending fixed payments have been marked as paid and recorded.");
        } else {
            Flash::set('customer_flash', 'No pending fixed payments were found to mark as paid.');
        }
        Redirect::to('customer/addExpense');
    }
}
?>
