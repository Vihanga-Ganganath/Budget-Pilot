<?php
// Base URL of your website
define('URLROOT', 'http://localhost/BudgetPilot');

// (Optional) App Root for easily requiring files later
define('APPROOT', dirname(dirname(__FILE__)));

define('CURRENCY_CODE', 'LKR');
define('CURRENCY_SYMBOL', 'Rs.');

function formatMoney($amount) {
    $value = (float)$amount;
    return ($value < 0 ? '-' : '') . CURRENCY_SYMBOL . ' ' . number_format(abs($value), 2);
}

// Show real database errors in API replies. Set to false before going live.
define('APP_DEBUG', true);
?>