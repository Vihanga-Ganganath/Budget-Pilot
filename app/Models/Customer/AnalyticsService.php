<?php
final class AnalyticsService {
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    private function rows(string $sql, array $params): array {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function pageData(int $household, string $period, ?DateTimeImmutable $today = null): array {
        $today = $today ?? new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
        $month = $today->modify('first day of this month');
        $previous = $month->modify('-1 month');
        $tomorrow = $today->modify('+1 day')->format('Y-m-d');
        $options = [
            'daily' => [$today, 'day', 'd M', 7],
            'weekly' => [$today->modify('monday this week'), 'week', 'd M', 6],
            'monthly' => [$month, 'month', 'M Y', 6],
        ];
        if (!isset($options[$period])) $period = 'monthly';
        [$start, $unit, $format, $count] = $options[$period];
        $chart = [];
        for ($i = $count - 1; $i >= 0; $i--) {
            $date = $start->modify("-$i $unit");
            $chart[$date->format('Y-m-d')] = ['label' => $date->format($format), 'income' => 0, 'expense' => 0];
        }
        $bucketStarts = array_reverse(array_keys($chart));
        $from = min(array_key_first($chart), $previous->format('Y-m-d'));
        $current = $month->format('Y-m-d');
        $selected = $start->format('Y-m-d');
        $totals = ['current' => ['income' => 0, 'expense' => 0], 'previous' => ['income' => 0, 'expense' => 0]];
        $categories = $budget = $largest = [];
        $planned = 0;
        if ($household > 0) {
            // Transactions include the checkout and expense mirrors. Never sum both ledgers.
            $flows = $this->rows("SELECT t.transaction_date AS day_key, t.type, t.category_id,
                    COALESCE(c.name, 'Other') AS category, SUM(t.amount) AS amount
                FROM transactions t LEFT JOIN transaction_categories c ON c.id = t.category_id
                    AND (c.household_id IS NULL OR c.household_id = t.household_id)
                WHERE t.household_id = ? AND t.transaction_date >= ? AND t.transaction_date < ?
                    AND t.type IN ('income','expense')
                GROUP BY t.transaction_date, t.type, t.category_id, c.name", [$household, $from, $tomorrow]);

            // Primary income is monthly. A profile is a fallback for this month only.
            $income = $this->rows("SELECT i.year, i.month, SUM(i.amount) AS amount
                FROM incomes i JOIN users u ON u.id = i.user_id
                WHERE u.household_id = ? AND i.year * 100 + i.month BETWEEN CAST(? AS SIGNED) AND CAST(? AS SIGNED)
                GROUP BY i.year, i.month", [$household, (int)str_replace('-', '', substr($from, 0, 7)), (int)$today->format('Ym')]);
            foreach ($income as $row) {
                $flows[] = ['day_key' => sprintf('%04d-%02d-01', $row['year'], $row['month']),
                    'type' => 'income', 'amount' => $row['amount']];
            }
            $fallback = $this->rows("SELECT COALESCE(SUM(p.monthly_income),0) AS amount
                FROM users u JOIN user_profiles p ON p.user_id = u.id WHERE u.household_id = ?
                AND NOT EXISTS (SELECT 1 FROM incomes i WHERE i.user_id = u.id AND i.year = ? AND i.month = ?)",
                [$household, $today->format('Y'), $today->format('n')]);
            $flows[] = ['day_key' => $current, 'type' => 'income', 'amount' => $fallback[0]['amount']];

            $plans = $this->rows("SELECT b.category_id, COALESCE(c.name, MAX(b.category), 'Other') AS category,
                    SUM(b.amount) AS planned
                FROM budgets b LEFT JOIN transaction_categories c ON c.id = b.category_id
                    AND (c.household_id IS NULL OR c.household_id = b.household_id)
                WHERE b.household_id = ? AND b.budget_month >= ? AND b.budget_month < ?
                GROUP BY b.category_id, c.name ORDER BY planned DESC",
                [$household, $current, $month->modify('+1 month')->format('Y-m-d')]);
            foreach ($plans as $row) {
                $budget[$row['category_id']] = $row + ['actual' => 0];
                $planned += $row['planned'];
            }
            foreach ($flows as $row) {
                $day = $row['day_key'];
                $type = $row['type'];
                $amount = (float)$row['amount'];
                foreach ($bucketStarts as $key) {
                    if ($day >= $key) {
                        $chart[$key][$type] += $amount;
                        break;
                    }
                }
                if ($day >= $previous->format('Y-m-d')) {
                    $totals[$day >= $current ? 'current' : 'previous'][$type] += $amount;
                }
                if ($type !== 'expense') continue;
                if ($day >= $selected) {
                    $name = $row['category'];
                    $categories[$name] = ($categories[$name] ?? 0) + $amount;
                }
                if ($day >= $current) {
                    $id = $row['category_id'];
                    $budget[$id] ??= ['category' => $row['category'], 'planned' => 0, 'actual' => 0];
                    $budget[$id]['actual'] += $amount;
                }
            }
            arsort($categories, SORT_NUMERIC);
            $largest = $this->rows("SELECT t.transaction_date, t.description, t.amount, COALESCE(c.name, 'Other') AS category
                FROM transactions t LEFT JOIN transaction_categories c ON c.id = t.category_id
                    AND (c.household_id IS NULL OR c.household_id = t.household_id)
                WHERE t.household_id = ? AND t.type = 'expense' AND t.transaction_date >= ? AND t.transaction_date < ?
                ORDER BY t.amount DESC, t.transaction_date DESC, t.id DESC LIMIT 5", [$household, $selected, $tomorrow]);
        }
        return compact('period','start','today','previous','chart','totals','planned','budget','categories','largest');
    }
}

