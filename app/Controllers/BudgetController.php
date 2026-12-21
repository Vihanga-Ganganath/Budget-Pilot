<?php
require_once APPROOT . '/Models/Customer/BudgetService.php';
require_once APPROOT . '/Models/Customer/BudgetModel.php';

/**
 * BudgetController
 * Handles Module: Budgets.
 * Manages income recording, monthly category budget planning,
 * and dynamic calculations of Total Income and Available to Spend.
 */
class BudgetController extends Controller {
    private $budgetModel;

    public function __construct() {
        $this->budgetModel = new BudgetModel();
    }

    /**
     * Display budget planning dashboard.
     * Computes Total Income, Savings Goal, and Available to Spend.
     */
    public function index() {
        CustomerSession::requireCustomer();

        $userId = (int)$_SESSION['user_id'];
        $householdId = $_SESSION['household_id'] ?? null;
        $isHead = (($_SESSION['household_role'] ?? 'head') === 'head');
        $month = (int)date('m');
        $year = (int)date('Y');

        // Handle inline POST submissions from budgets page
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';

            if ($action === 'incomes') {
                $this->saveIncome();
                return;
            }

            if ($action === 'add_fixed' && $isHead) {
                $catId = (int)($_POST['category_id'] ?? 0);
                $customName = trim($_POST['custom_name'] ?? '');
                $amount = max(0.00, (float)($_POST['limit'] ?? 0));
                $dueDate = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
                $penaltyRate = isset($_POST['penalty_rate']) ? (float)$_POST['penalty_rate'] : 0.00;
                $durationMonths = !empty($_POST['duration_months']) ? (int)$_POST['duration_months'] : null;

                if ($catId > 0 && $amount > 0) {
                    $this->budgetModel->setOrUpdateBudget(
                        $userId, $catId, $amount, $month, $year, $dueDate, $penaltyRate, $customName, null, $durationMonths
                    );
                    Flash::set('customer_flash', 'Fixed expense added successfully.');
                }
                Redirect::to('customer/budgets');
            }

            if ($action === 'delete_fixed' && $isHead) {
                $delId = (int)($_POST['budget_id'] ?? 0);
                if ($delId > 0) {
                    $this->budgetModel->deleteBudget($delId, $householdId);
                    Flash::set('customer_flash', 'Fixed expense removed.');
                }
                Redirect::to('customer/budgets');
            }

            if ($action === 'save_plan') {
                $this->savePlan();
                return;
            }

            if ($action === 'add_income' && $isHead) {
                $name = trim($_POST['name'] ?? 'Additional Income');
                $amount = (float)($_POST['amount'] ?? 0);
                if ($amount > 0) {
                    $this->budgetModel->addAdditionalIncome($householdId, $userId, $name, $amount);
                    Flash::set('customer_flash', 'Additional income added successfully.');
                }
                Redirect::to('customer/budgets');
            }

            if ($action === 'remove_income' && $isHead) {
                $this->budgetModel->removeAdditionalIncome((int)($_POST['id'] ?? 0), $householdId);
                Flash::set('customer_flash', 'Additional income removed.');
                Redirect::to('customer/budgets');
            }
        }

        $service = new BudgetService($this->budgetModel);
        $data = $service->pageData($userId, $householdId, $isHead, isset($_GET['suggest']), false);
        $data['flash'] = Flash::pull('customer_flash');
        $data['error'] = Flash::pull('customer_error');

        $this->view('customer/budgets', $data);
    }

    /**
     * Save the monthly budget plan.
     * Loops through submitted budget categories array and saves each one using setOrUpdateBudget.
     */
    public function savePlan() {
        CustomerSession::requireCustomer();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $userId = (int)$_SESSION['user_id'];
            $month = (int)date('m');
            $year = (int)date('Y');

            (new BudgetService($this->budgetModel))->savePlan($userId, $month, $year, $_POST);
            Flash::set('customer_flash', 'Monthly plan saved successfully.');
        }

        Redirect::to('customer/budgets');
    }

    /**
     * Save or update income for users.
     */
    public function markAsPaid() {
        CustomerSession::requireCustomer();
        $userId = (int)$_SESSION['user_id'];
        $householdId = $_SESSION['household_id'] ?? null;
        $budgetId = (int)($_POST['budget_id'] ?? 0);

        if ($budgetId > 0) {
            $success = $this->budgetModel->markBudgetAsPaid($budgetId, $userId, $householdId);
            if ($success) {
                Flash::set('customer_flash', 'Fixed payment recorded as an expense and marked as paid.');
            } else {
                Flash::set('customer_error', 'Could not mark payment as paid.');
            }
        }
        Redirect::to('customer/addExpense');
    }

    public function markAllAsPaid() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Redirect::to('customer/addExpense');
        }

        CustomerSession::requireCustomer();
        $userId = (int)$_SESSION['user_id'];
        $householdId = $_SESSION['household_id'] ?? null;

        $count = $this->budgetModel->markAllBudgetsAsPaid($userId, $householdId);
        if ($count > 0) {
            Flash::set('customer_flash', "All {$count} pending fixed payments have been marked as paid and recorded.");
        } else {
            Flash::set('customer_flash', 'No pending fixed payments were found to mark as paid.');
        }
        Redirect::to('customer/addExpense');
    }

    public function saveIncome() {
        CustomerSession::requireCustomer();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $userId = (int)$_SESSION['user_id'];
            $householdId = $_SESSION['household_id'] ?? null;
            $month = (int)date('m');
            $year = (int)date('Y');

            if (isset($_POST['income']) && is_array($_POST['income'])) {
                foreach ($_POST['income'] as $targetUserId => $amount) {
                    $amt = max(0.00, (float)$amount);
                    $targetId = (int)$targetUserId;
                    $this->budgetModel->saveIncome($targetId, 'Primary Income', $amt, $month, $year);
                }
            } else {
                $source = trim($_POST['source'] ?? 'Primary Income');
                $amount = (float)($_POST['amount'] ?? 0);
                $this->budgetModel->saveIncome($userId, $source, $amount, $month, $year);
                if ($householdId && $source !== '' && $source !== 'Primary Income') {
                    $this->budgetModel->updateIncome($userId, $householdId, $amount);
                }
            }

            Flash::set('customer_flash', 'Income saved successfully.');
        }

        Redirect::to('customer/budgets');
    }
}
?>
