<?php
// Daily command for Windows Task Scheduler / cron; never accepted via HTTP.
if (PHP_SAPI === 'cli' && ($argv[1] ?? '') === 'reminders:generate') {
    require_once dirname(__DIR__) . '/app/Config/config.php';
    require_once APPROOT . '/Config/Database.php';
    require_once APPROOT . '/Libraries/Controller.php';
    require_once APPROOT . '/Controllers/ReminderController.php';
    exit((new ReminderController())->generate());
}

// පද්ධතියේ Sessions ආරම්භ කිරීම
session_start();
// 1. Load the configuration file (This is where URLROOT is!)
require_once dirname(__DIR__) . '/app/Config/config.php';

// 2. Load the database configuration
require_once APPROOT . '/Config/Database.php';

// Enforce admin-triggered session revocation on the next request.
if (!empty($_SESSION['user_id'])) {
    require_once APPROOT . '/Models/Shared/SecurityAudit.php';
    try {
        $security = new SecurityAudit();
        if ($security->isRevoked()) {
            $_SESSION = [];
            session_regenerate_id(true);
            require_once APPROOT . '/Libraries/Redirect.php';
            Redirect::to('admin/login');
        }
        $security->touchSession((int)$_SESSION['user_id']);
    } catch (Throwable $e) { error_log('Session audit: '.$e->getMessage()); }
}
// 3. Load the core MVC libraries
require_once APPROOT . '/Libraries/Core.php';
require_once APPROOT . '/Libraries/Controller.php';

// 4. Initialize the Router (This starts the whole system)
$init = new Core();
?>