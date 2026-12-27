<?php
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
        if (!empty($_SESSION['household_id'])) $this->budgetModel->startMonth($_SESSION['household_id']);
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

        $data = ['email' => '', 'error' => Flash::pull('login_error')];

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
    // One page: the household, or "Not assigned to a household" with Create and Join.
    public function household() {
        $this->requireCustomer();
        $userId      = (int) $_SESSION['user_id'];
        $householdId = (int) ($_SESSION['household_id'] ?? 0);
        if ($_SERVER['REQUEST_METHOD'] == 'POST') $this->changeHousehold($userId, $householdId);

        $data = ['flash' => Flash::pullMessage('customer_flash'), 'error' => Flash::pull('customer_error')];
        if (!$householdId) {
            $data['invites'] = $this->householdModel->getReceivedInvites($userId);
            $this->view('customer/household-setup', $data);
            return;
        }

        $isHead = CustomerSession::isHead();
        $this->view('customer/household', $data + [
            'is_head'   => $isHead,
            'join_code' => $isHead ? Household::formatCode($this->householdModel->getJoinCode($householdId)) : '',
            'invites'   => $isHead ? $this->householdModel->getSentInvites($householdId) : [],
            'members'   => $this->householdModel->getMembers($householdId),
            'summary'   => $this->householdModel->getSummary($householdId)
        ]);
    }

    // Every button on the Household page. The model returns '' or the error to show.
    private function changeHousehold($userId, $householdId) {
        $post   = array_filter($_POST, 'is_string');
        $action = $post['action'] ?? '';
        $id     = (int) ($post['id'] ?? 0);
        if (in_array($action, ['invite', 'cancel', 'remove'], true)) CustomerSession::requireHead('customer/household');

        $error = 'Please choose a valid action.';
        $done  = '';
        if ($action == 'create') {
            $name  = trim($post['name'] ?? '');
            $error = $name == '' || mb_strlen($name) > 100
                ? 'Enter a household name of up to 100 characters.'
                : $this->householdModel->createHousehold($userId, $name);
            $done  = 'Your household is ready.';
        } elseif ($action == 'join') {
            $error = $this->householdModel->acceptInvite($id, $userId, $post['code'] ?? '');
            $done  = 'You have joined the household.';
        } elseif ($action == 'invite') {
            $error = $this->householdModel->sendInvite($householdId, $userId, $post['email'] ?? '');
            $done  = 'Request sent. They will find the household code in their notifications.';
        } elseif ($action == 'cancel') {
            $error = $this->householdModel->cancelInvite($id, $householdId);
            $done  = 'Request cancelled.';
        } elseif ($action == 'remove') {
            $error = $this->householdModel->removeMember($id, $householdId);
            $done  = 'Member removed. Their past records were kept.';
        }

        if ($error) Flash::set('customer_error', $error);
        else Flash::set('customer_flash', $done, 'success');
        Redirect::to('customer/household');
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
    public function budgets() {
        $this->requireCustomer();
        require_once APPROOT . '/Controllers/BudgetController.php';
        return (new BudgetController())->index();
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

    // Add Expense page: add, edit (?edit=5) and delete an expense.
    public function addExpense() {
        $householdId = $this->requireHousehold();
        $userId      = (int) $_SESSION['user_id'];
        $service     = new ExpenseService($this->expenseModel, $this->budgetModel);
        // Loans are paid with "Paid it", so the loan balance goes down too.
        $categories  = array_filter($this->budgetModel->getCategories(), fn($c) => $c['name'] !== 'Loan');
        $data        = ['error' => '', 'old' => []];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $old         = array_filter($_POST, 'is_string');
            $id          = (int) ($old['id'] ?? 0);
            $amount      = round((float) ($old['amount'] ?? 0), 2);
            $categoryId  = (int) ($old['category'] ?? 0);
            $date        = $old['expense_date'] ?? '';
            $description = trim($old['description'] ?? '');

            $expense = $id ? $service->findEditable($id, $householdId, $userId, CustomerSession::isHead()) : null;
            if ($id && !$expense) CustomerSession::deny('You cannot change this expense.', 'customer/addExpense');

            if ($expense && ($old['action'] ?? '') == 'delete') {
                $service->deleteExpense($expense, $householdId);
                Flash::set('customer_flash', 'Expense deleted.', 'success');
                Redirect::to('customer/addExpense');
            }

            if ($amount <= 0 || $amount > 99999999)              $data['error'] = 'Please enter an amount between 0.01 and 99,999,999.';
            elseif (!in_array($categoryId, array_column($categories, 'id'))) $data['error'] = 'Please choose a category.';
            elseif (!DateTime::createFromFormat('Y-m-d', $date)) $data['error'] = 'Please choose a date.';
            elseif ($date > BudgetModel::today())                $data['error'] = 'The date cannot be in the future.';
            else {
                if ($expense) $service->updateExpense($expense, $householdId, $categoryId, $amount, $date, $description);
                else $service->recordCategoryExpense($userId, $householdId, $categoryId, $amount, $date, $description);
                Flash::set('customer_flash', $expense ? 'Expense updated.' : 'Expense saved.', 'success');
                Redirect::to('customer/addExpense');
            }
            $data['old'] = $old;
        } elseif (isset($_GET['edit'])) {
            $data['old'] = $service->findEditable((int) $_GET['edit'], $householdId, $userId, CustomerSession::isHead());
            if (!$data['old']) CustomerSession::deny('You cannot change this expense.', 'customer/addExpense');
        }

        $data += $service->pageData($userId, $householdId, $categories);
        $data['flash']         = Flash::pullMessage('customer_flash');
        $data['notice_error']  = Flash::pull('customer_error');

        $this->view('customer/addExpense', $data);
    }

    public function markAsPaid() {
        $this->requireHousehold();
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

        $this->requireHousehold();
        $count = $this->budgetModel->markAllBudgetsAsPaid((int) $_SESSION['user_id'], $_SESSION['household_id'], CustomerSession::isHead());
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
            require_once APPROOT . '/Models/Customer/PaymentReminder.php';
            try { (new PaymentReminder())->generate($userId); }
            catch (Throwable $e) { error_log('Payment reminders: '.$e->getMessage()); }
        }
        require_once APPROOT . '/Libraries/NotificationCenter.php';
        NotificationCenter::render($this,'customer',$userId);
    }
    public function product()                { $this->requireCustomer(); $this->view('customer/product'); }
}
