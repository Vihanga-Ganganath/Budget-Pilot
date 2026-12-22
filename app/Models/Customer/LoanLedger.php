<?php
require_once APPROOT . '/Models/Customer/LoanSchedule.php';
require_once APPROOT . '/Models/Customer/ExpenseModel.php';

final class LoanLedger {
    private $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    private function query(string $sql, array $args): PDOStatement {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    public function available(int $household): array {
        return $this->query("SELECT id, loan_name, remaining_balance FROM loans l
            WHERE household_id = ? AND status = 'active' AND remaining_balance > 0
            AND NOT EXISTS (SELECT 1 FROM budgets b WHERE b.loan_id = l.id AND b.budget_month = ?)
            ORDER BY loan_name, id", [$household, date('Y-m-01')])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function history(int $user, int $household, int $loanId): ?array {
        // One statement keeps the balance and payment list on the same snapshot.
        $rows = $this->query("SELECT l.remaining_balance, p.id, p.paid_at, p.amount_paid,
                p.principal_portion, p.interest_portion, p.penalty_paid, p.note
            FROM loans l JOIN users u ON u.household_id = l.household_id
            LEFT JOIN loan_payments p ON p.loan_id = l.id
            WHERE l.id = ? AND l.household_id = ? AND u.id = ? AND u.role = 'customer'
            ORDER BY p.id DESC", [$loanId, $household, $user])->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return null;
        $balance = (float)$rows[0]['remaining_balance'];
        $history = ['remaining_principal' => $balance, 'total_paid' => 0, 'payments' => []];
        foreach ($rows as $row) {
            if (!$row['id']) continue;
            unset($row['remaining_balance']);
            $row['balance_after'] = $balance;
            $balance = round($balance + $row['principal_portion'], 2);
            $history['total_paid'] = round($history['total_paid'] + $row['amount_paid'], 2);
            $history['payments'][] = $row;
        }
        return $history;
    }

    public function save(int $user, int $household, int $budgetId, array $input, bool $setup = false): int {
        $this->db->beginTransaction();
        try {
            $budget = $this->query("SELECT b.* FROM budgets b
                JOIN users u ON u.household_id = b.household_id
                JOIN transaction_categories c ON c.id = b.category_id
                WHERE b.id = ? AND b.household_id = ? AND u.id = ? AND u.role = 'customer'
                AND u.household_role = 'head' AND LOWER(TRIM(c.name)) = 'loan'
                AND b.budget_month = ? FOR UPDATE",
                [$budgetId, $household, $user, date('Y-m-01')])->fetch(PDO::FETCH_ASSOC);
            if (!$budget || $budget['is_paid']) throw new DomainException('This installment is unavailable or already paid.');
            if ($setup) {
                $id = $this->link($budget, $input);
            } else {
                $id = (int)$budget['loan_id'];
                if (!$id || (string)$id !== ($input['loan_id'] ?? '')) throw new DomainException('Check the selected loan.');
                $this->pay($budget, $user, $input);
            }
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function link(array $budget, array $input): int {
        if ($budget['loan_id']) throw new DomainException('This card already has a loan.');
        $household = $budget['household_id'];
        $id = $input['loan_id'] ?? '';
        if ($id !== '') {
            $loan = $this->query("SELECT id, duration_months FROM loans WHERE id = ? AND household_id = ?
                AND status = 'active' AND remaining_balance > 0 FOR UPDATE", [$id, $household])->fetch(PDO::FETCH_ASSOC);
            if (!$loan || (string)$loan['id'] !== $id) throw new DomainException('Select an active household loan.');
            $months = $loan['duration_months'];
        } else {
            $principal = $input['principal_amount'] ?? '';
            // Preserve the explicit annual_rate contract for older clients only.
            $monthlyInput = isset($input['monthly_rate']);
            $rate = $input['monthly_rate'] ?? $input['annual_rate'] ?? '';
            $months = $input['term_months'] ?? '';
            $date = ($input['start_date'] ?? '') ?: $budget['due_date'];
            if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $principal) || $principal <= 0
                || !preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $rate)
                || ($monthlyInput && ($rate > 83.33 || isset($input['annual_rate'])))
                || !preg_match('/^[1-9]\d{0,3}$/D', $months) || $months > 1200
                || !$date || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || $parts[1] < 1000 || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
                throw new DomainException('Enter a positive principal, valid interest rate, term and start or due date.');
            }
            // DECIMAL(5,2) holds up to 999.99 nominal annual percent.
            $annualRate = $monthlyInput ? round((float)$rate * 12, 2) : (float)$rate;
            $this->query("INSERT INTO loans (household_id, loan_name, principal_amount, interest_rate,
                duration_months, remaining_balance, start_date) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$household, $budget['custom_name'] ?: 'Loan', $principal, $annualRate, $months, $principal, $date]);
            $id = $this->db->lastInsertId();
        }
        $this->query('UPDATE budgets SET loan_id = ?, duration_months = ? WHERE id = ?', [$id, $months, $budget['id']]);
        return (int)$id;
    }

    private function pay(array $budget, int $user, array $input): void {
        $id = $budget['loan_id'];
        $loan = $this->query("SELECT * FROM loans WHERE id = ? AND household_id = ? FOR UPDATE",
            [$id, $budget['household_id']])->fetch(PDO::FETCH_ASSOC);
        if (!$loan) throw new DomainException('Loan unavailable.');
        $loan['payment_count'] = $this->query('SELECT COUNT(*) FROM loan_payments WHERE loan_id = ?', [$id])->fetchColumn();
        $part = LoanSchedule::installment($loan, $budget);
        $amount = $input['amount_paid'] ?? '';
        $note = trim($input['note'] ?? '');
        if (!$part || !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $amount)
            || (float)$amount !== $part['total'] || !preg_match('/^.{0,255}$/usD', $note)) {
            throw new DomainException('Check the scheduled amount and note, or reload the budget.');
        }
        $balance = max(0, round($loan['remaining_balance'] - $part['principal'], 2));
        $this->query("INSERT INTO loan_payments (loan_id, user_id, amount_paid, principal_portion,
            interest_portion, penalty_paid, note) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$id, $user, $part['total'], $part['principal'], $part['interest'], $part['fee'], $note === '' ? null : $note]);
        $this->query('UPDATE loans SET remaining_balance = ?, status = ? WHERE id = ?',
            [$balance, $balance > 0 ? 'active' : 'paid_off', $id]);
        // Replace the old fee snapshot, including any historical daily charge.
        $this->query('UPDATE budgets SET is_paid = 1, amount = ?, penalty_amount = ?,
            penalty_applied = ? WHERE id = ?', [round(LoanSchedule::budgetBase($budget) + $part['fee'], 2),
            $part['fee'], (int)($part['fee'] > 0), $budget['id']]);
        $description = 'Loan payment: ' . $loan['loan_name'];
        (new ExpenseModel($this->db))->recordCategorizedExpense($user, $budget['household_id'],
            $budget['category_id'], 'Loan', $part['total'], LoanSchedule::today(), $description,
            $budget['custom_name'], $description, $id);
    }
}
