<?php
require_once '../app/Models/User.php';
require_once '../app/Models/SecurityAudit.php';
require_once '../app/Models/Notice.php';
require_once '../app/Models/Product.php';

class SupplierController extends Controller {

    private $userModel;
    private $productModel;

    public function __construct() {
        $this->userModel = new User();
        $this->productModel = new Product();
    }

    // Default — redirect appropriately
    public function index() {
        if (isset($_SESSION['user_id']) && $_SESSION['user_role'] == 'supplier') {
            header('Location: ' . URLROOT . '/supplier/overview');
        } else {
            header('Location: ' . URLROOT . '/supplier/login');
        }
        exit();
    }

    // ─── Login / Logout ───────────────────────────────────────────────────────

    public function login() {
        $data = [
            'error'      => '',
            'success'    => '',
            'registered' => isset($_GET['registered']) && $_GET['registered'] == '1'
        ];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $email    = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            $result = $this->userModel->login($email, $password, 'supplier');
            (new SecurityAudit())->record($email, 'supplier', (bool)($result && !isset($result['error'])), $result['id'] ?? null);

            if (is_array($result) && isset($result['error'])) {
                // Specific account-status error from model
                if ($result['error'] === 'pending') {
                    $data['error'] = 'Your account is awaiting admin approval. You will be able to log in once approved.';
                } elseif ($result['error'] === 'suspended') {
                    $data['error'] = 'Your account has been suspended. Please contact support.';
                }
            } elseif ($result) {
                // Successful login — set session
                $_SESSION['user_id']    = $result['id'];
                $_SESSION['user_email'] = $result['email'];
                $_SESSION['user_name']  = $result['name'];
                $_SESSION['user_role']  = $result['role'];

                header('Location: ' . URLROOT . '/supplier/overview');
                exit();
            } else {
                $data['error'] = 'Invalid email or password. Please try again.';
            }
        }

        $this->view('supplier/login', $data);
    }

    public function logout() {
        unset($_SESSION['user_id'], $_SESSION['user_email'],
              $_SESSION['user_name'], $_SESSION['user_role']);
        session_destroy();
        header('Location: ' . URLROOT . '/supplier/login');
        exit();
    }

    // ─── Registration ─────────────────────────────────────────────────────────

    public function register() {
        $data = [
            'errors'  => [],
            'success' => '',
            // Keep field values on validation failure
            'name'         => '',
            'email'        => '',
            'phone'        => '',
            'company_name' => '',
            'description'  => '',
            'category'     => '',
        ];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            // Sanitise inputs
            $data['name']         = trim($_POST['name']         ?? '');
            $data['email']        = trim($_POST['email']        ?? '');
            $data['phone']        = trim($_POST['phone']        ?? '');
            $data['company_name'] = trim($_POST['company_name'] ?? '');
            $data['description']  = trim($_POST['description']  ?? '');
            $data['category']     = trim($_POST['category']     ?? '');
            $password             = $_POST['password']          ?? '';
            $password_confirm     = $_POST['password_confirm']  ?? '';
            $terms                = isset($_POST['terms']);

            // ── Validation ────────────────────────────────────────────────────
            if (empty($data['name'])) {
                $data['errors']['name'] = 'Full name is required.';
            }

            if (empty($data['email'])) {
                $data['errors']['email'] = 'Email address is required.';
            } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $data['errors']['email'] = 'Please enter a valid email address.';
            } elseif ($this->userModel->emailExistsForRole($data['email'], 'supplier')) {
                $data['errors']['email'] = 'This email is already registered as a supplier.';
            }

            if (empty($password)) {
                $data['errors']['password'] = 'Password is required.';
            } elseif (strlen($password) < 8) {
                $data['errors']['password'] = 'Password must be at least 8 characters.';
            } elseif ($password !== $password_confirm) {
                $data['errors']['password'] = 'Passwords do not match.';
            }

            if (empty($data['company_name'])) {
                $data['errors']['company_name'] = 'Company / brand name is required.';
            }

            if (empty($data['category'])) {
                $data['errors']['category'] = 'Please select a business category.';
            }

            if (!$terms) {
                $data['errors']['terms'] = 'You must agree to the Terms of Service.';
            }

            // ── Save if valid ─────────────────────────────────────────────────
            if (empty($data['errors'])) {
                $registerData = [
                    'name'          => $data['name'],
                    'email'         => $data['email'],
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'phone'         => $data['phone'],
                    'company_name'  => $data['company_name'],
                    'description'   => $data['description'],
                ];

                $result = $this->userModel->registerSupplier($registerData);

                if ($result === true) {
                    // Redirect to login with success notice
                    header('Location: ' . URLROOT . '/supplier/login?registered=1');
                    exit();
                } elseif ($result === 'duplicate') {
                    $data['errors']['email'] = 'This email is already registered as a supplier.';
                } else {
                    $data['errors']['general'] = 'Something went wrong. Please try again later.';
                }
            }
        }

        $this->view('supplier/register', $data);
    }

    // ─── Dashboard Pages (session-guarded) ───────────────────────────────────

    public function overview() {
        if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'supplier') {
            header('Location: ' . URLROOT . '/supplier/login');
            exit();
        }
        $noticeModel = new Notice();
        $data = [
            'notices'  => $noticeModel->getActiveForAudience('supplier'),
            // Products of the logged-in supplier (for the live stat cards)
            'products' => $this->productModel->getProductsBySupplier($_SESSION['user_id'])
        ];
        $this->view('supplier/overview', $data);
    }

    
public function catalog() {

    $supplierId = $this->requireSupplierSession();

    $data = [
        'products' => $this->productModel->getProductsBySupplier($supplierId),
        'csrfToken' => $this->supplierCsrfToken()
    ];

    $this->view('supplier/catalog', $data);
}


    
    public function editProduct($id = null) {
        $supplierId = $this->requireSupplierSession();
        $productId = filter_var($id, FILTER_VALIDATE_INT);
        if (!$productId || $productId < 1) {
            $this->supplierRedirect('catalog?status=invalid');
        }

        $product = $this->productModel->getProductById($productId, $supplierId);
        if (!$product) {
            $this->supplierRedirect('catalog?status=not_found');
        }

        $categories = $this->productModel->getProductCategories();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->verifySupplierCsrfToken()) {
                $this->supplierRedirect('editProduct/' . $productId . '?status=csrf_error');
            }

            $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            $priceRaw = $_POST['price'] ?? '';
            $stockRaw = $_POST['stock_quantity'] ?? '';
            $stock = filter_var($stockRaw, FILTER_VALIDATE_INT);
            $validCategoryIds = array_map('intval', array_column($categories, 'id'));
            $status = $_POST['status'] ?? 'Active';

            if (
                empty(trim($_POST['name'] ?? '')) ||
                !$categoryId || !in_array((int)$categoryId, $validCategoryIds, true) ||
                !is_numeric($priceRaw) || (float)$priceRaw < 0 ||
                $stock === false || $stock < 0 ||
                !in_array($status, ['Active', 'Inactive', 'Discontinued', 'Coming Soon'], true)
            ) {
                $this->supplierRedirect('editProduct/' . $productId . '?status=invalid');
            }

            $updateData = [
                'id' => $productId,
                'supplier_id' => $supplierId,
                'variant_id' => (int)($product['variant_id'] ?? 0),
                'category_id' => (int)$categoryId,
                'name' => trim($_POST['name']),
                'description' => trim($_POST['description'] ?? ''),
                'ingredients' => trim($_POST['ingredients'] ?? ''),
                'nutritional_value' => trim($_POST['nutritional_value'] ?? ''),
                'document_url' => trim($_POST['document_url'] ?? ''),
                'variant_name' => trim($_POST['variant_name'] ?? 'Default'),
                'price' => round((float)$priceRaw, 2),
                'stock_quantity' => (int)$stock,
                'status' => $status
            ];

            if ($updateData['variant_id'] < 1) {
                $this->supplierRedirect('editProduct/' . $productId . '?status=variant_missing');
            }

            if ($this->productModel->updateProduct($updateData)) {
                // Product image is optional when editing. Keep the current image if no new file is selected.
                if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['product_image'];
                    if ($file['size'] <= 5 * 1024 * 1024) {
                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $mimeType = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
                        if ($finfo) finfo_close($finfo);
                        $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

                        if ($mimeType && isset($allowedTypes[$mimeType])) {
                            $uploadDirectory = dirname(__DIR__, 2) . '/public/uploads/products/';
                            if (!is_dir($uploadDirectory)) {
                                mkdir($uploadDirectory, 0755, true);
                            }
                            $fileName = 'product_' . $updateData['variant_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
                            $destination = $uploadDirectory . $fileName;
                            if (move_uploaded_file($file['tmp_name'], $destination)) {
                                $this->productModel->updateProductImage($updateData['variant_id'], 'uploads/products/' . $fileName);
                            }
                        }
                    }
                }
                $this->supplierRedirect('catalog?updated=1');
            }

            $this->supplierRedirect('editProduct/' . $productId . '?status=update_failed');
        }

        $data = [
            'product' => $product,
            'categories' => $categories,
            'csrfToken' => $this->supplierCsrfToken(),
            'status' => $_GET['status'] ?? ''
        ];
        $this->view('supplier/edit-product', $data);
    }

public function deleteProduct($id = null) {

    $supplierId = $this->requireSupplierSession();

    // Only POST requests are allowed
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Method Not Allowed');
    }

    // Verify CSRF token
    if (!$this->verifySupplierCsrfToken()) {
        $this->supplierRedirect('catalog?status=csrf_error');
    }

    $productId = filter_var($id, FILTER_VALIDATE_INT);

    if (!$productId || $productId < 1) {
        $this->supplierRedirect('catalog?status=invalid');
    }

    // Delete only if the product belongs to this supplier
    $deleted = $this->productModel->deleteProduct(
        $productId,
        $supplierId
    );

    if ($deleted) {
        $this->supplierRedirect('catalog?deleted=1');
    }

    $this->supplierRedirect('catalog?error=delete');
}


    
    public function saveProduct() {
        $supplierId = $this->requireSupplierSession();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }
        if (!$this->verifySupplierCsrfToken()) {
            $this->supplierRedirect('addProduct?status=csrf_error');
        }

        $categories = $this->productModel->getProductCategories();
        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
        $validCategoryIds = array_map('intval', array_column($categories, 'id'));
        $priceRaw = $_POST['price'] ?? '';
        $stockRaw = $_POST['stock_quantity'] ?? '0';
        $stock = filter_var($stockRaw, FILTER_VALIDATE_INT);

        if (
            empty(trim($_POST['name'] ?? '')) ||
            !$categoryId || !in_array((int)$categoryId, $validCategoryIds, true) ||
            empty(trim($_POST['variant_name'] ?? '')) ||
            !is_numeric($priceRaw) || (float)$priceRaw < 0 ||
            $stock === false || $stock < 0
        ) {
            $this->supplierRedirect('addProduct?status=invalid');
        }

        $data = [
            'supplier_id' => $supplierId,
            'category_id' => (int)$categoryId,
            'name' => trim($_POST['name']),
            'description' => trim($_POST['description'] ?? ''),
            'ingredients' => trim($_POST['ingredients'] ?? ''),
            'nutritional_value' => trim($_POST['nutritional_value'] ?? ''),
            'document_url' => trim($_POST['document_url'] ?? ''),
            'variant_name' => trim($_POST['variant_name']),
            'price' => round((float)$priceRaw, 2),
            'stock_quantity' => (int)$stock,
            'status' => $_POST['status'] ?? 'Active'
        ];

        $variantId = $this->productModel->createProduct($data);
        if (!$variantId) {
            $this->supplierRedirect('catalog?error=create');
        }

        // The image is optional at the controller level. If uploaded, verify the real MIME type.
        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['product_image'];
            if ($file['size'] <= 5 * 1024 * 1024) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
                if ($finfo) finfo_close($finfo);
                $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

                if ($mimeType && isset($allowedTypes[$mimeType])) {
                    $uploadDirectory = dirname(__DIR__, 2) . '/public/uploads/products/';
                    if (!is_dir($uploadDirectory)) {
                        mkdir($uploadDirectory, 0755, true);
                    }
                    $fileName = 'product_' . (int)$variantId . '_' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
                    $destination = $uploadDirectory . $fileName;
                    if (move_uploaded_file($file['tmp_name'], $destination)) {
                        $this->productModel->saveProductImage((int)$variantId, 'uploads/products/' . $fileName, 'Front');
                    }
                }
            }
        }

        $this->supplierRedirect('catalog?added=1');
    }

    private function requireSupplierSession() {
        if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'supplier') {
            header('Location: ' . URLROOT . '/supplier/login');
            exit();
        }
        return (int)$_SESSION['user_id'];
    }

    private function supplierCsrfToken() {
        if (empty($_SESSION['supplier_csrf_token'])) {
            $_SESSION['supplier_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['supplier_csrf_token'];
    }

    private function verifySupplierCsrfToken() {
        $submitted = $_POST['csrf_token'] ?? '';
        return isset($_SESSION['supplier_csrf_token'])
            && is_string($submitted)
            && hash_equals($_SESSION['supplier_csrf_token'], $submitted);
    }

    private function supplierRedirect($path) {
        header('Location: ' . URLROOT . '/supplier/' . ltrim($path, '/'));
        exit();
    }

    public function analytics() {
        $supplierId = $this->requireSupplierSession();
        $data = [
            'summary' => $this->productModel->getSupplierAnalyticsSummary($supplierId),
            'monthly' => $this->productModel->getSupplierMonthlyAnalytics($supplierId),
            'topProducts' => $this->productModel->getSupplierTopProducts($supplierId),
            'categories' => $this->productModel->getSupplierCategoryAnalytics($supplierId)
        ];
        $this->view('supplier/analytics', $data);
    }

    public function exportAnalytics() {
        $supplierId = $this->requireSupplierSession();
        $summary = $this->productModel->getSupplierAnalyticsSummary($supplierId);
        $monthly = $this->productModel->getSupplierMonthlyAnalytics($supplierId);
        $topProducts = $this->productModel->getSupplierTopProducts($supplierId);
        $categories = $this->productModel->getSupplierCategoryAnalytics($supplierId);

        $filename = 'budget-pilot-supplier-analytics-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Budget Pilot Supplier Analytics']);
        fputcsv($out, ['Generated at', date('Y-m-d H:i:s')]);
        fputcsv($out, []);
        fputcsv($out, ['Summary metric', 'Value']);
        fputcsv($out, ['Total products', (int)($summary['total_products'] ?? 0)]);
        fputcsv($out, ['Product views (last 30 days)', (int)($summary['total_views'] ?? 0)]);
        fputcsv($out, ['Added to cart (last 30 days)', (int)($summary['add_to_cart'] ?? 0)]);
        fputcsv($out, ['Removed from cart (last 30 days)', (int)($summary['remove_from_cart'] ?? 0)]);
        fputcsv($out, ['Review count', (int)($summary['review_count'] ?? 0)]);
        fputcsv($out, ['Average rating', (float)($summary['average_rating'] ?? 0)]);
        fputcsv($out, []);
        fputcsv($out, ['Monthly engagement', 'Views', 'Cart additions', 'Cart removals']);
        foreach ($monthly as $row) {
            fputcsv($out, [$row['month'], $row['views'], $row['cart_additions'], $row['cart_removals']]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Top products (last 30 days)', 'Views', 'Cart additions']);
        foreach ($topProducts as $row) {
            fputcsv($out, [$row['name'], $row['views'], $row['cart_additions']]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Product categories', 'Product count']);
        foreach ($categories as $row) {
            fputcsv($out, [$row['category'] ?: 'Uncategorized', $row['product_count']]);
        }
        fclose($out);
        exit();
    }

    public function manage_pricing() {
        $supplierId = $this->requireSupplierSession();
        $flash = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->verifySupplierCsrfToken()) {
                $this->supplierRedirect('manage_pricing?status=csrf_error');
            }
            $variantId = (int)($_POST['variant_id'] ?? 0);
            $price = $_POST['price'] ?? '';
            $stock = $_POST['stock_quantity'] ?? '';
            $reason = trim($_POST['reason'] ?? 'Supplier price/stock update');

            if ($variantId < 1 || !is_numeric($price) || (float)$price < 0 ||
                filter_var($stock, FILTER_VALIDATE_INT) === false || (int)$stock < 0) {
                $this->supplierRedirect('manage_pricing?status=invalid');
            }

            $ok = $this->productModel->updateSupplierVariant(
                $supplierId, $variantId, (float)$price, (int)$stock, $reason
            );
            $this->supplierRedirect($ok ? 'manage_pricing?status=updated' : 'manage_pricing?status=failed');
        }

        $messages = [
            'updated' => 'Price and inventory were updated successfully.',
            'failed' => 'The update could not be completed. Check that the variant belongs to your account.',
            'invalid' => 'Enter a valid non-negative price and stock quantity.',
            'csrf_error' => 'Your form session expired. Please try again.'
        ];
        $status = $_GET['status'] ?? '';
        $data = [
            'variants' => $this->productModel->getSupplierVariants($supplierId),
            'priceHistory' => $this->productModel->getSupplierPriceHistory($supplierId),
            'csrfToken' => $this->supplierCsrfToken(),
            'flash' => $messages[$status] ?? '',
            'flashType' => $status === 'updated' ? 'success' : ($status ? 'error' : '')
        ];
        $this->view('supplier/manage_pricing', $data);
    }

    public function promotions() {
        $supplierId = $this->requireSupplierSession();
        $formErrors = [];
        $formValues = [];
        $postedProductIds = [];
        $flash = '';
        $flashType = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->verifySupplierCsrfToken()) {
                $this->supplierRedirect('promotions?status=csrf_error');
            }
            $action = $_POST['action'] ?? '';
            $promotionId = (int)($_POST['promotion_id'] ?? 0);

            if ($action === 'toggle') {
                $active = (int)($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
                $ok = $this->productModel->setSupplierPromotionActive($promotionId, $supplierId, $active);
                $this->supplierRedirect($ok ? 'promotions?status=toggled' : 'promotions?status=failed');
            }
            if ($action === 'delete') {
                $ok = $this->productModel->deleteSupplierPromotion($promotionId, $supplierId);
                $this->supplierRedirect($ok ? 'promotions?status=deleted' : 'promotions?status=failed');
            }

            if ($action === 'create' || $action === 'update') {
                $formValues = [
                    'title' => trim($_POST['title'] ?? ''),
                    'description' => trim($_POST['description'] ?? ''),
                    'promo_code' => strtoupper(trim($_POST['promo_code'] ?? '')),
                    'discount_type' => $_POST['discount_type'] ?? 'percentage',
                    'discount_value' => $_POST['discount_value'] ?? '',
                    'buy_quantity' => (int)($_POST['buy_quantity'] ?? 0),
                    'get_quantity' => (int)($_POST['get_quantity'] ?? 0),
                    'start_date' => $_POST['start_date'] ?? '',
                    'end_date' => $_POST['end_date'] ?? '',
                    'is_active' => isset($_POST['is_active']) ? 1 : 0
                ];
                $productIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['product_ids'] ?? [])), function($id) { return $id > 0; })));
                $postedProductIds = $productIds;
                $allowedTypes = ['percentage', 'fixed_amount', 'buy_x_get_y'];

                if ($formValues['title'] === '' || mb_strlen($formValues['title']) > 150) {
                    $formErrors[] = 'Enter a campaign title (maximum 150 characters).';
                }
                if (!in_array($formValues['discount_type'], $allowedTypes, true)) {
                    $formErrors[] = 'Choose a valid discount type.';
                }
                if ($formValues['discount_type'] === 'buy_x_get_y') {
                    if ($formValues['buy_quantity'] < 1 || $formValues['get_quantity'] < 1) {
                        $formErrors[] = 'Buy X Get Y promotions require both quantities to be at least 1.';
                    }
                    $formValues['discount_value'] = null;
                } else {
                    if (!is_numeric($formValues['discount_value']) || (float)$formValues['discount_value'] <= 0) {
                        $formErrors[] = 'Enter a discount value greater than zero.';
                    } elseif ($formValues['discount_type'] === 'percentage' && (float)$formValues['discount_value'] > 100) {
                        $formErrors[] = 'Percentage discounts cannot exceed 100%.';
                    } else {
                        $formValues['discount_value'] = (float)$formValues['discount_value'];
                    }
                }
                $start = DateTime::createFromFormat('Y-m-d\\TH:i', $formValues['start_date']);
                $end = DateTime::createFromFormat('Y-m-d\\TH:i', $formValues['end_date']);
                if (!$start || !$end || $end <= $start) {
                    $formErrors[] = 'Choose a valid start and end date; the end must be later than the start.';
                }
                if (!$productIds) $formErrors[] = 'Select at least one product for this promotion.';

                if (!$formErrors) {
                    $payload = $formValues;
                    $payload['start_date'] = $start->format('Y-m-d H:i:s');
                    $payload['end_date'] = $end->format('Y-m-d H:i:s');
                    if ($action === 'create') {
                        $result = $this->productModel->createSupplierPromotion($supplierId, $payload, $productIds);
                        if ($result) $this->supplierRedirect('promotions?status=created');
                    } else {
                        $result = $this->productModel->updateSupplierPromotion($promotionId, $supplierId, $payload, $productIds);
                        if ($result) $this->supplierRedirect('promotions?status=updated');
                    }
                    $formErrors[] = 'The promotion could not be saved. Check that the code is unique and the selected products belong to your account.';
                }
            }
        }

        $statusMessages = [
            'created' => 'Promotion created successfully.',
            'updated' => 'Promotion updated successfully.',
            'toggled' => 'Promotion status changed.',
            'deleted' => 'Promotion deleted.',
            'failed' => 'The requested promotion action could not be completed.',
            'csrf_error' => 'Your form session expired. Please try again.'
        ];
        $status = $_GET['status'] ?? '';
        $editingPromotion = null;
        $selectedProductIds = [];
        $editId = 0;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
            $editId = (int)$_GET['edit'];
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action ?? '') === 'update' && $formErrors) {
            $editId = (int)($_POST['promotion_id'] ?? 0);
        }
        if ($editId > 0) {
            $editingPromotion = $this->productModel->getSupplierPromotion($editId, $supplierId);
            if ($editingPromotion) {
                $selectedProductIds = ($_SERVER['REQUEST_METHOD'] === 'POST' && $formErrors)
                    ? $postedProductIds
                    : $this->productModel->getSupplierPromotionProductIds($editId, $supplierId);
            }
        }
        $data = [
            'promotions' => $this->productModel->getSupplierPromotions($supplierId),
            'products' => $this->productModel->getSupplierProductsForPromotion($supplierId),
            'editingPromotion' => $editingPromotion,
            'selectedProductIds' => $selectedProductIds,
            'csrfToken' => $this->supplierCsrfToken(),
            'flash' => $statusMessages[$status] ?? $flash,
            'flashType' => $status ? (in_array($status, ['created','updated','toggled','deleted'], true) ? 'success' : 'error') : $flashType,
            'formErrors' => $formErrors,
            'formValues' => $formValues
        ];
        $this->view('supplier/promotions', $data);
    }

    public function verification() {
        $supplierId = $this->requireSupplierSession();
        $formErrors = [];
        $flash = '';
        $flashType = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->verifySupplierCsrfToken()) {
                $this->supplierRedirect('verification?status=csrf_error');
            }
            $action = $_POST['action'] ?? '';
            if ($action === 'update_business') {
                $companyName = trim($_POST['company_name'] ?? '');
                $businessInfo = trim($_POST['business_information'] ?? '');
                if ($companyName === '' || mb_strlen($companyName) > 150) {
                    $formErrors[] = 'Company name is required and must be 150 characters or fewer.';
                } elseif ($this->productModel->updateSupplierBusinessInfo($supplierId, $companyName, $businessInfo)) {
                    $this->supplierRedirect('verification?status=business_updated');
                } else {
                    $formErrors[] = 'Business information could not be saved.';
                }
            } elseif ($action === 'upload_document') {
                $docType = trim($_POST['document_type'] ?? '');
                $allowedDocTypes = ['Business Registration', 'Tax Certificate', 'Brand Authorization', 'Other'];
                if (!in_array($docType, $allowedDocTypes, true)) $formErrors[] = 'Choose a valid document type.';

                if (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
                    $formErrors[] = 'Choose a document to upload.';
                } else {
                    $file = $_FILES['document_file'];
                    if ($file['size'] > 5 * 1024 * 1024) $formErrors[] = 'The maximum document size is 5 MB.';
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
                    if ($finfo) finfo_close($finfo);
                    $allowedMimes = [
                        'application/pdf' => 'pdf',
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];
                    if (!$mime || !isset($allowedMimes[$mime])) $formErrors[] = 'Only PDF, JPG, PNG and WEBP files are accepted.';

                    if (!$formErrors) {
                        $extension = $allowedMimes[$mime];
                        $storageDirectory = dirname(__DIR__, 2) . '/storage/supplier_documents/';
                        if (!is_dir($storageDirectory) && !mkdir($storageDirectory, 0750, true) && !is_dir($storageDirectory)) {
                            $formErrors[] = 'The secure document storage folder could not be created.';
                        } else {
                            $storedName = 'supplier_' . $supplierId . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
                            $destination = $storageDirectory . $storedName;
                            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                                $formErrors[] = 'The document could not be saved. Check folder permissions.';
                            } else {
                                $saved = $this->productModel->saveSupplierDocument($supplierId, [
                                    'document_type' => $docType,
                                    'original_filename' => basename($file['name']),
                                    'stored_filename' => $storedName,
                                    'mime_type' => $mime,
                                    'file_size' => $file['size']
                                ]);
                                if ($saved) $this->supplierRedirect('verification?status=document_uploaded');
                                @unlink($destination);
                                $formErrors[] = 'The document metadata could not be saved.';
                            }
                        }
                    }
                }
            } elseif ($action === 'delete_document') {
                $documentId = (int)($_POST['document_id'] ?? 0);
                $deleted = $this->productModel->deletePendingSupplierDocument($documentId, $supplierId);
                if ($deleted) {
                    $filePath = dirname(__DIR__, 2) . '/storage/supplier_documents/' . basename($deleted['stored_filename']);
                    if (is_file($filePath)) @unlink($filePath);
                    $this->supplierRedirect('verification?status=document_deleted');
                }
                $this->supplierRedirect('verification?status=document_delete_failed');
            }
        }

        $messages = [
            'business_updated' => 'Business information updated. Its verification status has been returned to pending review.',
            'document_uploaded' => 'Document uploaded successfully and sent for review.',
            'document_deleted' => 'Pending document deleted.',
            'document_delete_failed' => 'Only your own pending documents can be deleted.',
            'csrf_error' => 'Your form session expired. Please try again.'
        ];
        $status = $_GET['status'] ?? '';
        $data = [
            'verification' => $this->productModel->getSupplierVerificationInfo($supplierId),
            'documents' => $this->productModel->getSupplierDocuments($supplierId),
            'csrfToken' => $this->supplierCsrfToken(),
            'flash' => $messages[$status] ?? '',
            'flashType' => $status && isset($messages[$status]) && !in_array($status, ['csrf_error','document_delete_failed'], true) ? 'success' : ($status ? 'error' : ''),
            'formErrors' => $formErrors
        ];
        $this->view('supplier/verification', $data);
    }

    public function downloadDocument($id = null) {
        $supplierId = $this->requireSupplierSession();
        $document = $this->productModel->getSupplierDocument((int)$id, $supplierId);
        if (!$document) {
            http_response_code(404);
            exit('Document not found.');
        }
        $path = dirname(__DIR__, 2) . '/storage/supplier_documents/' . basename($document['stored_filename']);
        if (!is_file($path)) {
            http_response_code(404);
            exit('Stored document is missing.');
        }
        $downloadName = str_replace(["\r", "\n", '"'], '', basename($document['original_filename']));
        header('Content-Type: ' . $document['mime_type']);
        header('Content-Length: ' . filesize($path));
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($downloadName));
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit();
    }

    public function addProduct() {
        $this->requireSupplierSession();
        $data = [
            'categories' => $this->productModel->getProductCategories(),
            'csrfToken' => $this->supplierCsrfToken(),
            'status' => $_GET['status'] ?? ''
        ];
        $this->view('supplier/addProduct', $data);
    }

}

?>
