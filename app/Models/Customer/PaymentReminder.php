<?php
require_once APPROOT . '/Models/Shared/Notification.php';

/** Same rolling window for customer visits and the daily CLI command. */
final class PaymentReminder {
    private PDO $db;
    public function __construct(?PDO $db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    // The person who made the budget. If nobody did, or they have left: active household members.
    // No default-household assignment or cross-household recipient fallback.
    public function generate(?int $customerId = null): array {
        $sql = "
            SELECT b.id, b.custom_name, b.category_name, b.due_date, b.penalty_rate,
                   u.id AS recipient_id
            FROM view_budget_category_details b
            JOIN users u ON u.household_id = b.household_id AND u.household_role IS NOT NULL
                AND (b.user_id = u.id OR NOT EXISTS (
                    SELECT 1 FROM users o WHERE o.id = b.user_id AND o.household_id = b.household_id
                ))
            WHERE u.role='customer' AND u.account_status='active'
              AND b.is_paid=0 AND b.due_date BETWEEN
                  DATE_ADD(CURDATE(), INTERVAL 1 DAY) AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
              AND LOWER(TRIM(b.category_name)) IN ('rent','loan','tuition')";
        if ($customerId !== null) $sql .= ' AND u.id = :customer_id';
        $sql .= ' ORDER BY b.due_date, b.id, u.id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($customerId === null ? [] : [':customer_id' => $customerId]);
        $notifications = new Notification($this->db);
        $created = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $budget) {
            $name = trim((string)$budget['custom_name']) ?: $budget['category_name'];
            $dueDate = date('M j, Y', strtotime($budget['due_date']));
            $title = 'Payment Reminder: '.$name;
            $message = "Reminder: You have an upcoming payment for {$name} due on {$dueDate}.";
            if (strtolower(trim($budget['category_name'])) === 'loan' && (float)$budget['penalty_rate'] > 0) {
                $rate = number_format((float)$budget['penalty_rate'], 2);
                $message .= " Pay on time to avoid a one-time late fee of {$rate}% on this installment.";
            }
            $reference = 'budget-reminder:'.(int)$budget['id'].':'.$budget['due_date'];
            if ($notifications->createForUser((int)$budget['recipient_id'], $title, $message, 'budget_alert', $reference)) {
                $created[] = ['budget_id'=>(int)$budget['id'],'title'=>$title,'message'=>$message,'due_date'=>$budget['due_date']];
            }
        }
        return $created;
    }
}
