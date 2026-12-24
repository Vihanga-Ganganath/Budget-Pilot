<?php
require_once APPROOT . '/Models/Customer/Household.php';

final class BudgetHelper {
    // Supports (month number, year) and the legacy (month string, household ID).
    public static function normalizePeriodAndHousehold(PDO $db, int $userId, $month = null, $year = null, $householdId = null): array {
        $hasYear = is_numeric($year) && (int)$year > 1900;
        if (!$hasYear && is_string($month) && strpos($month, '-') !== false) {
            $monthStr = substr($month, 0, 7);
            if (empty($householdId) && is_numeric($year)) {
                $householdId = (int)$year;
            }
        } else {
            $yearNum = $hasYear ? (int)$year : (int)date('Y');
            $monthNum = !empty($month) ? (int)$month : (int)date('m');
            $monthStr = sprintf('%04d-%02d', $yearNum, $monthNum);
        }

        if (empty($householdId)) {
            $householdId = (new Household($db))->resolveBudgetHousehold($userId);
        }

        return [
            // Null means the user has no household. Callers must stop, never guess one.
            'household_id' => $householdId ? (int)$householdId : null,
            'month_str'    => $monthStr,
            'month_start'  => $monthStr . '-01',
        ];
    }

    public static function insertBudgetNotification(PDO $db, int $userId, string $title, string $message, string $logContext = 'budget notification'): bool {
        try {
            $stmt = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type, is_read, created_at)
                VALUES (:user_id, :title, :message, 'budget_alert', 0, NOW())
            ");
            if ($stmt->execute([':user_id' => $userId, ':title' => $title, ':message' => $message])) {
                return true;
            }
            error_log($logContext . ': ' . ($stmt->errorInfo()[2] ?? 'Insert failed'));
        } catch (Throwable $e) {
            error_log($logContext . ': ' . $e->getMessage());
        }
        return false;
    }

    public static function resolveCategoryForBudget(PDO $db, $category): array {
        if (is_numeric($category)) {
            $categoryId = (int)$category;
            $stmt = $db->prepare("SELECT name FROM transaction_categories WHERE id = ? LIMIT 1");
            $stmt->execute([$categoryId]);
            return [$categoryId, $stmt->fetchColumn() ?: 'Category #' . $categoryId];
        }

        $categoryName = trim((string)$category);
        $stmt = $db->prepare("SELECT id FROM transaction_categories WHERE name LIKE ? LIMIT 1");
        $stmt->execute(['%' . $categoryName . '%']);
        $categoryId = $stmt->fetchColumn();
        if ($categoryId === false) {
            $stmt = $db->prepare("INSERT INTO transaction_categories (name, type, is_active) VALUES (?, 'expense', 1)");
            $stmt->execute([$categoryName]);
            $categoryId = $db->lastInsertId();
        }
        return [(int)$categoryId, $categoryName];
    }

    public static function findExistingBudgetId(PDO $db, int $householdId, ?int $categoryId, string $budgetMonth, ?string $customName = null): ?int {
        $params = [
            ':household_id' => $householdId,
            ':category_id'  => $categoryId,
            ':budget_month' => $budgetMonth,
        ];
        $nameCondition = "(custom_name IS NULL OR custom_name = '')";
        if (!empty($customName)) {
            $nameCondition = 'custom_name = :custom_name';
            $params[':custom_name'] = $customName;
        }

        $stmt = $db->prepare("
            SELECT id FROM budgets
            WHERE household_id = :household_id
              AND category_id = :category_id
              AND $nameCondition
              AND budget_month = :budget_month
            LIMIT 1
        ");
        $stmt->execute($params);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }
}
