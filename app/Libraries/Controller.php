<?php
require_once APPROOT . '/Libraries/Flash.php';
require_once APPROOT . '/Libraries/CustomerSession.php';

class Controller {
    private const MODEL_FILES = [
        'AdminDashboard' => 'Admin/AdminDashboard.php',
        'AdminProductModeration' => 'Admin/AdminProductModeration.php',
        'AdminReports' => 'Admin/AdminReports.php',
        'BudgetModel' => 'Customer/BudgetModel.php',
        'CartModel' => 'Customer/CartModel.php',
        'CustomerAuth' => 'Customer/CustomerAuth.php',
        'CustomerSettings' => 'Customer/CustomerSettings.php',
        'ExpenseModel' => 'Customer/ExpenseModel.php',
        'Household' => 'Customer/Household.php',
        'IncomeModel' => 'Customer/IncomeModel.php',
        'Notice' => 'Shared/Notice.php',
        'Notification' => 'Shared/Notification.php',
        'Product' => 'Shared/Product.php',
        'RecommendationModel' => 'Shared/RecommendationModel.php',
        'SecurityAudit' => 'Shared/SecurityAudit.php',
        'SupplierPricing' => 'Supplier/SupplierPricing.php',
        'SupplierPromotions' => 'Supplier/SupplierPromotions.php',
        'SupplierVerification' => 'Supplier/SupplierVerification.php',
        'SupplierAnalytics' => 'Supplier/SupplierAnalytics.php',
        'User' => 'Shared/User.php',
    ];

    public function model($model) {
        if (!isset(self::MODEL_FILES[$model])) {
            throw new InvalidArgumentException('Unknown model.');
        }

        require_once APPROOT . '/Models/' . self::MODEL_FILES[$model];
        return new $model();
    }

    public function view($view, $data = []) {
        $path = APPROOT . '/Views/' . $view . '.php';
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $view) || !is_file($path)) {
            die("Error: The view '" . htmlspecialchars($view, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' does not exist.");
        }

        require_once $path;
    }
}
