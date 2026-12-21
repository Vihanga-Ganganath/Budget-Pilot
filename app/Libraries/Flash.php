<?php
final class Flash {
    public static function set($key, $message, $type = null) {
        $_SESSION[$key] = $message;
        if ($type !== null) {
            $_SESSION[$key . '_type'] = $type;
        }
    }

    public static function pull($key, $default = '') {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);
        return $value;
    }

    // Customer pages display the message and consume its associated type.
    public static function pullMessage($key) {
        unset($_SESSION[$key . '_type']);
        return self::pull($key);
    }
}
