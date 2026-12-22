<?php
class BudgetService {
    private const FIXED_CATS = ['rent', 'loan', 'tuition'];
    private $budgetModel;

    public function __construct(BudgetModel $budgetModel) {
        $this->budgetModel = $budgetModel;
    }

    public function pageData($userId, $householdId, $isHead, $useSuggestion, $includeProfileFloor) {
        $month = (int) date('m');
        $year  = (int) date('Y');
        $this->budgetModel->checkEarlyReminders($userId, $month, $year);
        $this->budgetModel->checkOverdueBudgets($userId, $month, $year);

        $categories = $this->budgetModel->getCategories();
        $incomes     = $this->budgetModel->getIncomes($householdId);
        $extras      = $this->budgetModel->getAdditionalIncomes($householdId);
        $totalIncome = $this->budgetModel->getTotalMonthlyIncome($userId, $month, $year);
        if ($includeProfileFloor) {
            $totalIncome = max($totalIncome, array_sum(array_column($incomes, 'monthly_income')) + array_sum(array_column($extras, 'amount')));
        }
        $savings     = (float) ($this->budgetModel->getSavingsGoal($householdId)['target_amount'] ?? 0);
        $available   = max(0, $totalIncome - $savings);

        [$fixedCategories, $variableCategories] = $this->splitCategories($categories);
        $monthlyBudgets = $this->budgetModel->getMonthlyBudgets($householdId, date('Y-m-01'));
        $fixedRows      = $this->buildFixedRows($monthlyBudgets, $fixedCategories, $available);
        $variableRows   = $this->buildVariableRows($monthlyBudgets, $variableCategories, $available, $useSuggestion);

        $totalPercent = array_sum(array_map(fn($c) => (float) ($c['suggested_percent'] ?? 0), $categories));
        $totalPlanned = array_sum(array_column($fixedRows, 'limit')) + array_sum(array_column($variableRows, 'limit'));

        return [
            'is_head'            => $isHead,
            'total_income'       => $totalIncome,
            'savings_goal'       => $savings,
            'available_to_spend' => $available,
            'total_planned'      => $totalPlanned,
            'total_percent'      => $totalPercent,
            'total_spent'        => 0.00,
            'incomes'            => $incomes,
            'extras'             => $extras,
            'fixed_rows'         => $fixedRows,
            'variable_rows'      => $variableRows,
            'fixed_categories'   => $fixedCategories,
        ];
    }

    public function savePlan($userId, $month, $year, array $form) {
        foreach (is_array($form['fixed'] ?? null) ? $form['fixed'] : [] as $item) {
            $catId = (int) ($item['category_id'] ?? 0);
            if ($catId <= 0) continue;
            $this->budgetModel->setOrUpdateBudget(
                $userId, $catId, max(0.0, (float) ($item['limit'] ?? 0)), $month, $year,
                $item['due_date'] ?? null,
                max(0.0, (float) ($item['penalty_rate'] ?? 0)),
                trim($item['custom_name'] ?? ''),
                !empty($item['budget_id']) ? (int) $item['budget_id'] : null,
                !empty($item['duration_months']) ? (int) $item['duration_months'] : null
            );
        }
        foreach (is_array($form['fixed_new'] ?? null) ? $form['fixed_new'] : [] as $item) {
            $catId = (int) ($item['category_id'] ?? 0);
            $amt   = max(0.0, (float) ($item['limit'] ?? 0));
            if ($catId > 0 && $amt > 0) {
                $this->budgetModel->setOrUpdateBudget(
                    $userId, $catId, $amt, $month, $year,
                    $item['due_date'] ?? null,
                    max(0.0, (float) ($item['penalty_rate'] ?? 0)),
                    trim($item['custom_name'] ?? ''),
                    null,
                    !empty($item['duration_months']) ? (int) $item['duration_months'] : null
                );
            }
        }
        $varLimits = $form['variable'] ?? $form['limit'] ?? $form['limits'] ?? [];
        foreach (is_array($varLimits) ? $varLimits : [] as $catId => $amount) {
            if ((int) $catId > 0) {
                $this->budgetModel->setOrUpdateBudget($userId, (int) $catId, max(0.0, (float) $amount), $month, $year);
            }
        }
    }

    private function splitCategories($categories) {
        $fixed = $variable = [];
        foreach ($categories as $c) {
            if (in_array(strtolower(trim($c['name'])), self::FIXED_CATS)) $fixed[$c['id']] = $c;
            else $variable[$c['id']] = $c;
        }
        return [$fixed, $variable];
    }

    private function buildFixedRows($monthlyBudgets, $fixedCategories, $available) {
        $rows = [];
        $coveredBase = [];

        foreach ($monthlyBudgets as $b) {
            $name = $b['category_name'] ?: $b['category'];
            if (!in_array(strtolower(trim($name)), self::FIXED_CATS)) continue;
            $catId = (int) $b['category_id'];
            $rows[] = [
                'budget_id'       => (int) $b['budget_id'],
                'id'              => $catId,
                'category_id'     => $catId,
                'name'            => $name,
                'category_name'   => $name,
                'custom_name'     => $b['custom_name'] ?? '',
                'limit'           => (float) $b['amount'],
                'suggested'       => round($available * (($b['suggested_percent'] ?? 0) / 100), 2),
                'due_date'        => $b['due_date'] ?? '',
                'penalty_rate'    => (float) ($b['penalty_rate'] ?? 0.00),
                'duration_months' => !empty($b['duration_months']) ? (int) $b['duration_months'] : null,
                'penalty_applied' => !empty($b['penalty_applied']),
                'is_paid'         => !empty($b['is_paid']),
                'is_custom'       => !empty($b['custom_name']),
            ];
            if (strtolower(trim($name)) === 'loan') {
                $key = array_key_last($rows);
                $linked = !empty($b['loan_id']);
                if ($linked) $b['duration_months'] = $b['loan_term'];
                $rows[$key]['duration_months'] = $b['duration_months'];
                $estimate = LoanSchedule::estimate($linked ? $b : []);
                $paidOff = $linked && ($b['status'] === 'paid_off' || $estimate['remaining_balance'] === 0.0);
                $due = $paidOff ? null : LoanSchedule::forBudget($b);
                $rows[$key] += $estimate + [
                    'loan_id' => (int)$b['loan_id'],
                    'principal_amount' => $linked && ($b['principal_amount'] ?? 0) > 0 ? (float)$b['principal_amount'] : null,
                    'base_limit' => LoanSchedule::budgetBase($b),
                    'paid_off' => $paidOff,
                    'days_overdue' => $paidOff ? 0 : LoanSchedule::overdueDays($b),
                    'payable' => $due,
                ];
            }
            if (empty($b['custom_name'])) $coveredBase[$catId] = true;
        }

        foreach ($fixedCategories as $catId => $fc) {
            if (isset($coveredBase[$catId])) continue;
            $rows[] = [
                'budget_id'       => 0,
                'id'              => $catId,
                'category_id'     => $catId,
                'name'            => $fc['name'],
                'category_name'   => $fc['name'],
                'custom_name'     => '',
                'limit'           => 0.00,
                'suggested'       => round($available * ((float) $fc['suggested_percent'] / 100), 2),
                'due_date'        => '',
                'penalty_rate'    => 0.00,
                'duration_months' => null,
                'penalty_applied' => false,
                'is_paid'         => false,
                'is_custom'       => false,
            ];
        }
        return $rows;
    }

    private function buildVariableRows($monthlyBudgets, $variableCategories, $available, $useSuggestion) {
        $saved = [];
        foreach ($monthlyBudgets as $b) {
            $name = $b['category_name'] ?: $b['category'];
            if (!in_array(strtolower(trim($name)), self::FIXED_CATS)) $saved[(int) $b['category_id']] = $b;
        }

        $rows = [];
        foreach ($variableCategories as $catId => $vc) {
            $percent   = (float) $vc['suggested_percent'];
            $suggested = round($available * $percent / 100, 2);
            $row       = $saved[$catId] ?? null;
            $rows[]    = [
                'budget_id'   => $row ? (int) $row['budget_id'] : 0,
                'id'          => $catId,
                'category_id' => $catId,
                'name'        => $vc['name'],
                'percent'     => $percent,
                'suggested'   => $suggested,
                'limit'       => (!$useSuggestion && $row) ? (float) $row['amount'] : $suggested,
            ];
        }
        return $rows;
    }
}
