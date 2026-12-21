<?php
final class Redirect {
    public static function to($path) {
        header('Location: ' . URLROOT . '/' . ltrim($path, '/'));
        exit;
    }
}
