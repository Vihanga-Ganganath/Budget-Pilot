<?php
require_once APPROOT . '/Models/Customer/BudgetService.php';
require_once APPROOT . '/Models/Customer/ExpenseService.php';
require_once APPROOT . '/Models/Customer/DashboardService.php';

class CustomerController extends Controller {
    private $authModel;
    private $householdModel;
    private $settingsModel;
    private $budgetModel;
    private $expenseModel;

    public function __construct() {
        $this->authModel      = $this->model('CustomerAuth');
        $this->householdModel = $this->model('Household');
        $this->settingsModel  = $this->model('CustomerSettings');
        $this->budgetModel    = $this->model('BudgetModel');
        $this->expenseModel   = $this->model('ExpenseModel');
    }

    private function requireCustomer() {
        CustomerSession::hydrate($this->settingsModel);
    }

    private function requireHousehold() {
        $this->requireCustomer();
        return CustomerSession::requireHousehold();
    }

    public function index() {
        $this->view('home');
    }

    // ===================== AUTH =====================
    public function login() {
        if (isset($_SESSION['user_id']) && ($_SESSION['user_role'] ?? '') == 'customer') {
            Redirect::to('customer/dashboard');
        }

        $data = ['email' => '', 'error' => ''];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $data['email'] = $email;

            if ($email == '' || $password == '') {
                $data['error'] = 'Please enter your email and password.';
            } else {
                $user = $this->authModel->login($email, $password);
                if ($user === 'verify_email') $this->beginEmailVerification($email, 'customer');
                $this->model('SecurityAudit')->record($email, 'customer', is_array($user), is_array($user) ? $user['id'] : null);

                if (is_array($user)) {
                    CustomerSession::signIn($user, $this->settingsModel);
                    Redirect::to('customer/dashboard');
                }
                $data['error'] = $user;
            }
        }

        $this->view('customer/customer-login', $data);
    }

    public function register() {
        $data = ['name' => '', 'email' => '', 'errors' => []];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data['name'] = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
            $data['email'] = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $confirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

            if ($data['name'] === '' || mb_strlen($data['name']) > 100) {
                $data['errors'][] = 'Enter your full name using up to 100 characters.';
            }
            if (strlen($data['email']) > 150 || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $data['errors'][] = 'Enter a valid email address.';
            } elseif ($this->authModel->emailExists($data['email'])) {
                $data['errors'][] = 'This email is already registered.';
            }
            if (mb_strlen($password) < 8) {
                $data['errors'][] = 'Use at least 8 characters for your password.';
            } elseif ($password !== $confirm) {
                $data['errors'][] = 'Passwords do not match.';
            }

            if (!$data['errors']) {
                if ($this->authModel->register([
                    'name' => $data['name'], 'email' => $data['email'], 'password' => $password
                ])) {
                    $this->beginEmailVerification($data['email'], 'customer');
                }
                $data['errors'][] = 'Could not create the account. Please try again.';
            }
        }
        $this->view('customer/create-account', $data);
    }

    public function logout() {
        unset($_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_name'], $_SESSION['user_role']);
        session_destroy();
        Redirect::to('customer/login');
    }

    // ===================== HOUSEHOLD =====================
    public function household() {
        $householdId = $this->requireHousehold();
        $isHead      = CustomerSession::isHead();
        $data        = ['form' => '', 'old' => [], 'error' => ''];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            CustomerSession::requireHead('customer/household');
            $id = (int) ($_POST['id'] ?? 0);

            if (($_POST['action'] ?? '') == 'remove') {
                if ($this->householdModel->removeMember($id, $householdId)) {
                    Flash::set('customer_flash', 'Family member removed. Their past records were kept.', 'success');
                } else {
                    Flash::set('customer_error', 'This person could not be removed.');
                }
                Redirect::to('customer/household');
            }
            if (($_POST['action'] ?? '') == 'new_code') {
                $this->householdModel->resetJoinCode($householdId);
                Flash::set('customer_flash', 'New household code created. The old code no longer works.', 'success');
                Redirect::to('customer/household');
            }

            $member = $id ? $this->householdModel->getMember($id, $householdId) : null;
            if ($id && !$member) CustomerSession::deny('This person is not in your household.', 'customer/household');
            $managed  = !$member || $member['household_managed'];
            $role     = ($_POST['household_role'] ?? '') == 'viewer' ? 'viewer' : 'member';
            // People who joined with a code keep their own name, email and password.
            $name     = $managed ? trim($_POST['name'] ?? '') : $member['name'];
            $email    = $managed ? strtolower(trim($_POST['email'] ?? '')) : $member['email'];
            $password = $managed ? ($_POST['password'] ?? '') : '';
            $error    = $this->checkMember($id, $name, $email, $password);

            if ($error == '') {
                // A role-only edit for a self-registered member never writes their email.
                $result = $managed ? $this->authModel->checkEmailAvailability($email, $id) : true;
                if ($result === true) {
                    if ($id == 0) {
                        $this->householdModel->addMember($householdId, $name, $email, $password, $role);
                    } else {
                        $this->householdModel->updateMember($id, $householdId, $name, $email, $password, $role);
                    }
                    Flash::set('customer_flash', $id ? 'Family member updated.' : 'Family member added. They can now log in with this email.', 'success');
                    Redirect::to('customer/household');
                }
                $error = $result === 'duplicate' ? 'This email is already registered.' : 'Could not save this member. Please try again.';
            }

            $data['form']  = ($id == 0) ? 'add' : 'edit';
            $data['old']   = ['id' => $id, 'name' => $name, 'email' => $email, 'household_role' => $role, 'household_managed' => $managed];
            $data['error'] = $error;
        }

        if ($isHead && isset($_GET['add'])) $data['form'] = 'add';
        if ($isHead && isset($_GET['edit'])) {
            $member = $this->householdModel->getMember((int) $_GET['edit'], $householdId);
            if ($member) {
                $data['form'] = 'edit';
                $data['old']  = $member;
            }
        }

        $data['is_head'] = $isHead;
        $data['join_code'] = $isHead ? $this->householdModel->getJoinCode($householdId) : '';
        $data['notice_error'] = Flash::pull('customer_error');
        $data['members'] = $this->householdModel->getMembers($householdId);
        $data['summary'] = $this->householdModel->getSummary($householdId);
        $data['flash']   = Flash::pullMessage('customer_flash');

        $this->view('customer/household', $data);
    }

    // Shown to customers who are not in a household yet.
    public function householdSetup() {
        $this->requireCustomer();
        if (!empty($_SESSION['household_id'])) Redirect::to('customer/household');

        $userId = (int) $_SESSION['user_id'];
        $data = ['error' => '', 'name' => $_SESSION['user_name'] . "'s Household", 'code' => ''];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $action = $_POST['action'] ?? '';
            if ($action == 'create') {
                $data['name'] = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
                if ($data['name'] == '' || strlen($data['name']) > 100) {
                    $data['error'] = 'Enter a household name of up to 100 characters.';
                } else {
                    $this->householdModel->createHousehold($userId, $data['name']);
                    Flash::set('customer_flash', 'Your household is ready.', 'success');
                    Redirect::to('customer/household');
                }
            } elseif ($action == 'join') {
                $data['code'] = trim(is_string($_POST['code'] ?? null) ? $_POST['code'] : '');
                if ($this->householdModel->joinHousehold($userId, $data['code'])) {
                    Flash::set('customer_flash', 'You have joined the household.', 'success');
                    Redirect::to('customer/household');
                }
                $data['error'] = 'This household code is not valid. Ask the account holder for the current one.';
            }
        }

        $this->view('customer/household-setup', $data);
    }

    private function checkMember($id, $name, $email, $password) {
        if ($name == '' || $email == '') return 'Please enter the name and email.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
        if ($id == 0 && $password == '') return 'Please enter a password for the new member.';
        if ($password != '' && strlen($password) < 8) return 'Password must be at least 8 characters.';
        return '';
    }

    // ===================== SETTINGS =====================
    public function settings() {
        $this->requireCustomer();
        $id = (int) $_SESSION['user_id'];
        $user = $this->settingsModel->getProfile($id);
        if (!$user) Redirect::to('customer/logout');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $form = $_POST['form'] ?? '';
            $error = 'Please select a valid settings action.';
            if ($form === 'profile') {
                $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
                $error = 'Enter a full name of up to 100 characters.';
                if ($name !== '' && mb_strlen($name) <= 100) {
                    $error = 'Could not save your name.';
                    if ($this->settingsModel->updateName($id, $name)) {
                        $_SESSION['user_name'] = $name;
                        $error = '';
                    }
                }
            } elseif ($form === 'photo') {
                $error = $this->savePhoto($id, $user['profile_picture_url']);
            } elseif ($form === 'password') {
                $current = $_POST['current_password'] ?? '';
                $error = 'Current password is incorrect.';
                if (is_string($current) && password_verify($current, $user['password_hash'])) {
                    $error = $this->changePassword($user);
                }
            }
            Flash::set('customer_flash', $error ?: 'Your changes have been saved.', $error ? 'error' : 'success');
            Redirect::to('customer/settings');
        }

        $this->view('customer/settings', [
            'name' => $user['name'],
            'email' => $user['email'],
            'photo' => CustomerSession::photoUrl($user['profile_picture_url']),
            'flash' => Flash::pull('customer_flash'),
            'flash_type' => Flash::pull('customer_flash_type', 'success')
        ]);
    }

    private function savePhoto(int $id, $previous): string {
        $file = $_FILES['photo'] ?? [];
        $tmp = $file['tmp_name'] ?? '';
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
            || filesize($tmp) > 2 * 1024 * 1024) {
            return 'Choose a photo up to 2 MB.';
        }
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $image = @getimagesize($tmp);
        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if ($extension === 'jpeg') $extension = 'jpg';
        if (!isset($types[$mime]) || $extension !== $types[$mime] || ($image['mime'] ?? '') !== $mime) {
            return 'Choose a JPG, PNG, GIF or WebP image.';
        }
        $dir = APPROOT . '/../public/assets/img/avatars/';
        $filename = 'u' . $id . '_' . bin2hex(random_bytes(16)) . '.' . $types[$mime];
        if (!is_writable($dir) || !move_uploaded_file($tmp, $dir . $filename)) {
            return 'Could not store your photo. Please try again.';
        }
        try {
            $saved = $this->settingsModel->updatePhoto($id, $filename);
        } catch (PDOException $e) {
            error_log('Customer photo update failed: ' . $e->getMessage());
            $saved = false;
        }
        if (!$saved) {
            unlink($dir . $filename);
            return 'Could not save your photo. Please try again.';
        }
        $_SESSION['user_photo'] = CustomerSession::photoUrl($filename);
        // Only clean up app-generated filenames belonging to this user. Leave shared paths alone.
        if (is_string($previous) && preg_match('/^u' . $id . '_(?:[0-9]{10}_[a-f0-9]{6}|[a-f0-9]{32})\.(?:jpe?g|png|gif|webp)$/D', $previous)
            && is_file($dir . $previous) && !is_link($dir . $previous)) {
            unlink($dir . $previous);
        }
        return '';
    }

    private function changePassword(array $user): string {
        $new = $_POST['new_password'] ?? '';
        if (!is_string($new) || mb_strlen($new) < 8 || strlen($new) > 72 || strpos($new, "\0") !== false) {
            return 'Use at least 8 characters and no more than 72 bytes.';
        }
        if ($new !== ($_POST['confirm_password'] ?? null)) return 'New passwords do not match.';
        if (password_verify($new, $user['password_hash'])) return 'Choose a different password.';
        if (!$this->settingsModel->updatePassword($user['id'], $user['password_hash'], $new)) {
            return 'Could not change your password. Please try again.';
        }
        unset($_SESSION['reset_challenge']);
        session_regenerate_id(true);
        return '';
    }

    // ===================== FORGOT PASSWORD =====================
    public function forgot() {
        require_once APPROOT . '/Controllers/EmailController.php';
        (new EmailController())->forgot('customer');
    }

    // ===================== BUDGETS =====================
    // Core dispatches /customer/loans/... to this action.
    public function loans(...$segments) {
        CustomerSession::requireCustomer();
        require_once APPROOT . '/Controllers/BudgetController.php';
        (new BudgetController())->loans(...$segments);
    }

    public function budgets() {
        $householdId = $this->requireHousehold();
        $userId      = (int) $_SESSION['user_id'];
        $isHead      = CustomerSession::isHead();
        $error       = '';

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            CustomerSession::requireHead('customer/budgets');
            $error = $this->handleBudgetPost($householdId, $userId);
            if ($error == '') Redirect::to('customer/budgets');
        }

        $service = new BudgetService($this->budgetModel);
        $data = $service->pageData($userId, $householdId, $isHead, isset($_GET['suggest']), true);
        $data['flash'] = Flash::pullMessage('customer_flash');
        $data['error'] = $error ?: Flash::pull('customer_error');
        $this->view('customer/budgets', $data);
    }

    private function handleBudgetPost($householdId, $userId) {
        $action = $_POST['action'] ?? '';
        $month  = (int) date('m');
        $year   = (int) date('Y');

        if ($action == 'incomes') {
            foreach (is_array($_POST['income'] ?? null) ? $_POST['income'] : [] as $targetId => $amount) {
                // Skips anyone who is not in this household.
                $this->budgetModel->updateIncome((int) $targetId, $householdId, max(0, (float) $amount));
            }
            Flash::set('customer_flash', 'Income saved.', 'success');
            return '';
        }
        if ($action == 'add_income') {
            $name   = trim($_POST['name'] ?? '');
            $amount = (float) ($_POST['amount'] ?? 0);
            if ($name == '' || $amount <= 0) return 'Enter a name and an amount above 0 for the additional income.';
            $this->budgetModel->addAdditionalIncome($householdId, $userId, $name, $amount);
            Flash::set('customer_flash', 'Additional income added.', 'success');
            return '';
        }
        if ($action == 'remove_income') {
            $this->budgetModel->removeAdditionalIncome((int) ($_POST['id'] ?? 0), $householdId);
            Flash::set('customer_flash', 'Additional income removed.', 'success');
            return '';
        }
        if ($action == 'add_fixed') {
            return $this->addFixedBudget($userId, $month, $year);
        }
        if ($action == 'delete_fixed') {
            $delId = (int) ($_POST['budget_id'] ?? 0);
            if ($delId > 0) {
                $this->budgetModel->deleteBudget($delId, $householdId);
                Flash::set('customer_flash', 'Fixed expense removed.', 'success');
            }
            return '';
        }
        if ($action == 'save_plan') {
            (new BudgetService($this->budgetModel))->savePlan($userId, $month, $year, $_POST);
            Flash::set('customer_flash', 'Monthly plan saved.', 'success');
        }
        return '';
    }

    private function addFixedBudget($userId, int $month, int $year): string {
        $catId = (int) ($_POST['category_id'] ?? 0);
        $amt   = max(0.0, (float) ($_POST['limit'] ?? 0));
        if ($catId <= 0 || $amt <= 0) return 'Please select a category and enter an amount greater than 0.';
        $this->budgetModel->setOrUpdateBudget(
            $userId, $catId, $amt, $month, $year,
            $_POST['due_date'] ?? null,
            (float) ($_POST['penalty_rate'] ?? 0),
            trim($_POST['custom_name'] ?? ''),
            null,
            !empty($_POST['duration_months']) ? (int) $_POST['duration_months'] : null
        );
        Flash::set('customer_flash', 'Fixed expense added to monthly plan.', 'success');
        return '';
    }

    // ===================== DASHBOARD & EXPENSES =====================
    public function dashboard() {
        $householdId = $this->requireHousehold();
        $userId      = (int) $_SESSION['user_id'];
        $service = new DashboardService($this->budgetModel, $this->expenseModel);
        $data = $service->pageData($userId, $householdId);
        $data['flash'] = Flash::pullMessage('customer_flash');
        $this->view('customer/dashboard', $data);
    }

    public function addExpense() {
        $householdId = $this->requireHousehold();
        $userId      = (int) $_SESSION['user_id'];
        $service = new ExpenseService($this->expenseModel, $this->budgetModel);
        $categories  = $this->budgetModel->getCategories();
        $data        = ['error' => '', 'old' => $_POST];

        $action = $_POST['action'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] == 'POST') CustomerSession::requireSpender('customer/addExpense');
        if ($_SERVER['REQUEST_METHOD'] == 'POST' && $action == 'mark_as_paid')     { $this->markAsPaid();     return; }
        if ($_SERVER['REQUEST_METHOD'] == 'POST' && $action == 'mark_all_as_paid') { $this->markAllAsPaid();  return; }

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $amount      = (float) ($_POST['amount'] ?? 0);
            $categoryId  = (int) ($_POST['category'] ?? 0);
            $date        = $_POST['expense_date'] ?? '';
            $description = trim($_POST['description'] ?? '');

            if ($amount <= 0)                                       $data['error'] = 'Please enter an amount above 0.';
            elseif (!in_array($categoryId, array_column($categories, 'id'))) $data['error'] = 'Please choose a category.';
            elseif (!strtotime($date))                              $data['error'] = 'Please choose a date.';
            else {
                $service->recordCategoryExpense($userId, $householdId, $categoryId, $amount, $date, $description, CustomerSession::isHead());
                Flash::set('customer_flash', 'Expense saved.', 'success');
                Redirect::to('customer/addExpense');
            }
        }

        $data += $service->pageData($userId, $householdId, $categories);
        $data['flash']         = Flash::pullMessage('customer_flash');
        $data['notice_error']  = Flash::pull('customer_error');

        $this->view('customer/addExpense', $data);
    }

    public function markAsPaid() {
        $this->requireCustomer();
        CustomerSession::requireSpender('customer/addExpense');
        $budgetId = (int) ($_POST['budget_id'] ?? 0);
        if ($budgetId > 0) {
            $ok = $this->budgetModel->markBudgetAsPaid($budgetId, (int) $_SESSION['user_id'], $_SESSION['household_id'], CustomerSession::isHead());
            if ($ok) Flash::set('customer_flash', 'Fixed payment recorded as an expense and marked as paid.', 'success');
            else Flash::set('customer_error', 'Could not mark payment as paid. Only the account holder can pay loans.');
        }
        Redirect::to('customer/addExpense');
    }

    public function markAllAsPaid() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Redirect::to('customer/addExpense');
        }

        $this->requireCustomer();
        CustomerSession::requireSpender('customer/addExpense');
        $count = $this->budgetModel->markAllBudgetsAsPaid((int) $_SESSION['user_id'], $_SESSION['household_id'], null, null, CustomerSession::isHead());
        Flash::set('customer_flash', $count > 0
            ? "{$count} pending fixed payments have been marked as paid and recorded."
            : 'No pending fixed payments were found to mark as paid.', 'success');
        Redirect::to('customer/addExpense');
    }

    // ===================== CATALOG & CART DELEGATES =====================
    public function grocery() {
        $this->requireCustomer();
        $this->view('customer/grocery', ['products' => $this->model('Product')->getCatalogProducts()]);
    }

    public function product_detail($id = 1) {
        $this->requireCustomer();
        $id = max(1, (int) $id);
        $product = $this->model('Product')->getCatalogProduct($id);
        $alternatives = $product ? $this->model('RecommendationModel')->alternativesFor([$product]) : [];
        $this->view('customer/product_detail', ['product' => $product, 'alternatives' => $alternatives[$id] ?? []]);
    }

    private function cartController(): CartController {
        $this->requireCustomer();
        require_once APPROOT . '/Controllers/CartController.php';
        return new CartController();
    }

    public function cart() {
        return $this->cartController()->index();
    }

    public function addToCart($productId = null) {
        return $this->cartController()->add($productId);
    }

    public function swap() {
        return $this->cartController()->swap();
    }

    public function analytics() {
        $household = $this->requireHousehold();
        require_once APPROOT . '/Models/Customer/AnalyticsService.php';
        $period = $_GET['period'] ?? 'monthly';
        $report = new AnalyticsService((new Database())->getConnection());
        $this->view('customer/analytics', $report->pageData($household, is_string($period) ? $period : 'monthly'));
    }
    public function notifications() {
        $this->requireCustomer();
        $userId = (int)$_SESSION['user_id'];
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $this->budgetModel->checkEarlyReminders($userId);
        }
        require_once APPROOT . '/Libraries/NotificationCenter.php';
        NotificationCenter::render($this,'customer',$userId);
    }
    public function product()                { $this->requireCustomer(); $this->view('customer/product'); }
}
