<?php
require_once APPROOT . '/Models/Customer/Household.php';
require_once APPROOT . '/Models/Customer/BudgetHelper.php';
/**
 * BudgetModel
 * Handles Module: Budgets (Monthly Budget Limits per Category, Income Tracking).
 * Interconnects with ExpenseModel, CartModel, and Customer views.
 * Tables used: budgets, incomes, user_profiles, transaction_categories, users, savings_goals
 */
require_once APPROOT . '/Models/Customer/IncomeModel.php';
require_once APPROOT . '/Models/Customer/ExpenseModel.php';

require_once APPROOT . '/Models/Customer/LoanLedger.php';

class BudgetModel {
    public function loans(): LoanLedger {
        return new LoanLedger($this->db);
    }

    /** @var \PDO */
    private $db;
    private $incomeModel;

    public function __construct() {
        $this->db = (new Database())->getConnection();
        $this->incomeModel = new IncomeModel($this->db);
    }

    /**
     * Resolves household_id for a given user if not provided.
     *
     * @param int $userId
     * @param int|null $householdId
     * @return int|null
     */
    private function resolveHouseholdId($userId, $householdId = null) {
        if (!empty($householdId)) {
            return (int)$householdId;
        }

        return (new Household($this->db))->resolveBudgetHousehold($userId);
    }

    public function getIncomes($householdId) {
        return $this->incomeModel->getIncomes($householdId);
    }

    public function updateIncome($userId, $householdId, $amount) {
        return $this->incomeModel->updateIncome($userId, $householdId, $amount);
    }

    public function getAdditionalIncomes($householdId) {
        return $this->incomeModel->getAdditionalIncomes($householdId);
    }

    public function addAdditionalIncome($householdId, $userId, $name, $amount) {
        return $this->incomeModel->addAdditionalIncome($householdId, $userId, $name, $amount);
    }

    public function removeAdditionalIncome($id, $householdId) {
        return $this->incomeModel->removeAdditionalIncome($id, $householdId);
    }

    public function saveIncome($user_id, $source = 'Primary Income', $amount = 0.00, $month = null, $year = null) {
        return $this->incomeModel->saveIncome($user_id, $source, $amount, $month, $year);
    }

    public function getTotalMonthlyIncome($user_id, $month = null, $year = null) {
        return $this->incomeModel->getTotalMonthlyIncome($user_id, $month, $year);
    }

    // ===================== CATEGORIES =====================

    // The plan categories with their suggested % (transaction_categories.suggested_percent).
    public function getCategories() {
        return $this->db->query(
            "SELECT id, name, suggested_percent FROM transaction_categories
             WHERE household_id IS NULL AND type = 'expense' AND is_active = 1
             ORDER BY id"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // ===================== SAVINGS GOAL =====================

    // The household's savings goal row from savings_goals (created at sign-up).
    public function getSavingsGoal($householdId) {
        if (!$householdId) {
            return [
                'name' => 'Monthly Savings Goal',
                'target_amount' => 0.0,
                'current_amount' => 0.0,
                'status' => 'active'
            ];
        }

        $stmt = $this->db->prepare(
            "SELECT name, target_amount, current_amount, status FROM savings_goals
             WHERE household_id = ? AND name = 'Monthly Savings Goal'"
        );
        $stmt->execute([$householdId]);
        $goal = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$goal) {
            // accounts made before this change: copy the sign-up value from user_profiles once
            $stmt = $this->db->prepare(
                "SELECT p.financial_goals FROM users u JOIN user_profiles p ON p.user_id = u.id
                 WHERE u.household_id = ? AND u.household_role = 'head'"
            );
            $stmt->execute([$householdId]);
            $this->setSavingsGoal($householdId, (float) $stmt->fetchColumn());
            return $this->getSavingsGoal($householdId);
        }
        return $goal;
    }

    // Saves the savings goal amount (used when the account holder changes it in Settings).
    public function setSavingsGoal($householdId, $amount) {
        if (!$householdId) {
            return;
        }

        $stmt = $this->db->prepare("SELECT id FROM savings_goals WHERE household_id = ? AND name = 'Monthly Savings Goal'");
        $stmt->execute([$householdId]);
        $id = $stmt->fetchColumn();

        if ($id) {
            $stmt = $this->db->prepare("UPDATE savings_goals SET target_amount = ? WHERE id = ?");
            $stmt->execute([$amount, $id]);
        } else {
            $stmt = $this->db->prepare("INSERT INTO savings_goals (household_id, name, target_amount) VALUES (?, 'Monthly Savings Goal', ?)");
            $stmt->execute([$householdId, $amount]);
        }
    }

    // ===================== MONTHLY PLAN =====================

    // Saved limits for this month as [category_id => amount]
    public function getPlan($householdId) {
        if (!$householdId) {
            return [];
        }

        $stmt = $this->db->prepare(
            "SELECT category_id, amount FROM budgets
             WHERE household_id = ? AND budget_month = DATE_FORMAT(CURDATE(), '%Y-%m-01')"
        );
        $stmt->execute([$householdId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    // Saved full budget rows including due date, penalty rate, and status flags
    public function getDetailedPlan($householdId) {
        if (!$householdId) {
            return [];
        }

        $stmt = $this->db->prepare(
            "SELECT category_id, amount, due_date, penalty_rate, penalty_applied, is_paid 
             FROM budgets
             WHERE household_id = ? AND budget_month = DATE_FORMAT(CURDATE(), '%Y-%m-01')"
        );
        $stmt->execute([$householdId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $r) {
            $result[$r['category_id']] = $r;
        }
        return $result;
    }

    // Saves this month's limits with optional due dates and penalty rates
    public function savePlan($householdId, $limits, $dueDates = [], $penaltyRates = []) {
        if (!$householdId) {
            return;
        }

        $stmt = $this->db->prepare(
            "INSERT INTO budgets (household_id, category_id, amount, budget_month, due_date, penalty_rate)
             VALUES (?, ?, ?, DATE_FORMAT(CURDATE(), '%Y-%m-01'), ?, ?)
             ON DUPLICATE KEY UPDATE 
                amount = VALUES(amount),
                due_date = VALUES(due_date),
                penalty_rate = VALUES(penalty_rate)"
        );
        foreach ($limits as $categoryId => $amount) {
            $dueDate = !empty($dueDates[$categoryId]) ? $dueDates[$categoryId] : null;
            $penaltyRate = isset($penaltyRates[$categoryId]) ? (float)$penaltyRates[$categoryId] : 0.00;
            $stmt->execute([$householdId, $categoryId, $amount, $dueDate, $penaltyRate]);
        }
    }

    /**
     * Fetch allocated Grocery Budget for this month for a given household.
     * Checks custom saved limits first; falls back to suggested % or default.
     *
     * @param int|null $householdId
     * @return float
     */
    public function getGroceryBudget($householdId) {
        if (!$householdId) {
            return 150.00;
        }

        // 1. Check if a budget limit was set specifically for Grocery for this month
        $stmt = $this->db->prepare(
            "SELECT b.amount 
             FROM budgets b
             JOIN transaction_categories tc ON b.category_id = tc.id
             WHERE b.household_id = ? 
               AND tc.name LIKE '%Grocer%'
               AND b.budget_month = DATE_FORMAT(CURDATE(), '%Y-%m-01')
             LIMIT 1"
        );
        $stmt->execute([$householdId]);
        $amount = $stmt->fetchColumn();

        if ($amount !== false && (float)$amount > 0) {
            return round((float)$amount, 2);
        }

        // 2. Fall back to suggested plan: (total income - savings goal) * 30%
        $incomes = $this->getIncomes($householdId);
        $totalIncome = 0.0;
        foreach ($incomes as $inc) {
            $totalIncome += (float)($inc['monthly_income'] ?? 0);
        }

        $extras = $this->getAdditionalIncomes($householdId);
        foreach ($extras as $ext) {
            $totalIncome += (float)($ext['amount'] ?? 0);
        }

        $savingsGoal = $this->getSavingsGoal($householdId);
        $goalAmount = (float)($savingsGoal['target_amount'] ?? 0);

        $available = max(0, $totalIncome - $goalAmount);

        $catStmt = $this->db->query("SELECT suggested_percent FROM transaction_categories WHERE name LIKE '%Grocer%' LIMIT 1");
        $percent = (float)($catStmt ? $catStmt->fetchColumn() : 30);
        if ($percent <= 0) $percent = 30;

        $suggestedGrocery = round($available * ($percent / 100), 2);

        return $suggestedGrocery > 0 ? $suggestedGrocery : 150.00;
    }

    /**
     * Helper to get grocery budget directly by user ID.
     *
     * @param int $userId
     * @return float
     */
    public function getGroceryBudgetByUserId($userId) {
        $householdId = (new Household($this->db))->getHouseholdId($userId);
        return $this->getGroceryBudget($householdId);
    }

    /**
     * Set or update a monthly budget limit for a specific category and month.
     * Supports ($user_id, $category, $amount, $month, $year) and ($user_id, $category, $amount, $monthString, $householdId).
     *
     * @param int $userId
     * @param string|int $category Category name or category ID
     * @param float $amount Allocated budget amount
     * @param int|string|null $month Month (1-12) or 'YYYY-MM' / 'YYYY-MM-DD'
     * @param int|null $year Year (e.g. 2026) or optional household ID
     * @return bool
     */
    public function setOrUpdateBudget($userId, $category, $amount, $month = null, $year = null, $dueDate = null, $penaltyRate = 0.00, $customName = null, $budgetId = null, $durationMonths = null) {
        $userId = (int)$userId;
        $amount = max(0.00, (float)$amount);
        $penaltyRate = max(0.00, (float)$penaltyRate);
        $cleanDueDate = (!empty($dueDate) && strtotime($dueDate)) ? date('Y-m-d', strtotime($dueDate)) : null;
        $cleanCustomName = !empty($customName) ? trim((string)$customName) : null;
        $cleanDurationMonths = (!empty($durationMonths) && (int)$durationMonths > 0) ? (int)$durationMonths : null;

        $period = BudgetHelper::normalizePeriodAndHousehold($this->db, $userId, $month, $year);
        $householdId = $period['household_id'];
        // The legacy date overload stores a supplied day verbatim.
        $budgetMonth = is_string($month) && strlen($month) === 10 && substr($month, 0, 7) === $period['month_str']
            ? $month : $period['month_start'];

        [$categoryId, $categoryName] = BudgetHelper::resolveCategoryForBudget($this->db, $category);

        // Enforce category-specific rules: only Loan supports penalty_rate & duration_months
        $isLoan = (strtolower(trim($categoryName)) === 'loan');
        if (!$isLoan) {
            $penaltyRate = 0.00;
            $cleanDurationMonths = null;
        }

        // The form edits only the base allocation. Retain the last known
        // snapshot until the next refresh replaces it (also for paid cards).
        $amountUpdate = $isLoan
            ? 'amount = :amount + COALESCE(penalty_amount, 0)'
            : 'amount = :amount';

        // 1. If budgetId is provided and exists, update directly by primary key
        if (!empty($budgetId) && (int)$budgetId > 0) {
            $upStmt = $this->db->prepare("
                UPDATE budgets 
                SET $amountUpdate,
                    due_date = :due_date,
                    penalty_rate = :penalty_rate,
                    duration_months = :duration_months,
                    custom_name = :custom_name,
                    category_id = :category_id,
                    category = :category_name,
                    updated_at = NOW()
                WHERE id = :id AND (household_id = :household_id OR user_id = :user_id)
            ");
            return $upStmt->execute([
                ':amount'          => $amount,
                ':due_date'        => $cleanDueDate,
                ':penalty_rate'    => $penaltyRate,
                ':duration_months' => $cleanDurationMonths,
                ':custom_name'     => $cleanCustomName,
                ':category_id'     => $categoryId,
                ':category_name'   => $categoryName,
                ':id'              => (int)$budgetId,
                ':household_id'    => $householdId,
                ':user_id'         => $userId
            ]);
        }

        $existingId = BudgetHelper::findExistingBudgetId(
            $this->db, $householdId, $userId, $categoryId, $budgetMonth, $cleanCustomName
        );

        if ($existingId) {
            $upStmt = $this->db->prepare("
                UPDATE budgets 
                SET $amountUpdate,
                    due_date = :due_date,
                    penalty_rate = :penalty_rate,
                    duration_months = :duration_months,
                    custom_name = :custom_name,
                    updated_at = NOW()
                WHERE id = :id
            ");
            return $upStmt->execute([
                ':amount'          => $amount,
                ':due_date'        => $cleanDueDate,
                ':penalty_rate'    => $penaltyRate,
                ':duration_months' => $cleanDurationMonths,
                ':custom_name'     => $cleanCustomName,
                ':id'              => (int)$existingId
            ]);
        }

        // 3. Otherwise, insert a new budget row
        $query = "
            INSERT INTO budgets (
                household_id, user_id, category_id, category, custom_name, amount, budget_month, 
                due_date, penalty_rate, duration_months, created_at
            ) VALUES (
                :household_id, :user_id, :category_id, :category_name, :custom_name, :amount, :budget_month, 
                :due_date, :penalty_rate, :duration_months, NOW()
            )
        ";
        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':household_id', $householdId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':category_name', $categoryName, PDO::PARAM_STR);
        $stmt->bindValue(':custom_name', $cleanCustomName, $cleanCustomName !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':amount', $amount);
        $stmt->bindValue(':budget_month', $budgetMonth, PDO::PARAM_STR);
        $stmt->bindValue(':due_date', $cleanDueDate, $cleanDueDate !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':penalty_rate', $penaltyRate);
        $stmt->bindValue(':duration_months', $cleanDurationMonths, $cleanDurationMonths !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);

        return $stmt->execute();
    }

    /**
     * Get all budgets saved for a household for a specific month.
     */
    public function getMonthlyBudgets($householdId, $monthDate = null) {
        if (!$householdId) return [];
        $budgetMonth = !empty($monthDate) ? date('Y-m-01', strtotime($monthDate)) : date('Y-m-01');

        $stmt = $this->db->prepare("
            SELECT b.id AS budget_id, b.household_id, b.user_id, b.category_id, 
                    b.category_name,
                    b.category, b.custom_name, b.amount, b.budget_month, 
                    b.due_date, b.penalty_rate, b.duration_months, b.penalty_applied, b.is_paid,
                    b.suggested_percent, raw.penalty_amount, l.id AS loan_id, l.principal_amount,
                    l.interest_rate, l.start_date, l.remaining_balance, l.status,
                    l.duration_months AS loan_term,
                    (SELECT COUNT(*) FROM loan_payments lp WHERE lp.loan_id = l.id) AS payment_count
            FROM view_budget_category_details b
            JOIN budgets raw ON raw.id = b.id
            LEFT JOIN loans l ON l.id = raw.loan_id AND l.household_id = b.household_id
            WHERE b.household_id = ? AND b.budget_month = ?
            ORDER BY b.id ASC
        ");
        $stmt->execute([$householdId, $budgetMonth]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Delete a budget row by ID and household.
     */
    public function deleteBudget($budgetId, $householdId) {
        $stmt = $this->db->prepare("DELETE FROM budgets WHERE id = ? AND household_id = ?");
        return $stmt->execute([(int)$budgetId, (int)$householdId]);
    }

    /**
     * Get unpaid pending fixed budgets (Rent, Loan, Tuition) for the current month.
     */
    public function getPendingFixedBudgets($userId, $householdId = null, $month = null, $year = null) {
        $userId = (int)$userId;
        if ($userId <= 0) return [];

        $period = BudgetHelper::normalizePeriodAndHousehold($this->db, $userId, $month, $year, $householdId);
        $monthStr = $period['month_str'];
        $householdId = $period['household_id'];

        $stmt = $this->db->prepare("
            SELECT b.id, b.household_id, b.user_id, b.category_id, b.category, 
                   b.custom_name, b.amount, b.due_date, b.penalty_rate, b.duration_months, b.penalty_applied, b.is_paid,
                   b.category_name, raw.penalty_amount, l.id AS loan_id, l.principal_amount, l.interest_rate,
                   l.duration_months AS loan_term, l.remaining_balance, l.status,
                   (SELECT COUNT(*) FROM loan_payments lp WHERE lp.loan_id = l.id) AS payment_count
            FROM view_budget_category_details b
            JOIN budgets raw ON raw.id = b.id
            LEFT JOIN loans l ON l.id = raw.loan_id AND l.household_id = b.household_id
            WHERE ((b.user_id = :user_id) OR (b.household_id IS NOT NULL AND b.household_id = :household_id))
              AND b.is_paid = 0
              AND b.amount > 0
              AND DATE_FORMAT(b.budget_month, '%Y-%m') = :month_str
              AND (LOWER(b.category_name) IN ('rent', 'loan', 'tuition'))
            ORDER BY b.due_date ASC, b.id ASC
        ");
        $stmt->execute([
            ':user_id'      => $userId,
            ':household_id' => $householdId,
            ':month_str'    => $monthStr
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $key => $row) {
            if (strtolower(trim($row['category_name'])) !== 'loan') continue;
            $part = LoanSchedule::forBudget($row);
            if ($part) $rows[$key]['amount'] = $part['total'];
            else unset($rows[$key]);
        }
        return $rows;
    }

    /**
     * One-click action: mark a single budget as paid, automatically creating the expense record.
     */
    public function markBudgetAsPaid($budgetId, $userId, $householdId = null) {
        $budgetId = (int)$budgetId;
        $userId = (int)$userId;
        $householdId = $this->resolveHouseholdId($userId, $householdId);

        $stmt = $this->db->prepare("
            SELECT b.*, raw.penalty_amount, raw.loan_id
            FROM view_budget_category_details b JOIN budgets raw ON raw.id = b.id
            WHERE b.id = :id AND ((b.user_id = :user_id) OR (b.household_id IS NOT NULL AND b.household_id = :household_id))
            LIMIT 1
        ");
        $stmt->execute([
            ':id'           => $budgetId,
            ':user_id'      => $userId,
            ':household_id' => $householdId
        ]);
        $budget = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$budget || $budget['is_paid']) return false;
        if ($budget['loan_id']) {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['loan_csrf'])
                || !is_string($_POST['loan_csrf'] ?? null)
                || !hash_equals($_SESSION['loan_csrf'], $_POST['loan_csrf'])) return false;
            $amount = $_POST['loan_amount'][$budgetId] ?? null;
            if (!is_string($amount)) return false;
            try {
                return (bool)$this->loans()->save($userId, $householdId, $budgetId,
                    ['loan_id' => (string)$budget['loan_id'], 'amount_paid' => $amount]);
            } catch (DomainException $e) {
                return false;
            }
        }

        $amount = (float)$budget['amount'];
        if (strtolower(trim($budget['category_name'] ?? '')) === 'loan') {
            $due = LoanSchedule::forBudget($budget);
            if (!$due) return false;
            $amount = $due['total'];
        }
        $categoryId = (int)$budget['category_id'];
        $catName = $budget['category_name'] ?: 'Fixed Expense';
        $customName = $budget['custom_name'] ?? null;
        $date = isset($due) ? LoanSchedule::today() : date('Y-m-d');
        $desc = !empty($customName) ? "Fixed Payment: {$customName}" : "Fixed Payment: {$catName}";

        $ledgerDescription = !empty($customName) ? "{$customName} ({$catName})" : $desc;
        $expenses = new ExpenseModel($this->db);
        $expenses->recordCategorizedExpense(
            $userId, $householdId, $categoryId, $catName, $amount, $date, $desc, $customName, $ledgerDescription
        );

        // 3. Mark the budget as paid in budgets table
        if (isset($due)) {
            $up = $this->db->prepare("UPDATE budgets SET is_paid = 1, amount = ?, penalty_amount = ?, penalty_applied = ? WHERE id = ?");
            $up->execute([$amount, $due['fee'], (int)($due['days'] > 0), $budgetId]);
        } else {
            $up = $this->db->prepare("UPDATE budgets SET is_paid = 1, updated_at = NOW() WHERE id = ?");
            $up->execute([$budgetId]);
        }

        return true;
    }

    /**
     * One-click action: mark ALL pending fixed budgets as paid.
     */
    public function markAllBudgetsAsPaid($userId, $householdId = null, $month = null, $year = null) {
        $pending = $this->getPendingFixedBudgets($userId, $householdId, $month, $year);
        $count = 0;
        foreach ($pending as $b) {
            if ($this->markBudgetAsPaid($b['id'], $userId, $householdId)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Early reminder logic: Check if current date is between 1st and 7th of the month.
     * Inserts reminder notifications for unpaid fixed budgets with upcoming due dates.
     */
    public function checkEarlyReminders($userId, $month = null, $year = null, $force = false) {
        $userId = (int)$userId;
        if ($userId <= 0) return [];

        $day = (int)date('j');
        // Check if current date is between 1st and 7th of the month
        if (!$force && ($day < 1 || $day > 7)) {
            return [];
        }

        $period = BudgetHelper::normalizePeriodAndHousehold($this->db, $userId, $month, $year);
        $monthStr = $period['month_str'];
        $householdId = $period['household_id'];

        // Fetch unpaid fixed budgets for this month
        $stmt = $this->db->prepare("
            SELECT b.id, b.household_id, b.user_id, b.category_id, b.category, 
                   b.custom_name, b.amount, b.due_date, b.penalty_rate, 
                   b.category_name
            FROM view_budget_category_details b
            WHERE ((b.user_id = :user_id) OR (b.household_id IS NOT NULL AND b.household_id = :household_id))
              AND b.is_paid = 0
              AND b.due_date IS NOT NULL
              AND DATE_FORMAT(b.budget_month, '%Y-%m') = :month_str
              AND (LOWER(b.category_name) IN ('rent', 'loan', 'tuition'))
            ORDER BY b.due_date ASC
        ");
        $stmt->execute([
            ':user_id'      => $userId,
            ':household_id' => $householdId,
            ':month_str'    => $monthStr
        ]);
        $unpaidBudgets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sentReminders = [];

        foreach ($unpaidBudgets as $b) {
            $displayName = !empty($b['custom_name']) ? $b['custom_name'] : $b['category_name'];
            $dueDateFormatted = date('M j, Y', strtotime($b['due_date']));
            $penaltyRate = number_format((float)$b['penalty_rate'], 2);
            $targetUserId = !empty($b['user_id']) ? (int)$b['user_id'] : $userId;

            $title = "Payment Reminder: " . $displayName;
            if (strtolower(trim($b['category_name'])) === 'loan' && (float)$b['penalty_rate'] > 0) {
                $message = "Reminder: You have an upcoming payment for {$displayName} due on {$dueDateFormatted}. Pay on time to avoid a one-time late fee of {$penaltyRate}% on this installment.";
            } else {
                $message = "Reminder: You have an upcoming payment for {$displayName} due on {$dueDateFormatted}.";
            }

            // Check if already notified this month to avoid duplicates
            $chk = $this->db->prepare("
                SELECT COUNT(*) FROM notifications 
                WHERE user_id = :uid 
                  AND type = 'budget_alert' 
                  AND title = :title 
                  AND DATE_FORMAT(created_at, '%Y-%m') = :month_str
            ");
            $chk->execute([
                ':uid'       => $targetUserId,
                ':title'     => $title,
                ':month_str' => $monthStr
            ]);
            $alreadyNotified = (int)$chk->fetchColumn();

            if ($alreadyNotified === 0 && BudgetHelper::insertBudgetNotification(
                $this->db, $targetUserId, $title, $message, 'checkEarlyReminders notification insert error'
            )) {
                $sentReminders[] = [
                    'budget_id' => $b['id'],
                    'title'     => $title,
                    'message'   => $message
                ];
            }
        }

        return $sentReminders;
    }

    /**
     * Check for overdue fixed expense budgets and apply penalties + notifications.
     *
     * @param int $user_id
     * @param int|null $month
     * @param int|null $year
     * @return array List of applied penalties
     */
    public function checkOverdueBudgets($user_id, $month = null, $year = null) {
        $user_id = (int)$user_id;
        if ($user_id <= 0) return [];

        $period = BudgetHelper::normalizePeriodAndHousehold($this->db, $user_id, $month, $year);
        $monthStr = $period['month_str'];
        $householdId = $period['household_id'];
        $today = LoanSchedule::today();

        // Refresh unpaid loans even after the first notice. Previous fees are
        // replaced, never added to the basis for the next day's charge.
        $stmt = $this->db->prepare("
            SELECT b.*, raw.penalty_amount, raw.loan_id, l.principal_amount, l.start_date,
                   l.duration_months AS loan_term, l.interest_rate, l.remaining_balance, l.status,
                   (SELECT COUNT(*) FROM loan_payments lp WHERE lp.loan_id = l.id) AS payment_count
            FROM view_budget_category_details b
            JOIN budgets raw ON raw.id = b.id
            LEFT JOIN loans l ON l.id = raw.loan_id AND l.household_id = b.household_id
            WHERE (b.user_id = :user_id OR b.household_id = :household_id)
              AND (b.due_date < :today OR b.penalty_applied = 1)
              AND b.is_paid = 0
              AND DATE_FORMAT(b.budget_month, '%Y-%m') = :month_str
              AND LOWER(b.category_name) = 'loan'
        ");
        $stmt->execute([
            ':user_id'      => $user_id,
            ':household_id' => $householdId,
            ':today'        => $today,
            ':month_str'    => $monthStr
        ]);
        $overdueList = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $penaltiesApplied = [];

        foreach ($overdueList as $b) {
            $budgetId = (int)$b['id'];
            $currentAmount = (float)$b['amount'];
            $penaltyRate = (float)($b['penalty_rate'] ?? 0.00);
            $baseCatName = !empty($b['category_name']) ? $b['category_name'] : (!empty($b['category']) ? $b['category'] : 'Fixed Expense');
            
            // Strictly enforce: automated penalties ONLY apply to Loan category
            if (strtolower(trim($baseCatName)) !== 'loan') {
                continue;
            }

            $catName = !empty($b['custom_name']) ? $b['custom_name'] : $baseCatName;
            $dueDateFormatted = !empty($b['due_date']) ? date('M d, Y', strtotime($b['due_date'])) : '';

            $due = LoanSchedule::forBudget($b);
            $penalty = $due['fee'] ?? 0.0;
            $overdue = (int)(($due['days'] ?? 0) > 0);
            $newAmount = round(LoanSchedule::budgetBase($b) + $penalty, 2);
            if ($overdue === (int)$b['penalty_applied'] && $b['penalty_amount'] !== null
                && $penalty == $b['penalty_amount']) continue;

            // Do not overwrite a competing payment, edit or fee refresh.
            $upStmt = $this->db->prepare("
                UPDATE budgets SET amount = ?, penalty_amount = ?, penalty_applied = ?, updated_at = NOW()
                WHERE id = ? AND is_paid = 0 AND amount = ? AND penalty_applied = ?
                  AND due_date <=> ? AND penalty_rate <=> ? AND loan_id <=> ?
            ");
            $upStmt->execute([$newAmount, $penalty, $overdue, $budgetId, $currentAmount,
                $b['penalty_applied'], $b['due_date'], $b['penalty_rate'], $b['loan_id']]);

            // Notify only when the installment first becomes overdue.
            if (!$upStmt->rowCount() || !$overdue || $b['penalty_applied']) continue;
            $targetUserId = !empty($b['user_id']) ? (int)$b['user_id'] : $user_id;
            $title = "Overdue Alert: {$catName} Payment Past Due";
            $message = "Your payment for {$catName} was due on {$dueDateFormatted}. "
                . "One-time late fee: {$penaltyRate}% of the installment. As of {$today}, "
                . formatMoney($penalty) . " is included. Total due: " . formatMoney($due['total']) . ".";

            BudgetHelper::insertBudgetNotification(
                $this->db, $targetUserId, $title, $message, 'Failed to insert overdue notification'
            );

            $penaltiesApplied[] = [
                'budget_id'     => $budgetId,
                'category'      => $catName,
                'due_date'      => $b['due_date'],
                'penalty_rate'  => $penaltyRate,
                'penalty'       => $penalty,
                'old_amount'    => $currentAmount,
                'new_amount'    => $newAmount
            ];
        }

        return $penaltiesApplied;
    }

    /**
     * Retrieve the full budget row for a specific category and month.
     *
     * @param int $userId
     * @param string|int $category
     * @param int|string|null $month
     * @param int|null $year
     * @return array|null
     */
    public function getBudgetRowByCategory($userId, $category, $month = null, $year = null) {
        $userId = (int)$userId;
        // A standalone month number historically defaults to the current month for reads.
        if (is_numeric($month) && (int)$year <= 1900) {
            $month = null;
        }
        $period = BudgetHelper::normalizePeriodAndHousehold($this->db, $userId, $month, $year);
        $budgetMonth = $period['month_str'];
        $householdId = $period['household_id'];

        $categoryId = is_numeric($category) ? (int)$category : null;
        $categoryName = is_numeric($category) ? '' : trim((string)$category);

        $stmt = $this->db->prepare("
            SELECT id, household_id, user_id, category_id, category, custom_name, amount, 
                   due_date, penalty_rate, duration_months, penalty_applied, is_paid, budget_month
            FROM budgets 
            WHERE ((household_id IS NOT NULL AND household_id = :household_id) OR user_id = :user_id)
              AND (
                  category_id = :category_id
                  OR (:category_name != '' AND (category = :category_exact OR category LIKE :category_like))
              )
              AND DATE_FORMAT(budget_month, '%Y-%m') = :budget_month
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->bindValue(':household_id', $householdId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':category_name', $categoryName, PDO::PARAM_STR);
        $stmt->bindValue(':category_exact', $categoryName, PDO::PARAM_STR);
        $stmt->bindValue(':category_like', '%' . $categoryName . '%', PDO::PARAM_STR);
        $stmt->bindValue(':budget_month', $budgetMonth, PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Checks if a newly added expense for Rent, Loan, or Tuition covers the allocated budget.
     * If total expenses cover the allocated amount, updates is_paid = 1.
     *
     * @param int $userId
     * @param int $categoryId
     * @param string|null $date
     * @param int|null $householdId
     * @return bool
     */
    public function markBudgetPaidIfCovered($userId, $categoryId, $date = null, $householdId = null) {
        $stmt = $this->db->prepare("SELECT name FROM transaction_categories WHERE id = ? LIMIT 1");
        $stmt->execute([(int)$categoryId]);
        $catName = $stmt->fetchColumn();
        if (!$catName || !in_array(strtolower(trim($catName)), ['rent', 'loan', 'tuition'])) {
            return false;
        }

        $monthStr = !empty($date) ? date('Y-m', strtotime($date)) : date('Y-m');
        $householdId = $this->resolveHouseholdId($userId, $householdId);

        // Fetch current budget row
        $bStmt = $this->db->prepare("
            SELECT id, amount, is_paid, loan_id 
            FROM budgets 
            WHERE (user_id = :user_id OR (household_id IS NOT NULL AND household_id = :household_id))
              AND category_id = :category_id
              AND DATE_FORMAT(budget_month, '%Y-%m') = :month_str
            ORDER BY id DESC LIMIT 1
        ");
        $bStmt->execute([
            ':user_id'     => (int)$userId,
            ':household_id'=> (int)$householdId,
            ':category_id' => (int)$categoryId,
            ':month_str'   => $monthStr
        ]);
        $budget = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!$budget || !empty($budget['loan_id']) || (float)$budget['amount'] <= 0) {
            return false;
        }

        // Calculate total expenses for this category this month
        $spentStmt = $this->db->prepare("
            SELECT COALESCE(SUM(amount), 0.00) 
            FROM transactions 
            WHERE (user_id = :user_id OR household_id = :household_id)
              AND category_id = :category_id 
              AND type = 'expense'
              AND DATE_FORMAT(transaction_date, '%Y-%m') = :month_str
        ");
        $spentStmt->execute([
            ':user_id'     => (int)$userId,
            ':household_id'=> (int)$householdId,
            ':category_id' => (int)$categoryId,
            ':month_str'   => $monthStr
        ]);
        $totalSpent = (float)$spentStmt->fetchColumn();

        $expStmt = $this->db->prepare("
            SELECT COALESCE(SUM(amount), 0.00) 
            FROM expenses 
            WHERE (user_id = :user_id OR household_id = :household_id)
              AND (category_id = :category_id OR category LIKE :cat_like)
              AND DATE_FORMAT(expense_date, '%Y-%m') = :month_str
        ");
        $expStmt->execute([
            ':user_id'     => (int)$userId,
            ':household_id'=> (int)$householdId,
            ':category_id' => (int)$categoryId,
            ':cat_like'    => '%' . $catName . '%',
            ':month_str'   => $monthStr
        ]);
        $totalSpent = max($totalSpent, (float)$expStmt->fetchColumn());

        // If total spent covers the allocated amount, set is_paid = 1
        if ($totalSpent >= (float)$budget['amount']) {
            $up = $this->db->prepare("UPDATE budgets SET is_paid = 1, updated_at = NOW() WHERE id = ?");
            $up->execute([$budget['id']]);
            return true;
        }

        return false;
    }

    /**
     * Retrieve the allocated budget limit for a specific category and month.
     *
     * @param int $userId
     * @param string|int $category
     * @param int|string|null $month Month (1-12) or 'YYYY-MM' / 'YYYY-MM-DD'
     * @param int|null $year Year (e.g. 2026) or household ID
     * @return float
     */
    public function getBudgetByCategory($userId, $category, $month = null, $year = null) {
        $row = $this->getBudgetRowByCategory($userId, $category, $month, $year);
        $amount = (float)($row['amount'] ?? 0);
        if ($amount > 0) {
            return round($amount, 2);
        }

        if (stripos((string)$category, 'grocer') !== false) {
            $period = BudgetHelper::normalizePeriodAndHousehold($this->db, (int)$userId, $month, $year);
            return $this->getGroceryBudget($period['household_id']);
        }

        return 0.00;
    }
}
?>
