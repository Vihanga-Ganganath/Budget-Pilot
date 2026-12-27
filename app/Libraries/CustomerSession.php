<?php
require_once APPROOT . '/Libraries/Redirect.php';

final class CustomerSession {
    private static $membershipChecked = false;

    // Login check. Also reloads the account status, household and role, so a suspension or a
    // change made by the head applies on the next click instead of the next login.
    public static function requireCustomer() {
        if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'customer') {
            Redirect::to('customer/login');
        }
        $userId = (int) $_SESSION['user_id'];
        if (!self::$membershipChecked) {
            require_once APPROOT . '/Models/Customer/Household.php';
            $membership = (new Household())->getMembership($userId);
            if (!$membership) self::endSession();
            $_SESSION['household_id']   = ((int) $membership['household_id']) ?: null;
            $_SESSION['household_role'] = $membership['household_role'];
            self::$membershipChecked = true;
        }
        return $userId;
    }

    // The account was suspended, locked or deleted while the person was logged in.
    private static function endSession() {
        $_SESSION = [];
        session_regenerate_id(true);
        Flash::set('login_error', 'Your account is not active. Please contact support.');
        Redirect::to('customer/login');
    }

    // Pages with household money. Users without a household are asked to create or join one.
    public static function requireHousehold() {
        self::requireCustomer();
        if (empty($_SESSION['household_id'])) {
            Redirect::to('customer/household');
        }
        return (int) $_SESSION['household_id'];
    }

    // ===================== ROLES =====================
    // head   - manages budgets, incomes, loans and people
    // member - adds expenses, pays rent and tuition, uses the cart and shared lists

    public static function isHead() {
        return ($_SESSION['household_role'] ?? null) === 'head';
    }

    public static function requireHead($backTo) {
        $householdId = self::requireHousehold();
        if (!self::isHead()) self::deny('Only the account holder can do this.', $backTo);
        return $householdId;
    }

    public static function deny($message, $backTo) {
        Flash::set('customer_error', $message);
        Redirect::to($backTo);
    }

    public static function signIn(array $user, CustomerSettings $settings) {
        session_regenerate_id(true);
        $_SESSION['user_id']        = $user['id'];
        $_SESSION['user_role']      = $user['role'];
        $_SESSION['user_name']      = $user['name'];
        $_SESSION['user_photo']     = self::photoUrl($settings->getProfile($user['id'])['profile_picture_url']);
        self::$membershipChecked = false;
        self::requireCustomer();
    }

    public static function hydrate(CustomerSettings $settings) {
        $userId = self::requireCustomer();
        if (!isset($_SESSION['user_photo'])) {
            $photo = $settings->getProfile($userId)['profile_picture_url'] ?? '';
            $_SESSION['user_photo'] = self::photoUrl($photo);
        }
    }

    public static function photoUrl($file) {
        if (empty($file)) return '';
        if (strpos($file, '/') !== false) return URLROOT . '/public/' . $file;
        return URLROOT . '/public/assets/img/avatars/' . $file;
    }
}
