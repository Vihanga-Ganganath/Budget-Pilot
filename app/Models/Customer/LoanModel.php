<?php
/**
 * LoanModel - reducing balance loan, the way banks calculate it.
 * loans.interest_rate is the yearly rate, so the monthly rate is yearly / 12 / 100.
 */
class LoanModel {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    // EMI = P x r / (1 - (1 + r)^-n)
    public static function emi($principal, $yearlyRate, $months) {
        $r = $yearlyRate / 1200;
        return round($r == 0 ? $principal / $months : $principal * $r / (1 - (1 + $r) ** -$months), 2);
    }

    // The next installment. The last one clears whatever is left.
    public static function installment(array $loan) {
        $emi = self::emi($loan['principal_amount'], $loan['interest_rate'], $loan['duration_months']);
        $toClear = round($loan['remaining_balance'] * (1 + $loan['interest_rate'] / 1200), 2);
        return $loan['paid_count'] + 1 >= $loan['duration_months'] ? $toClear : min($emi, $toClear);
    }

    // Active loans, and any paid this month, with this month's budget row. The first due date sets the day of the month.
    public function getAll($householdId, $month) {
        $stmt = $this->db->prepare(
            "SELECT l.*, (SELECT COUNT(*) FROM transactions t WHERE t.loan_id = l.id AND t.type = 'expense') AS paid_count,
                    b.id AS budget_id, b.amount, b.due_date, b.penalty_applied, COALESCE(b.is_paid, 0) AS is_paid,
                    COALESCE(b.penalty_rate, (SELECT p.penalty_rate FROM budgets p WHERE p.loan_id = l.id ORDER BY p.budget_month DESC LIMIT 1), 0) AS penalty_rate
             FROM loans l LEFT JOIN budgets b ON b.loan_id = l.id AND b.budget_month = ?
             WHERE l.household_id = ? AND (l.status = 'active' OR b.is_paid = 1) ORDER BY l.id"
        );
        $stmt->execute([$month, $householdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Saves one loan and returns its id, or null when it was closed, removed or left empty.
    // The terms stay fixed after the first payment, so the balance is always right.
    public function save($householdId, ?array $loan, array $form, $dueDate) {
        $name = is_string($form['name'] ?? null) ? mb_substr(trim($form['name']), 0, 100) : '';
        $name = $name ?: 'Loan';
        if ($loan && $loan['paid_count'] > 0) {
            if (empty($form['closed'])) {
                $this->db->prepare('UPDATE loans SET loan_name = ? WHERE id = ?')->execute([$name, $loan['loan_id']]);
                return $loan['loan_id'];
            }
            $this->db->prepare('DELETE FROM budgets WHERE loan_id = ? AND is_paid = 0')->execute([$loan['loan_id']]);
            $this->db->prepare("UPDATE loans SET status = 'paid_off', remaining_balance = 0 WHERE id = ?")->execute([$loan['loan_id']]);
            return null;
        }

        $principal = round((float) ($form['principal'] ?? 0), 2);
        $rate      = round((float) ($form['rate'] ?? 0), 2);
        $months    = (int) ($form['months'] ?? 0);
        if ($principal <= 0) {
            if ($loan) {
                $this->db->prepare('DELETE FROM budgets WHERE loan_id = ?')->execute([$loan['loan_id']]);
                $this->db->prepare('DELETE FROM loans WHERE id = ?')->execute([$loan['loan_id']]);
            }
            return null;
        }
        if ($principal > 99999999 || $rate < 0 || $rate > 100 || $months < 1 || $months > 600 || !$dueDate) {
            throw new DomainException("$name: enter the loan amount, yearly interest (0 to 100%), months (1 to 600) and due date.");
        }

        $values = [$name, $principal, $rate, $months, $principal, $dueDate];
        if ($loan) {
            $this->db->prepare(
                'UPDATE loans SET loan_name = ?, principal_amount = ?, interest_rate = ?, duration_months = ?, remaining_balance = ?, start_date = ? WHERE id = ?'
            )->execute([...$values, $loan['loan_id']]);
            return $loan['loan_id'];
        }
        $this->db->prepare(
            'INSERT INTO loans (loan_name, principal_amount, interest_rate, duration_months, remaining_balance, start_date, household_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([...$values, $householdId]);
        return (int) $this->db->lastInsertId();
    }

    // Interest is taken first. The rest of the installment reduces the balance.
    public function pay($loanId, $amount) {
        $stmt = $this->db->prepare('SELECT remaining_balance, interest_rate FROM loans WHERE id = ? FOR UPDATE');
        $stmt->execute([$loanId]);
        $loan = $stmt->fetch(PDO::FETCH_ASSOC);
        $interest = round($loan['remaining_balance'] * $loan['interest_rate'] / 1200, 2);
        $balance  = max(0, round($loan['remaining_balance'] + $interest - $amount, 2));
        $this->db->prepare('UPDATE loans SET remaining_balance = ?, status = ? WHERE id = ?')
            ->execute([$balance, $balance > 0 ? 'active' : 'paid_off', $loanId]);
    }
}
