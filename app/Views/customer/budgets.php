<?php $pageCss = ['customer/addExpense', 'customer/dashboard']; require APPROOT . '/Views/shared/header.php'; ?>
<?php
$ro     = $data['is_head'] ? '' : 'disabled'; // family members can only look
$rows   = $data['rows'];
$loans  = $data['loans'];
$link   = 'style="margin:12px 0;cursor:pointer;font-weight:600;color:var(--color-primary)"';

// A "History" list that opens when clicked.
$historyList = function ($title, $payments) use ($link) { ?>
    <details>
        <summary <?= $link ?>><?= $title ?> (<?= count($payments) ?>)</summary>
        <?php if (!$payments): ?><p class="dashboard-empty-msg">No payments yet.</p><?php endif; ?>
        <div class="dashboard-tx-list">
            <?php foreach ($payments as $p): ?>
                <div class="dashboard-tx-row">
                    <div>
                        <strong class="spending-cat-name"><?= date('M j, Y', strtotime($p['transaction_date'])) ?></strong>
                        <small class="dashboard-tx-sub"><?= htmlspecialchars($p['description'] ?: 'Payment') ?> &bull; <?= htmlspecialchars($p['person'] ?? 'Unknown') ?></small>
                    </div>
                    <strong class="dashboard-tx-amount"><?= formatMoney($p['amount']) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </details>
<?php };

// One card style for every fixed and variable expense.
$card = function ($row) use ($ro, $data, $link, $historyList) {
    $id     = $row['id'];
    $isLoan = isset($row['loan_id']);
    $paid   = $row['is_paid'] && $row['fixed'];
    $isUtility = $row['name'] === BudgetModel::UTILITY;
    $canPay    = $isLoan || ($row['category'] ?? '') === 'Loan' ? CustomerSession::isHead() : CustomerSession::canSpend(); // only the head pays loans
    ?>
    <div class="pending-item-card"><div>
        <div class="pending-item-top">
            <strong class="pending-item-name"><?= htmlspecialchars($row['name']) ?></strong>
            <span class="pending-item-meta">
                <?php if ($row['overdue']): ?><span class="overdue-tag">Overdue</span>
                <?php elseif ($paid): ?><strong class="dashboard-rem-val is-ok">Paid</strong><?php endif; ?>
            </span>
        </div>
        <label class="expense-label" for="limit<?= $id ?>"><?= $isLoan ? 'Monthly payment' : 'Monthly limit' ?> (<?= CURRENCY_CODE ?>)</label>
        <input type="number" id="limit<?= $id ?>" name="limit[<?= $id ?>]" min="0" max="99999999" step="0.01" value="<?= (float) $row['amount'] ?>"
               data-group="<?= $row['fixed'] ? 'fixed' : 'variable' ?>" data-id="<?= $id ?>" data-name="<?= htmlspecialchars($row['name']) ?>"
               class="expense-field" <?= $isLoan || $paid ? 'readonly' : '' ?> <?= $ro ?>>
        <?php if ($row['fixed'] || $row['name'] === BudgetModel::UTILITY): ?>
            <label class="expense-label" for="due<?= $id ?>">Due date</label>
            <input type="date" id="due<?= $id ?>" name="due[<?= $id ?>]" max="<?= BudgetModel::monthEnd() ?>" value="<?= htmlspecialchars($row['due_date'] ?? '') ?>"
                   class="expense-field" <?= $paid ? 'readonly' : '' ?> <?= $ro ?>>
        <?php endif; ?>
        <?php if ($row['fee'] > 0): ?>
            <p class="pending-item-meta">Late fee: <?= formatMoney($row['fee']) ?>. Total to pay: <strong><?= formatMoney($row['amount'] + $row['fee']) ?></strong></p>
        <?php endif; ?>

        <?php if ($canPay && $row['fixed'] && !$paid && $row['budget_id'] && $row['amount'] > 0): ?>
            <button type="submit" form="payForm" name="budget_id" value="<?= $row['budget_id'] ?>" class="pending-pay-btn">Paid it (<?= formatMoney($row['amount'] + $row['fee']) ?>)</button>
        <?php elseif ($canPay && $isUtility): ?>
            <details>
                <summary <?= $link ?>>Pay a bill</summary>
                <label class="expense-label" for="bill">Bill</label>
                <select id="bill" name="bill" form="billForm" class="expense-field expense-field-select">
                    <?php foreach (BudgetModel::UTILITY_BILLS as $bill): ?><option><?= $bill ?></option><?php endforeach; ?>
                </select>
                <label class="expense-label" for="billAmount">Amount on the bill (<?= CURRENCY_CODE ?>)</label>
                <input type="number" id="billAmount" name="amount" form="billForm" min="0.01" max="99999999" step="0.01" required class="expense-field">
                <button type="submit" form="billForm" class="pending-pay-btn">Paid it</button>
            </details>
        <?php endif; ?>

        <?php if (($row['fixed'] && !isset($row['extra'])) || $isUtility) $historyList('History', $data['history'][$id] ?? []); ?>
    </div></div>
<?php };

// One loan with its calculator. $loan is null for the "Add a loan" form.
$calculator = function ($loan) use ($ro, $data, $loans, $link) {
    $key    = $loan['id'] ?? 'new';
    $locked = $loan && $loan['paid_count'] > 0; // the terms are fixed after the first payment
    $field  = function ($name, $label, $value, $attrs, $readonly = false) use ($key, $ro) { ?>
        <label class="expense-label" for="<?= $key . $name ?>"><?= $label ?></label>
        <input id="<?= $key . $name ?>" name="loan[<?= $key ?>][<?= $name ?>]" value="<?= htmlspecialchars((string) $value) ?>" class="expense-field"
               <?= $attrs ?> <?= $readonly ? 'readonly' : '' ?> <?= $ro ?>>
    <?php };
    ?>
    <details data-loan data-due="due<?= $key ?>" data-installment="limit<?= $key ?>" data-balance="<?= $locked ? (float) $loan['remaining_balance'] : '' ?>"
             data-paid-count="<?= $locked ? (int) $loan['paid_count'] : 0 ?>" data-paid="<?= $loan && $loan['is_paid'] ? 1 : '' ?>" <?= count($loans) < 2 && ($loan || !$loans) ? 'open' : '' ?>>
        <summary <?= $link ?>><?= $loan ? htmlspecialchars($loan['name']) : '+ Add a loan' ?></summary>
        <?php if ($locked): ?><p class="pending-fixed-subtitle">The amount, interest and months are fixed because payments have started.</p><?php endif; ?>
        <div class="dash-2">
            <div class="expense-card">
                <?php
                $field('name', 'Loan name', $loan['name'] ?? '', 'type="text" maxlength="100" placeholder="Housing loan"');
                $field('principal', 'Loan amount (' . CURRENCY_CODE . ')', $loan ? (float) $loan['principal_amount'] : '', 'type="number" min="0" max="99999999" step="0.01"', $locked);
                $field('rate', 'Interest per year (%)', $loan ? (float) $loan['interest_rate'] : '', 'type="number" min="0" max="100" step="0.01"', $locked);
                $field('months', 'Months', $loan['duration_months'] ?? '', 'type="number" min="1" max="600" step="1"', $locked);
                $field('late_fee', 'Late fee (% of the monthly payment)', (float) ($loan['penalty_rate'] ?? 0), 'type="number" min="0" max="100" step="0.01"', $loan && $loan['is_paid']);
                ?>
                <?php if (!$loan): ?>
                    <label class="expense-label" for="duenew">First due date (this month)</label>
                    <input type="date" id="duenew" name="due[new]" max="<?= BudgetModel::monthEnd() ?>" class="expense-field">
                    <input type="hidden" id="limitnew" data-group="fixed" value="0">
                <?php elseif ($locked && $data['is_head']): ?>
                    <label><input type="checkbox" name="loan[<?= $key ?>][closed]" value="1"> I have settled this loan early</label>
                <?php endif; ?>
            </div>
            <div class="expense-card">
                <?php foreach (['balance' => 'Balance left', 'payment' => 'Monthly payment', 'interest' => 'Interest still to pay', 'payoff' => 'Payoff date'] as $result => $label): ?>
                    <div class="spending-track-row"><span class="spending-cat-name"><?= $label ?></span><strong data-result="<?= $result ?>">—</strong></div>
                <?php endforeach; ?>
            </div>
        </div>
    </details>
<?php };

// Payments of finished loans, and loan payments that were saved without a loan.
$pastLoans = [];
foreach ($data['history'] as $key => $payments) {
    if (!isset($loans[$key]) && ($payments[0]['loan_id'] || ($rows[$key]['name'] ?? '') === 'Loan')) array_push($pastLoans, ...$payments);
}
?>

<header class="content-header">
    <div class="header-left">
        <h2 class="page-title">Budgets</h2>
        <p class="page-subtitle">Plan for <?= date('F Y') ?></p>
    </div>
</header>

<?php if ($data['flash']): ?><p class="dashboard-flash"><?= htmlspecialchars($data['flash']) ?></p><?php endif; ?>
<?php if ($data['error']): ?><p class="dashboard-rem-val is-over page-subtitle" role="alert"><?= htmlspecialchars($data['error']) ?></p><?php endif; ?>
<?php if (!$data['is_head']): ?><p class="page-subtitle">Only the account holder can change the budget.</p><?php endif; ?>

<!-- The "Paid it" buttons on the cards use these two forms. -->
<form method="post" action="<?= URLROOT ?>/budget/pay" id="payForm"></form>
<form method="post" action="<?= URLROOT ?>/budget/pay" id="billForm"></form>

<form method="post" action="<?= URLROOT ?>/customer/budgets" id="budgetForm"
      data-percentages="<?= htmlspecialchars(json_encode($data['percentages'])) ?>">

    <div class="dash-3">
        <section class="kpi"><h2 class="kpi__label">Total income</h2><strong class="kpi__value" id="totalIncome"></strong></section>
        <section class="kpi"><h2 class="kpi__label">Savings</h2><strong class="kpi__value" id="totalSavings"></strong></section>
        <section class="kpi"><h2 class="kpi__label">Household budget</h2><strong class="kpi__value" id="householdBudget"></strong></section>
    </div>

    <!-- ===== 1. Income ===== -->
    <section class="pending-fixed-card" data-part="income">
        <div class="pending-fixed-header">
            <h3 class="pending-fixed-title">1. Monthly Income</h3>
            <?php if ($data['is_head']): ?>
                <input type="hidden" name="action" id="budgetAction" value="">
                <button type="button" data-save="income" class="pending-pay-all-btn">Save Income</button>
            <?php endif; ?>
        </div>
        <div class="pending-fixed-grid">
            <?php foreach ($data['incomes'] as $p): ?>
                <div class="pending-item-card">
                    <div class="pending-item-top">
                        <strong class="pending-item-name"><?= htmlspecialchars($p['name']) ?></strong>
                        <span class="pending-item-cat"><?= $p['household_role'] === 'head' ? 'Head' : 'Family member' ?></span>
                    </div>
                    <label class="expense-label" for="income<?= $p['id'] ?>">Income (<?= CURRENCY_CODE ?>)</label>
                    <input type="number" id="income<?= $p['id'] ?>" name="income[<?= $p['id'] ?>]" min="0" max="99999999" step="0.01"
                           value="<?= (float) $p['monthly_income'] ?>" data-group="income" class="expense-field" <?= $ro ?>>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- ===== 2. Fixed expenses ===== -->
    <section class="pending-fixed-card" data-part="fixed">
        <div class="pending-fixed-header"><h3 class="pending-fixed-title">2. Fixed Expenses</h3></div>
        <div class="pending-fixed-grid">
            <?php foreach ($rows as $row) if ($row['fixed'] && $row['name'] !== 'Loan') $card($row); ?>
            <?php foreach ($loans + $data['extras'] as $row) $card($row); ?>
        </div>
    </section>

    <!-- ===== Loan calculator ===== -->
    <section class="pending-fixed-card" data-part="fixed">
        <h3 class="pending-fixed-title">Loan Calculator</h3>
        <?php foreach ($loans as $loan) if ($loan['status'] === 'active') $calculator($loan); ?>
        <?php if ($data['is_head']) $calculator(null); ?>
        <?php if ($pastLoans) $historyList('Other loan payments', $pastLoans); ?>
    </section>

    <?php if ($data['is_head']): ?>
        <div class="expense-actions-row" style="margin-bottom:24px"><button type="button" data-save="fixed" class="expense-btn-submit">Save Fixed Expenses</button></div>
    <?php endif; ?>

    <!-- ===== 3. Variable expenses and savings ===== -->
    <section class="pending-fixed-card" data-part="variable">
        <div class="pending-fixed-header">
            <div>
                <h3 class="pending-fixed-title">3. Variable Expenses (budget plan)</h3>
                <p class="pending-fixed-subtitle">
                    Suggest Plan divides what is left after fixed expenses. Based on:
                    <a href="https://www.cbsl.gov.lk/sites/default/files/cbslweb_documents/publications/annual_report/2022/en/13_Box_06.pdf"
                       target="_blank" rel="noopener">Central Bank of Sri Lanka, Annual Report 2022, Box 6</a>.
                </p>
            </div>
            <?php if ($data['is_head']): ?>
                <div class="expense-actions-row">
                    <select id="planSelect" class="rangetoggle__btn" aria-label="Typical spending in">
                        <option value="ncpi">All Sri Lanka (NCPI)</option>
                        <option value="ccpi">Colombo (CCPI)</option>
                    </select>
                    <button type="button" id="suggestBtn" class="pending-pay-all-btn">Suggest Plan</button>
                </div>
            <?php endif; ?>
        </div>
        <div class="pending-fixed-grid">
            <?php foreach ($rows as $row) if (!$row['fixed']) $card($row); ?>
            <div class="pending-item-card"><div>
                <div class="pending-item-top"><strong class="pending-item-name">Savings</strong></div>
                <label class="expense-label" for="savings">Amount to save (<?= CURRENCY_CODE ?>)</label>
                <input type="number" id="savings" name="savings" min="0" max="99999999" step="0.01" value="<?= $data['savings'] ?>" class="expense-field" <?= $ro ?>>
            </div></div>
        </div>
    </section>

    <?php if ($data['is_head']): ?>
        <div class="expense-actions-row"><button type="button" data-save="variable" class="expense-btn-submit">Save Variable Expenses</button></div>
    <?php endif; ?>
</form>

<script src="<?= URLROOT ?>/public/js/customer/budgets.js?v=<?= filemtime(APPROOT . '/../public/js/customer/budgets.js') ?>"></script>
<?php require APPROOT . '/Views/shared/footer.php'; ?>
