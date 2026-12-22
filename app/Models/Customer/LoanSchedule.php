<?php
// The form and schedule use monthly percent. Existing loans.interest_rate
// stores nominal annual percent, so 12 in the database means 1% per month.
final class LoanSchedule {
    public static function estimate(array $loan): array {
        $annual = $loan['interest_rate'] ?? null;
        $monthly = is_numeric($annual) && $annual >= 0 ? (float)$annual / 12 : null;
        $result = ['emi' => null, 'payoff_date' => null, 'remaining_balance' => null, 'monthly_rate' => $monthly];
        $balance = $loan['remaining_balance'] ?? null;
        if (is_numeric($balance) && $balance >= 0) $result['remaining_balance'] = (float)$balance;
        $months = (int)($loan['duration_months'] ?? 0);
        if ($months < 1 || $months > 1200) return $result;

        // Clamp to the last valid day, e.g. January 31 + one month = February 28/29.
        foreach (['start_date', 'due_date'] as $field) {
            $date = $loan[$field] ?? '';
            if (!$date || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) continue;
            $end = (new DateTimeImmutable($date))->modify('first day of this month')->modify("+$months months");
            $result['payoff_date'] = $end->format('Y-m-') . sprintf('%02d', min((int)$parts[3], (int)$end->format('t')));
            break;
        }
        $principal = $loan['principal_amount'] ?? null;
        if (!is_numeric($principal) || $principal <= 0 || $monthly === null) return $result;
        $i = $monthly / 100;
        $emi = $i == 0 ? $principal / $months : $principal * $i / (1 - (1 + $i) ** (-$months));
        $result['emi'] = round($emi, 2);
        return $result;
    }

    // Older budgets stored only a fee-inclusive amount. Strip that one-time
    // charge before replacing it, including rows predating penalty_amount.
    public static function budgetBase(array $budget): float {
        $amount = (float)($budget['amount'] ?? 0);
        if (empty($budget['penalty_applied'])) return $amount;
        $rate = max(0, (float)($budget['penalty_rate'] ?? 0));
        $previous = $budget['penalty_amount'] ?? round($amount * $rate / (100 + $rate), 2);
        return max(0, round($amount - $previous, 2));
    }

    // XAMPP's PHP timezone may differ from the Sri Lankan billing day.
    public static function today(): string {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    }

    public static function overdueDays(array $budget): int {
        $due = $budget['due_date'] ?? '';
        if (!empty($budget['is_paid']) || !$due) return 0;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $due, new DateTimeZone('Asia/Colombo'));
        if (!$date || $date->format('Y-m-d') !== $due || $due === '0000-00-00') return 0;
        // Calendar dates, not elapsed 24-hour periods. The due date itself is free.
        return max(0, (int)$date->diff(new DateTimeImmutable(self::today(), $date->getTimezone()))->format('%r%a'));
    }

    // One flat fee per overdue installment. Days determine eligibility only.
    // The base excludes prior fees and already includes this month's interest.
    public static function payable(array $budget, float $base): array {
        $days = self::overdueDays($budget);
        $rate = max(0, (float)($budget['penalty_rate'] ?? 0));
        $fee = $days > 0 ? round($base * $rate / 100, 2) : 0.0;
        return ['base' => $base, 'days' => $days, 'fee' => $fee, 'total' => round($base + $fee, 2)];
    }

    // Use the same calculation for the card, daily refresh and expense shortcuts.
    public static function forBudget(array $row): ?array {
        if (!empty($row['is_paid'])) return null;
        if (empty($row['loan_id'])) {
            $base = self::budgetBase($row);
            return $base > 0 ? self::payable($row, $base) : null;
        }
        $row['duration_months'] = $row['loan_term'] ?? $row['duration_months'] ?? null;
        return self::installment($row, $row);
    }

    public static function installment(array $loan, array $budget): ?array {
        $estimate = self::estimate($loan);
        $balance = $estimate['remaining_balance'];
        if (!$estimate['emi'] || !$balance || !empty($budget['is_paid']) || ($loan['status'] ?? '') !== 'active') return null;
        $interest = round($balance * $estimate['monthly_rate'] / 100, 2);
        $principal = min($balance, round($estimate['emi'] - $interest, 2));
        // Clear residual cents at the end of the contractual term.
        if ((int)($loan['payment_count'] ?? 0) + 1 >= (int)$loan['duration_months']) $principal = $balance;
        if ($principal <= 0) return null;
        return self::payable($budget, round($principal + $interest, 2))
            + ['principal' => $principal, 'interest' => $interest];
    }
}
