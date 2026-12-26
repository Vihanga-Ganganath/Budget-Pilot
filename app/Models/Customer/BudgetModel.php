<?php
require_once APPROOT . '/Models/Customer/IncomeModel.php';
require_once APPROOT . '/Models/Customer/ExpenseModel.php';
require_once APPROOT . '/Models/Customer/LoanModel.php';

/**
 * BudgetModel - this month's income, limits, due dates and savings for one household.
 * Tables used: budgets, loans, incomes, savings_goals, transaction_categories, transactions
 */
class BudgetModel {
    public const FIXED   = ['Rent', 'Tuition', 'Loan'];
    public const UTILITY = 'Utility Bills';
    public const UTILITY_BILLS = ['Electricity', 'Water', 'Gas'];

    private $db;
    private $incomes;
    private $loans;

    public function __construct() {
        $this->db      = (new Database())->getConnection();
        $this->incomes = new IncomeModel($this->db);
        $this->loans   = new LoanModel($this->db);
    }

    // The Sri Lankan date. XAMPP's PHP often uses another timezone.
    public static function today() {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    }

    private static function month() {
        return substr(self::today(), 0, 7) . '-01';
    }

    // The last due date the Budgets page accepts: each month's page holds only that month's bills.
    public static function monthEnd() {
        return date('Y-m-t', strtotime(self::month()));
    }

    // One flat fee on the installment, only after the due date. Older unpaid rows already include theirs.
    private static function lateFee(array $row) {
        return empty($row['penalty_applied']) && $row['due_date'] && $row['due_date'] < self::today() ? round($row['amount'] * $row['penalty_rate'] / 100, 2) : 0.0;
    }

    // ===================== READ =====================

    // Income of the account holder and each family member.
    public function getIncomes($householdId) {
        return $this->incomes->getIncomes($householdId);
    }

    public function getTotalIncome($householdId) {
        return array_sum(array_column($this->getIncomes($householdId), 'monthly_income'));
    }

    // Every loan as ['loan5' => row], in the same shape as getRows, so the page can use the same card.
    public function getLoans($householdId) {
        $loans = [];
        foreach ($this->loans->getAll($householdId, self::month()) as $loan) {
            $key = 'loan' . $loan['id'];
            $day = min((int) substr($loan['start_date'], 8), (int) date('t', strtotime(self::month())));
            $row = ['id' => $key, 'loan_id' => (int) $loan['id'], 'name' => $loan['loan_name'], 'fixed' => true] + $loan;
            $row['amount']   = (float) ($loan['amount'] ?? LoanModel::installment($loan));
            $row['due_date'] = $loan['due_date'] ?: substr(self::month(), 0, 8) . sprintf('%02d', $day);
            $row['overdue']  = !$row['is_paid'] && $row['due_date'] < self::today();
            $row['fee']      = $row['is_paid'] ? 0.0 : self::lateFee($row);
            $loans[$key] = $row;
        }
        return $loans;
    }

    public function getCategories() {
        return $this->db->query(
            "SELECT id, name FROM transaction_categories
             WHERE household_id IS NULL AND type = 'expense' AND is_active = 1 ORDER BY name = 'Other', id"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // Every category with this month's limit, due date and status, as [category_id => row].
    // A utility bill counts as paid once an expense is recorded for it this month.
    public function getRows($householdId) {
        $stmt = $this->db->prepare(
            "SELECT c.id, c.name, b.id AS budget_id, COALESCE(b.amount, 0) AS amount, b.due_date,
                    COALESCE(b.penalty_rate, 0) AS penalty_rate, b.penalty_applied, b.loan_id,
                    COALESCE(b.is_paid, 0) OR (c.name = :utility AND EXISTS (
                        SELECT 1 FROM transactions t WHERE t.household_id = :h1 AND t.category_id = c.id AND t.type = 'expense'
                        AND t.transaction_date BETWEEN :m1 AND LAST_DAY(:m2))) AS is_paid
             FROM transaction_categories c
             LEFT JOIN budgets b ON b.id = (SELECT MIN(id) FROM budgets
                 WHERE household_id = :h2 AND category_id = c.id AND budget_month = :m3)
             WHERE c.household_id IS NULL AND c.type = 'expense' AND c.is_active = 1
             ORDER BY c.name = 'Other', c.id"
        );
        $month = self::month();
        $stmt->execute([':utility' => self::UTILITY, ':h1' => $householdId, ':h2' => $householdId,
            ':m1' => $month, ':m2' => $month, ':m3' => $month]);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['fixed']   = in_array($row['name'], self::FIXED, true);
            if ($row['name'] === 'Loan') $row['amount'] = $this->getBudgetByCategory(null, 'Loan', $month, $householdId); // all loans together
            $row['overdue'] = $row['amount'] > 0 && !$row['is_paid'] && $row['due_date'] && $row['due_date'] < self::today();
            $row['fee']     = $row['is_paid'] ? 0.0 : self::lateFee($row);
            $rows[$row['id']] = $row;
        }
        return $rows;
    }

    // Extra rent, tuition or loan rows saved by the older Budgets page, as ['extra12' => row]. They get their own cards.
    public function getExtras($householdId) {
        $shown = array_column($this->getRows($householdId), 'budget_id');
        $stmt  = $this->db->prepare(
            "SELECT b.id AS budget_id, COALESCE(NULLIF(b.custom_name, ''), c.name) AS name, c.name AS category, b.amount, b.due_date,
                    COALESCE(b.penalty_rate, 0) AS penalty_rate, b.penalty_applied, b.is_paid
             FROM budgets b JOIN transaction_categories c ON c.id = b.category_id
             WHERE b.household_id = ? AND b.budget_month = ? AND b.amount > 0 AND b.loan_id IS NULL AND c.name IN ('Rent', 'Tuition', 'Loan')"
        );
        $stmt->execute([$householdId, self::month()]);
        $extras = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['category'] !== 'Loan' && in_array($row['budget_id'], $shown)) continue;
            $key = 'extra' . $row['budget_id'];
            $row['overdue'] = !$row['is_paid'] && $row['due_date'] && $row['due_date'] < self::today();
            $row['fee']     = $row['is_paid'] ? 0.0 : self::lateFee($row);
            $extras[$key]   = ['id' => $key, 'fixed' => true, 'extra' => true] + $row;
        }
        return $extras;
    }

    // CCPI and NCPI percentages as [plan => [category_id => percent]].
    public function getPlanPercentages() {
        $plans = [];
        foreach ($this->db->query('SELECT plan, category_id, percent FROM budget_plan_percentages') as $row) {
            $plans[$row['plan']][$row['category_id']] = (float) $row['percent'];
        }
        return $plans;
    }

    public function getSavings($householdId) {
        $stmt = $this->db->prepare("SELECT target_amount FROM savings_goals WHERE household_id = ? AND name = 'Monthly Savings Goal'");
        $stmt->execute([$householdId]);
        return (float) $stmt->fetchColumn();
    }

    // Used by the cart.
    public function getBudgetByCategory($userId, $category, $month, $householdId) {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(b.amount), 0) FROM budgets b JOIN transaction_categories c ON c.id = b.category_id
             WHERE b.household_id = ? AND c.name = ? AND b.budget_month = ?'
        );
        $stmt->execute([$householdId, $category, $month]);
        return (float) $stmt->fetchColumn();
    }

    // Used by the cart when no grocery limit is saved: 30% of the income after savings.
    public function getGroceryBudget($householdId) {
        $available = max(0, $this->getTotalIncome($householdId) - $this->getSavings($householdId));
        return round($available * 0.30, 2) ?: 150.00;
    }

    // ===================== NEW MONTH =====================

    // The first visit in a new month copies the last month's limits and due dates, all unpaid, and adds each loan's payment.
    public function startMonth($householdId) {
        $last = $this->db->prepare('SELECT MAX(budget_month) FROM budgets WHERE household_id = ?');
        $last->execute([$householdId]);
        if ($last->fetchColumn() >= self::month()) return;

        $this->db->beginTransaction();
        try {
            // Locks the household, so two pages opened together cannot copy twice.
            $this->db->prepare('SELECT id FROM households WHERE id = ? FOR UPDATE')->execute([$householdId]);
            $last->execute([$householdId]);
            $from = $last->fetchColumn();
            if ($from < self::month()) {
                $this->db->prepare(
                    "INSERT INTO budgets (household_id, user_id, category_id, category, custom_name, amount, penalty_rate, budget_month, due_date)
                     SELECT household_id, user_id, category_id, category, custom_name, amount, penalty_rate, ?,
                            LEAST(DATE_ADD(?, INTERVAL DAY(due_date) - 1 DAY), LAST_DAY(?))
                     FROM budgets WHERE household_id = ? AND budget_month = ? AND loan_id IS NULL AND amount > 0"
                )->execute([self::month(), self::month(), self::month(), $householdId, $from]);

                $head = $this->db->prepare("SELECT id FROM users WHERE household_id = ? AND household_role = 'head'");
                $head->execute([$householdId]);
                $owner = [$householdId, $head->fetchColumn() ?: null, array_column($this->getCategories(), 'id', 'name')['Loan'] ?? null, 'Loan'];
                foreach ($owner[2] ? $this->getLoans($householdId) : [] as $loan) {
                    if ($loan['budget_id']) continue;
                    $this->saveRow(null, [$loan['amount'], $loan['due_date'], $loan['penalty_rate'], $loan['loan_id']], $owner);
                    $this->nameLoanRow($loan);
                }
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            error_log('New month: ' . $e->getMessage());
        }
    }

    // ===================== SAVE =====================

    // Saves only the incomes. Returns true when the total changed, which puts the variable limits back to 0.
    public function saveIncomes($householdId, $incomes) {
        $before = $this->getTotalIncome($householdId);
        $this->db->beginTransaction();
        try {
            foreach (is_array($incomes) ? $incomes : [] as $personId => $amount) {
                $amount = is_numeric($amount) ? min(99999999.99, max(0, round((float) $amount, 2))) : 0;
                $this->incomes->updateIncome((int) $personId, $householdId, $amount);
            }
            $changed = abs($this->getTotalIncome($householdId) - $before) >= 0.01;
            if ($changed) {
                $this->db->prepare(
                    "UPDATE budgets b JOIN transaction_categories c ON c.id = b.category_id SET b.amount = 0
                     WHERE b.household_id = ? AND b.budget_month = ? AND c.name NOT IN ('Rent', 'Tuition', 'Loan')"
                )->execute([$householdId, self::month()]);
            }
            $this->db->commit();
            return $changed;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    // How much the expenses and savings go over the total income (0 when they fit). Counts the same cards as the page.
    public function getOverPlanned($householdId) {
        $rows    = array_filter($this->getRows($householdId), fn($row) => $row['name'] !== 'Loan');
        $cards   = [...array_values($rows), ...array_values($this->getLoans($householdId)), ...array_values($this->getExtras($householdId))];
        $planned = array_sum(array_column($cards, 'amount')) + $this->getSavings($householdId);
        return max(0, round($planned - $this->getTotalIncome($householdId), 2));
    }

    // Saves one part of the budgets page: fixed expenses with the loan, or variable expenses with savings.
    public function save($userId, $householdId, array $form, $fixed) {
        $list   = fn($key) => is_array($form[$key] ?? null) ? $form[$key] : [];
        $number = fn($value) => is_numeric($value) ? min(99999999.99, max(0, round((float) $value, 2))) : 0.0;
        $limits = $list('limit');
        $dates  = array_map(fn($d) => is_string($d) && date_create_from_format('!Y-m-d', $d) && $d <= self::monthEnd() ? $d : null, $list('due'));

        $this->db->beginTransaction();
        try {
            foreach ($this->getRows($householdId) as $id => $row) {
                if ($row['name'] === 'Loan') $loanCategory = $id;
                if ((bool) $row['fixed'] !== $fixed || $row['name'] === 'Loan') continue;
                if ($row['fixed'] && $row['is_paid']) continue; // already paid this month
                $amount = $number($limits[$id] ?? $row['amount']);
                $values = [$amount, $dates[$id] ?? null, 0, null];
                if ($row['budget_id'] || $amount > 0) $this->saveRow($row['budget_id'], $values, [$householdId, $userId, $id, $row['name']]);
            }
            foreach ($fixed ? $this->getExtras($householdId) : [] as $id => $row) {
                if ($row['is_paid'] || !isset($limits[$id])) continue;
                $this->db->prepare('UPDATE budgets SET amount = ?, due_date = ? WHERE id = ?')->execute([$number($limits[$id]), $dates[$id] ?? null, $row['budget_id']]);
            }
            if ($fixed && isset($loanCategory)) $this->saveLoans([$householdId, $userId, $loanCategory, 'Loan'], $list('loan'), $dates, $number);
            if (!$fixed) $this->setSavings($householdId, $number($form['savings'] ?? 0));
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // Changes this month's row, or adds one. $values = amount, due date, late fee %, loan. $owner = household, user, category id and name.
    private function saveRow($budgetId, array $values, array $owner) {
        if ($budgetId) {
            $this->db->prepare('UPDATE budgets SET amount = ?, due_date = ?, penalty_rate = ?, loan_id = ?, penalty_applied = 0 WHERE id = ?')
                ->execute([...$values, $budgetId]);
        } else {
            $this->db->prepare(
                'INSERT INTO budgets (amount, due_date, penalty_rate, loan_id, household_id, user_id, category_id, category, budget_month)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([...$values, ...$owner, self::month()]);
        }
    }

    // Saves every loan on the page, then the new one if it was filled in.
    private function saveLoans(array $owner, array $forms, array $dates, callable $number) {
        $householdId = $owner[0];
        foreach ($this->getLoans($householdId) + ['new' => null] as $key => $loan) {
            if (!is_array($forms[$key] ?? null) || ($loan && $loan['status'] !== 'active')) continue;
            $due    = $dates[$key] ?? null;
            $loanId = $this->loans->save($householdId, $loan, $forms[$key], $due);
            if (!$loanId) continue;

            $saved = $this->getLoans($householdId)['loan' . $loanId];
            if (!$saved['is_paid']) {
                $this->saveRow($saved['budget_id'], [LoanModel::installment($saved), $due, min(100, $number($forms[$key]['late_fee'] ?? 0)), $loanId], $owner);
            }
            $this->nameLoanRow($saved);
        }
    }

    // The loan's name shows on Add Expense, in reminders and in the history.
    private function nameLoanRow(array $loan) {
        $this->db->prepare('UPDATE budgets SET custom_name = ? WHERE loan_id = ? AND budget_month = ?')->execute([$loan['name'], $loan['loan_id'], self::month()]);
    }

    private function setSavings($householdId, $amount) {
        $stmt = $this->db->prepare("SELECT id FROM savings_goals WHERE household_id = ? AND name = 'Monthly Savings Goal'");
        $stmt->execute([$householdId]);
        $id = $stmt->fetchColumn();
        $this->db->prepare($id
            ? 'UPDATE savings_goals SET target_amount = ? WHERE id = ?'
            : "INSERT INTO savings_goals (target_amount, household_id, name) VALUES (?, ?, 'Monthly Savings Goal')"
        )->execute([$amount, $id ?: $householdId]);
    }

    // ===================== PAY (Add Expense page) =====================

    // Unpaid rent, tuition and loan for this month. The amount includes the late fee.
    public function getPendingFixedBudgets($householdId) {
        $stmt = $this->db->prepare(
            "SELECT b.id, b.custom_name, b.amount, b.due_date, b.penalty_rate, b.penalty_applied, b.loan_id, b.category_id, c.name AS category_name
             FROM budgets b JOIN transaction_categories c ON c.id = b.category_id
             WHERE b.household_id = ? AND b.budget_month = ? AND b.is_paid = 0 AND b.amount > 0
               AND c.name IN ('Rent', 'Tuition', 'Loan')
             ORDER BY b.due_date, b.id"
        );
        $stmt->execute([$householdId, self::month()]);
        return array_map(function ($row) {
            $row['fee']    = self::lateFee($row);
            $row['amount'] = round($row['amount'] + $row['fee'], 2);
            return $row;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    // Marks one bill as paid and records it in transactions. Only the head can pay loans.
    public function markBudgetAsPaid($budgetId, $userId, $householdId, $allowLoans = false) {
        $this->db->beginTransaction();
        try {
            // Locks the row, so a double click cannot pay twice.
            $this->db->prepare('SELECT id FROM budgets WHERE id = ? AND household_id = ? FOR UPDATE')->execute([$budgetId, $householdId]);
            $bill = array_column($this->getPendingFixedBudgets($householdId), null, 'id')[$budgetId] ?? null;
            if (!$bill || ($bill['category_name'] === 'Loan' && !$allowLoans)) {
                $this->db->rollBack();
                return false;
            }
            if ($bill['loan_id']) $this->loans->pay($bill['loan_id'], $bill['amount'] - $bill['fee']);
            (new ExpenseModel($this->db))->recordExpense($userId, $householdId, $bill['category_id'], $bill['amount'], self::today(),
                ($bill['custom_name'] ?: $bill['category_name']) . ' payment', $bill['loan_id']);
            $this->db->prepare('UPDATE budgets SET is_paid = 1, penalty_amount = ?, penalty_applied = ? WHERE id = ?')
                ->execute([$bill['fee'], (int) ($bill['fee'] > 0), $budgetId]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function markAllBudgetsAsPaid($userId, $householdId, $allowLoans = false) {
        $count = 0;
        foreach ($this->getPendingFixedBudgets($householdId) as $bill) {
            $count += (int) $this->markBudgetAsPaid($bill['id'], $userId, $householdId, $allowLoans);
        }
        return $count;
    }

    // Records one utility bill with the amount on the bill.
    public function payUtility($userId, $householdId, $bill, $amount) {
        $amount = is_numeric($amount) ? round((float) $amount, 2) : 0;
        if ($amount <= 0 || $amount > 99999999 || !in_array($bill, self::UTILITY_BILLS, true)) return false;
        $categoryId = array_column($this->getCategories(), 'id', 'name')[self::UTILITY] ?? null;
        if (!$categoryId) return false;
        return (new ExpenseModel($this->db))->recordExpense($userId, $householdId, $categoryId, $amount, self::today(), $bill . ' bill payment');
    }

    // Every past payment for rent, tuition, loans and utility bills, newest first, as [category_id or 'loan5' => payments].
    public function getHistory($householdId) {
        $stmt = $this->db->prepare(
            "SELECT t.category_id, t.loan_id, t.transaction_date, t.amount, t.description, u.name AS person
             FROM transactions t
             JOIN transaction_categories c ON c.id = t.category_id
             LEFT JOIN users u ON u.id = t.user_id
             WHERE t.household_id = ? AND t.type = 'expense' AND c.name IN ('Rent', 'Tuition', 'Loan', ?)
             ORDER BY t.transaction_date DESC, t.id DESC"
        );
        $stmt->execute([$householdId, self::UTILITY]);
        $history = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $payment) {
            $history[$payment['loan_id'] ? 'loan' . $payment['loan_id'] : $payment['category_id']][] = $payment;
        }
        return $history;
    }

    // Editing or deleting a rent or tuition payment makes the bill unpaid again when the rest no longer covers it.
    public function unmarkIfNotCovered($householdId, $categoryId, $date) {
        $this->db->prepare(
            "UPDATE budgets b JOIN transaction_categories c ON c.id = b.category_id SET b.is_paid = 0, b.penalty_applied = 0, b.penalty_amount = NULL
             WHERE b.household_id = ? AND b.category_id = ? AND b.budget_month = ? AND b.is_paid = 1 AND c.name IN ('Rent', 'Tuition')
               AND b.amount > (SELECT COALESCE(SUM(t.amount), 0) FROM transactions t WHERE t.household_id = b.household_id
                   AND t.category_id = b.category_id AND t.type = 'expense'
                   AND t.transaction_date BETWEEN b.budget_month AND LAST_DAY(b.budget_month))"
        )->execute([$householdId, $categoryId, date('Y-m-01', strtotime($date))]);
    }

    // Rent or tuition typed in as a normal expense also counts as paid once it covers the limit.
    public function markPaidIfCovered($householdId, $categoryId, $date) {
        $this->db->prepare(
            "UPDATE budgets b JOIN transaction_categories c ON c.id = b.category_id SET b.is_paid = 1
             WHERE b.household_id = :h AND b.category_id = :c AND b.budget_month = :m AND b.amount > 0 AND c.name IN ('Rent', 'Tuition')
               AND b.amount <= (SELECT SUM(t.amount) FROM transactions t WHERE t.household_id = b.household_id
                   AND t.category_id = b.category_id AND t.type = 'expense'
                   AND t.transaction_date BETWEEN b.budget_month AND LAST_DAY(b.budget_month))"
        )->execute([':h' => $householdId, ':c' => $categoryId, ':m' => date('Y-m-01', strtotime($date))]);
    }
}
