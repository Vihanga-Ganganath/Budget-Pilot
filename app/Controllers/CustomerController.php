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
        CustomerSession::hydrate($this->householdModel, $this->settingsModel);
    }

    private function savePhoto($file) {
        if (!$file || $file['error'] != UPLOAD_ERR_OK) return null;
        if ($file['size'] > 2 * 1024 * 1024 || !getimagesize($file['tmp_name'])) return null;

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) return null;

        $fileName = 'u_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $folder   = dirname(APPROOT) . '/public/assets/img/avatars/';
        return move_uploaded_file($file['tmp_name'], $folder . $fileName) ? $fileName : null;
    }

    public function index() {
        $this->view('home');
    }

    // ===================== AUTH =====================
    public function login() {
        if (isset($_SESSION['user_id']) && ($_SESSION['user_role'] ?? '') == 'customer') {
            Redirect::to('customer/dashboard');
        }

        $data = ['email' => $_COOKIE['customer_remember'] ?? '', 'error' => ''];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $email    = strtolower(trim($_POST['email'] ?? ''));
            $password = $_POST['password'] ?? '';
            $data['email'] = $email;

            if ($email == '' || $password == '') {
                $data['error'] = 'Please enter your email and password.';
            } else {
                $user = $this->authModel->login($email, $password);
                $this->model('SecurityAudit')->record($email, 'customer', is_array($user), is_array($user) ? $user['id'] : null);

                if (is_array($user)) {
                    CustomerSession::signIn($user, $this->settingsModel);

                    $expiry = !empty($_POST['remember']) ? time() + 30 * 24 * 3600 : time() - 3600;
                    setcookie('customer_remember', !empty($_POST['remember']) ? $email : '', $expiry, '/');
                    Redirect::to('customer/dashboard');
                }
                $data['error'] = $user;
            }
        }

        $this->view('customer/customer-login', $data);
    }

    public function register() {
        $data = ['error' => '', 'old' => $_POST];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $owner = [
                'name'     => trim($_POST['name'] ?? ''),
                'email'    => strtolower(trim($_POST['email'] ?? '')),
                'password' => $_POST['password'] ?? '',
                'nic'      => strtoupper(trim($_POST['nic'] ?? '')),
                'gender'   => ($_POST['gender'] ?? '') != '' ? $_POST['gender'] : null,
                'age'      => ($_POST['age'] ?? '') != '' ? (int) $_POST['age'] : null,
                'income'   => (float) ($_POST['income'] ?? 0),
                'savings'  => (float) ($_POST['savings'] ?? 0),
                'photo'    => null,
            ];

            $error = $this->checkSignup($owner);
            if ($error == '') {
                $owner['photo'] = $this->savePhoto($_FILES['photo'] ?? null);
                if ($this->authModel->register($owner)) {
                    Redirect::to('customer/login?registered=1');
                }
                $error = 'Could not create the account. Please try again.';
            }
            $data['error'] = $error;
        }

        $this->view('customer/create-account', $data);
    }

    private function checkSignup($owner) {
        if ($owner['name'] == '' || $owner['email'] == '' || $owner['password'] == '' || $owner['nic'] == '') {
            return 'Please fill your name, email, password and NIC.';
        }
        if (!filter_var($owner['email'], FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
        if (strlen($owner['password']) < 8) return 'Password must be at least 8 characters.';
        if ($owner['age'] !== null && ($owner['age'] < 13 || $owner['age'] > 120)) return 'Age must be between 13 and 120.';
        if ($owner['gender'] !== null && !in_array($owner['gender'], ['male', 'female'])) return 'Please select a gender.';
        if ($owner['income'] < 0 || $owner['savings'] < 0) return 'Income and savings cannot be negative.';
        if (empty($_POST['terms'])) return 'Please agree to the Terms of Service and Privacy Policy.';
        if ($this->authModel->emailExists($owner['email'])) return 'This email is already registered.';
        return '';
    }

    public function logout() {
        unset($_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_name'], $_SESSION['user_role']);
        session_destroy();
        Redirect::to('customer/login');
    }

    // ===================== HOUSEHOLD =====================
    public function household() {
        $this->requireCustomer();
        $householdId = $_SESSION['household_id'];
        $isHead      = ($_SESSION['household_role'] == 'head');
        $data        = ['form' => '', 'old' => [], 'error' => ''];

        if ($_SERVER['REQUEST_METHOD'] == 'POST' && $isHead) {
            $id = (int) ($_POST['id'] ?? 0);

            if (($_POST['action'] ?? '') == 'remove') {
                $this->householdModel->removeMember($id, $householdId);
                Flash::set('customer_flash', 'Family member removed.', 'success');
                Redirect::to('customer/household');
            }

            $name     = trim($_POST['name'] ?? '');
            $email    = strtolower(trim($_POST['email'] ?? ''));
            $password = $_POST['password'] ?? '';
            $error    = $this->checkMember($id, $name, $email, $password);

            if ($error == '') {
                if ($id == 0) {
                    $this->householdModel->addMember($householdId, $name, $email, $password);
                    Flash::set('customer_flash', 'Family member added. They can now log in with this email.', 'success');
                } else {
                    $this->householdModel->updateMember($id, $householdId, $name, $email, $password);
                    Flash::set('customer_flash', 'Family member updated.', 'success');
                }
                Redirect::to('customer/household');
            }

            $data['form']  = ($id == 0) ? 'add' : 'edit';
            $data['old']   = ['id' => $id, 'name' => $name, 'email' => $email];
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
        $data['members'] = $this->householdModel->getMembers($householdId);
        $data['summary'] = $this->householdModel->getSummary($householdId);
        $data['flash']   = Flash::pullMessage('customer_flash');

        $this->view('customer/household', $data);
    }

    private function checkMember($id, $name, $email, $password) {
        if ($name == '' || $email == '') return 'Please enter the name and email.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
        if ($id == 0 && $password == '') return 'Please enter a password for the new member.';
        if ($password != '' && strlen($password) < 8) return 'Password must be at least 8 characters.';
        if ($this->householdModel->emailUsed($email, $id)) return 'This email is already registered.';
        return '';
    }

    // ===================== SETTINGS =====================
    public function settings() {
        $this->requireCustomer();
        $userId = $_SESSION['user_id'];
        $data   = ['error' => '', 'pwError' => '', 'tfaError' => ''];
        $user   = $this->settingsModel->getProfile($userId);

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $form = $_POST['form'] ?? '';
            if ($form == 'profile')  $this->handleProfileUpdate($userId, $user, $data);
            if ($form == 'password') $this->handlePasswordUpdate($userId, $user, $data);
            if ($form == 'tfa_on')   $this->handleTfaEnable($userId, $user, $data);
            if ($form == 'tfa_off')  $this->handleTfaDisable($userId, $user, $data);
        }

        $data['user']   = $user;
        $data['people'] = $this->householdModel->getMembers($_SESSION['household_id']);
        $data['flash']  = Flash::pullMessage('customer_flash');

        $this->view('customer/settings', $data);
    }

    private function handleProfileUpdate($userId, &$user, &$data) {
        $p = [
            'name'     => trim($_POST['name'] ?? ''),
            'email'    => strtolower(trim($_POST['email'] ?? '')),
            'nic'      => strtoupper(trim($_POST['nic'] ?? '')),
            'age'      => ($_POST['age'] ?? '') != '' ? (int) $_POST['age'] : null,
            'gender'   => ($_POST['gender'] ?? '') != '' ? $_POST['gender'] : null,
            'income'   => (float) ($_POST['income'] ?? 0),
            'savings'  => (float) ($_POST['savings'] ?? 0),
            'currency' => CURRENCY_CODE,
            'photo'    => null,
        ];

        $error = $this->checkProfile($userId, $p);
        if ($error != '') {
            $data['error'] = $error;
            $user = array_merge($user, $p, [
                'monthly_income'     => $p['income'],
                'financial_goals'    => $p['savings'],
                'preferred_currency' => $p['currency'],
            ]);
            return;
        }

        $p['photo'] = $this->savePhoto($_FILES['photo'] ?? null);
        $this->settingsModel->updateProfile($userId, $p);
        $_SESSION['user_name'] = $p['name'];
        if ($p['photo']) $_SESSION['user_photo'] = CustomerSession::photoUrl($p['photo']);
        if ($_SESSION['household_role'] == 'head') {
            $this->budgetModel->setSavingsGoal($_SESSION['household_id'], $p['savings']);
        }

        $msg = (!$p['photo'] && !empty($_FILES['photo']['name']))
            ? 'Profile saved, but the photo was not: use a JPG, PNG or WEBP image under 2 MB.'
            : 'Your profile has been saved.';
        Flash::set('customer_flash', $msg, 'success');
        Redirect::to('customer/settings');
    }

    private function handlePasswordUpdate($userId, $user, &$data) {
        $current = $_POST['current'] ?? '';
        $new     = $_POST['new'] ?? '';

        if (!password_verify($current, $user['password_hash'])) {
            $data['pwError'] = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $data['pwError'] = 'New password must be at least 8 characters.';
        } elseif ($new != ($_POST['confirm'] ?? '')) {
            $data['pwError'] = 'New passwords do not match.';
        } else {
            $this->settingsModel->updatePassword($userId, $new);
            Flash::set('customer_flash', 'Your password has been changed.', 'success');
            Redirect::to('customer/settings');
        }
    }

    private function handleTfaEnable($userId, $user, &$data) {
        $pin = $_POST['pin'] ?? '';
        if (!password_verify($_POST['password'] ?? '', $user['password_hash'])) {
            $data['tfaError'] = 'Current password is incorrect.';
        } elseif (!preg_match('/^[0-9]{6}$/', $pin)) {
            $data['tfaError'] = 'The PIN must be exactly 6 digits.';
        } elseif (in_array($pin, ['123456', '654321']) || preg_match('/^(\d)\1{5}$/', $pin)) {
            $data['tfaError'] = 'This PIN is too easy to guess. Choose another one.';
        } elseif ($pin != ($_POST['pin_confirm'] ?? '')) {
            $data['tfaError'] = 'The two PINs do not match.';
        } else {
            $this->settingsModel->enableTwoFactor($userId, $pin);
            Flash::set('customer_flash', 'Two-factor authentication is on. Forgot Password will now ask for your PIN.', 'success');
            Redirect::to('customer/settings');
        }
    }

    private function handleTfaDisable($userId, $user, &$data) {
        if (!password_verify($_POST['password'] ?? '', $user['password_hash'])) {
            $data['tfaError'] = 'Current password is incorrect.';
            return;
        }
        $this->settingsModel->disableTwoFactor($userId);
        Flash::set('customer_flash', 'Two-factor authentication is off.', 'success');
        Redirect::to('customer/settings');
    }

    private function checkProfile($userId, $p) {
        if ($p['name'] == '' || $p['email'] == '') return 'Name and email cannot be empty.';
        if (!filter_var($p['email'], FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
        if ($p['age'] !== null && ($p['age'] < 13 || $p['age'] > 120)) return 'Age must be between 13 and 120.';
        if ($p['gender'] !== null && !in_array($p['gender'], ['male', 'female', 'other', 'prefer_not_to_say'])) return 'Please select a gender.';
        if ($p['income'] < 0 || $p['savings'] < 0) return 'Income and savings goal cannot be negative.';
        if ($this->householdModel->emailUsed($p['email'], $userId)) return 'This email is already registered.';
        return '';
    }

    // ===================== FORGOT PASSWORD =====================
    public function forgot() {
        $data = ['step' => 'email', 'email' => '', 'error' => ''];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $step = $_POST['step'] ?? 'email';

            if ($step == 'email' || $step == 'pin') {
                $email = strtolower(trim($_POST['email'] ?? ''));
                $data['email'] = $email;
                $user = $this->authModel->findByEmail($email);

                if (!$user) {
                    $data['error'] = 'No account was found with this email.';
                } elseif ($this->authModel->isResetBlocked($user['id'])) {
                    $data['error'] = 'Too many wrong PINs. Please try again in 15 minutes.';
                } elseif ($user['two_factor_enabled'] && $step == 'email') {
                    $data['step'] = 'pin';
                } elseif ($user['two_factor_enabled'] && !password_verify($_POST['pin'] ?? '', $user['two_factor_pin_hash'])) {
                    $this->authModel->addWrongPin($user['id']);
                    $data['step']  = 'pin';
                    $data['error'] = 'The security PIN is incorrect.';
                } else {
                    $_SESSION['reset_user_id'] = $user['id'];
                    $data['step'] = 'password';
                }
            }

            if ($step == 'password' && isset($_SESSION['reset_user_id'])) {
                $new = $_POST['new'] ?? '';
                if (strlen($new) < 8) {
                    $data['error'] = 'Password must be at least 8 characters.';
                } elseif ($new != ($_POST['confirm'] ?? '')) {
                    $data['error'] = 'The passwords do not match.';
                } else {
                    $this->settingsModel->updatePassword($_SESSION['reset_user_id'], $new);
                    unset($_SESSION['reset_user_id']);
                    Redirect::to('customer/login?reset=1');
                }
                $data['step'] = 'password';
            }
        }

        $this->view('customer/forgot-password', $data);
    }

    // ===================== BUDGETS =====================
    // Core dispatches /customer/loans/... to this action.
    public function loans(...$segments) {
        CustomerSession::requireCustomer();
        require_once APPROOT . '/Controllers/BudgetController.php';
        (new BudgetController())->loans(...$segments);
    }

    public function budgets() {
        $this->requireCustomer();
        $householdId = $_SESSION['household_id'];
        $userId      = (int) $_SESSION['user_id'];
        $isHead      = ($_SESSION['household_role'] == 'head');
        $error       = '';

        if ($_SERVER['REQUEST_METHOD'] == 'POST' && $isHead) {
            $error = $this->handleBudgetPost($householdId, $userId);
            if ($error == '') Redirect::to('customer/budgets');
        }

        $service = new BudgetService($this->budgetModel);
        $data = $service->pageData($userId, $householdId, $isHead, isset($_GET['suggest']), true);
        $data['flash'] = Flash::pullMessage('customer_flash');
        $data['error'] = $error;
        $this->view('customer/budgets', $data);
    }

    private function handleBudgetPost($householdId, $userId) {
        $action = $_POST['action'] ?? '';
        $month  = (int) date('m');
        $year   = (int) date('Y');

        if ($action == 'incomes') {
            foreach ($_POST['income'] ?? [] as $targetId => $amount) {
                $amt = max(0, (float) $amount);
                $this->budgetModel->saveIncome((int) $targetId, 'Primary Income', $amt, $month, $year);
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
        $this->requireCustomer();
        $householdId = $_SESSION['household_id'];
        $userId      = (int) $_SESSION['user_id'];
        $service = new DashboardService($this->budgetModel, $this->expenseModel);
        $data = $service->pageData($userId, $householdId);
        $data['flash'] = Flash::pullMessage('customer_flash');
        $this->view('customer/dashboard', $data);
    }

    public function addExpense() {
        $this->requireCustomer();
        $householdId = $_SESSION['household_id'];
        $userId      = (int) $_SESSION['user_id'];
        $service = new ExpenseService($this->expenseModel, $this->budgetModel);
        $categories  = $this->budgetModel->getCategories();
        $data        = ['error' => '', 'old' => $_POST];

        $action = $_POST['action'] ?? '';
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
                $service->recordCategoryExpense($userId, $householdId, $categoryId, $amount, $date, $description);
                Flash::set('customer_flash', 'Expense saved.', 'success');
                Redirect::to('customer/addExpense');
            }
        }

        $data += $service->pageData($userId, $householdId, $categories);
        $data['flash']         = Flash::pullMessage('customer_flash');

        $this->view('customer/addExpense', $data);
    }

    public function markAsPaid() {
        $this->requireCustomer();
        $budgetId = (int) ($_POST['budget_id'] ?? 0);
        if ($budgetId > 0) {
            $ok = $this->budgetModel->markBudgetAsPaid($budgetId, (int) $_SESSION['user_id'], $_SESSION['household_id'] ?? null);
            Flash::set('customer_flash', $ok ? 'Fixed payment recorded as an expense and marked as paid.' : 'Could not mark payment as paid.', 'success');
        }
        Redirect::to('customer/addExpense');
    }

    public function markAllAsPaid() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Redirect::to('customer/addExpense');
        }

        $this->requireCustomer();
        $count = $this->budgetModel->markAllBudgetsAsPaid((int) $_SESSION['user_id'], $_SESSION['household_id'] ?? null);
        Flash::set('customer_flash', $count > 0
            ? "All {$count} pending fixed payments have been marked as paid and recorded."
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

    public function analytics()              { $this->requireCustomer(); $this->view('customer/analytics'); }
    public function notifications() {
        $this->requireCustomer();
        $userId = (int) $_SESSION['user_id'];
        $notificationModel = $this->model('Notification');

        if (empty($_SESSION['notification_csrf_token'])) {
            $_SESSION['notification_csrf_token'] = bin2hex(random_bytes(32));
        }

        // Only the signed-in customer's personal alerts can be marked as read.
        // Admin notices are shared announcements and remain visible until expiry.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = $_POST['csrf_token'] ?? '';
            if (!is_string($token) || !hash_equals($_SESSION['notification_csrf_token'], $token)) {
                Flash::set('notification_flash', 'Invalid request. Please try again.', 'error');
            } elseif (($_POST['action'] ?? '') === 'mark_all_read') {
                $ok = $notificationModel->markAllAsRead($userId);
                Flash::set('notification_flash', $ok ? 'All personal alerts marked as read.' : 'Could not mark alerts as read.', $ok ? 'success' : 'error');
            }
            Redirect::to('customer/notifications');
        }

        $this->view('customer/notifications', [
            'notices' => $this->model('Notice')->getActiveForAudience('customer', null),
            'notifications' => $notificationModel->getForUser($userId),
            'csrfToken' => $_SESSION['notification_csrf_token'],
            'flash' => Flash::pull('notification_flash'),
            'flash_type' => Flash::pull('notification_flash_type')
        ]);
    }
    public function product()                { $this->requireCustomer(); $this->view('customer/product'); }
}
