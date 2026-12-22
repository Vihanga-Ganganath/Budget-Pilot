<?php
require_once APPROOT . '/Models/Customer/PaymentReminder.php';

/** Scheduled entry point, accessible only through the PHP CLI. */
final class ReminderController extends Controller {
    public function index() {
        http_response_code(404);
    }

    public function generate() {
        if (PHP_SAPI !== 'cli') {
            http_response_code(404);
            return;
        }
        try {
            $created = (new PaymentReminder())->generate();
            fwrite(STDOUT, 'Payment reminders created: '.count($created).PHP_EOL);
            return 0;
        } catch (Throwable $e) {
            fwrite(STDERR, 'Payment reminders failed: '.$e->getMessage().PHP_EOL);
            return 1;
        }
    }
}
