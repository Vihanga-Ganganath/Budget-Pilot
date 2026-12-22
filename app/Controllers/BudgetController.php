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

    private function allowHistory(): bool {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->loanError(405, 'Use GET.');
            return false;
        }
        $token = $_SERVER['HTTP_X_HISTORY_CSRF'] ?? '';
        if (empty($_SESSION['history_csrf']) || !hash_equals($_SESSION['history_csrf'], $token)) {
            $this->loanError(403, 'Refresh the budget page to view history.');
            return false;
        }
        return true;
    }

    public function history($category = '', $budget = '0') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $user = CustomerSession::requireCustomer();
        if (!$this->allowHistory()) return;
        $household = (int)($_SESSION['household_id'] ?? 0);
        if (!$household) return $this->loanError(403, 'Household required.');
        if (!ctype_digit($category) || !ctype_digit($budget)) return $this->loanError(404, 'Card not found.');
        $data = $this->model('ExpenseModel')->fixedHistory($user, $household, (int)$category, (int)$budget);
        if (!$data) return $this->loanError(404, 'Card not found.');
        echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function loans(...$segments) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $user = CustomerSession::requireCustomer();
        $household = (int)($_SESSION['household_id'] ?? 0);
        $ledger = $this->budgetModel->loans();
        if (!$household) return $this->loanError(403, 'Household required.');

        if (count($segments) === 2 && $segments[1] === 'history' && ctype_digit($segments[0])) {
            if (!$this->allowHistory()) return;
            $data = $ledger->history($user, $household, (int)$segments[0]);
            if (!$data) return $this->loanError(404, 'Loan not found.');
            echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        if ($segments !== ['payment'] && $segments !== ['setup']) return $this->loanError(404, 'Unknown action.');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return $this->loanError(405, 'Use POST.');
        if (($_SESSION['household_role'] ?? '') !== 'head' || empty($_SESSION['loan_csrf'])
            || !is_string($_POST['loan_csrf'] ?? null) || !hash_equals($_SESSION['loan_csrf'], $_POST['loan_csrf'])) {
            return $this->loanError(403, 'Access denied. Refresh your budget.');
        }
        foreach ($_POST as $value) {
            if (!is_string($value)) return $this->loanError(422, 'Invalid form fields.');
        }
        if (!ctype_digit($_POST['budget_id'] ?? '')) return $this->loanError(422, 'Select a saved budget.');
        $setup = $segments === ['setup'];
        try {
            $id = $ledger->save($user, $household, (int)$_POST['budget_id'], $_POST, $setup);
        } catch (DomainException $e) {
            return $this->loanError(422, $e->getMessage());
        } catch (PDOException $e) {
            error_log('Loan transaction failed: ' . $e->getCode());
            return $this->loanError(409, 'Could not save this loan. Reload and check the installment.');
        }
        Flash::set('customer_flash', $setup ? 'Loan linked.' : 'Loan payment recorded.', 'success');
        echo json_encode(['loan_id' => $id]);
    }

    private function loanError(int $status, string $error): void {
        http_response_code($status);
        echo json_encode(['error' => $error]);
    }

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
