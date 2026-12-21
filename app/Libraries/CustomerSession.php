<?php
require_once APPROOT . '/Libraries/Redirect.php';

final class CustomerSession {
    public static function requireCustomer() {
        if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'customer') {
            Redirect::to('customer/login');
        }
        return (int) $_SESSION['user_id'];
    }

    public static function signIn(array $user, CustomerSettings $settings) {
        session_regenerate_id(true);
        $_SESSION['user_id']        = $user['id'];
        $_SESSION['user_role']      = 'customer';
        $_SESSION['user_name']      = $user['name'];
        $_SESSION['household_id']   = $user['household_id'];
        $_SESSION['household_role'] = $user['household_role'];
        $_SESSION['user_photo']     = self::photoUrl($settings->getProfile($user['id'])['profile_picture_url']);
    }

    public static function hydrate(Household $household, CustomerSettings $settings) {
        $userId = self::requireCustomer();
        if (empty($_SESSION['household_id'])) {
            try {
                $membership = $household->ensureMembership($userId);
                if ($membership) {
                    $_SESSION['household_id'] = (int) $membership['household_id'];
                    $_SESSION['household_role'] = $membership['household_role'] ?? 'head';
                }
            } catch (Throwable $e) {
                error_log('Household resolution error: ' . $e->getMessage());
            }
        }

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
