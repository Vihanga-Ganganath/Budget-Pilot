<?php $pageCss = 'customer/dashboard'; require APPROOT . '/Views/shared/header.php'; ?>
<?php
// one colour per category for the pie chart
$colours = ['#16A34A', '#2563EB', '#DB2777', '#D97706', '#7C3AED', '#DC2626', '#0D9488', '#0891B2', '#6B7280'];

// build the pie: each category gets a slice from $start% to $end%
$slices = [];
$gradient = [];
$start  = 0;
$totalExpenses = (float)($data['total_expenses'] ?? 0);
foreach ($data['spending'] as $i => $c) {
    if ($c['total'] <= 0) continue;
    $percent = $totalExpenses > 0 ? ($c['total'] / $totalExpenses * 100) : 0;
    $colour  = $colours[$i % count($colours)];
    $slices[] = ['name' => $c['name'], 'total' => $c['total'], 'percent' => $percent, 'colour' => $colour];
    $gradient[] = $colour . ' ' . $start . '% ' . ($start + $percent) . '%';
    $start += $percent;
}
?>

      <div class="dashboard-header">
        <div>
          <h1 class="page__title" id="greeting">Welcome back, <strong><?php echo htmlspecialchars($userName); ?></strong></h1>
          <p class="page__sub" id="greetingSub">Here is where your money stands this month.</p>
        </div>
      </div>

      <?php if (!empty($data['flash'])): ?>
        <p class="dashboard-flash"><?php echo htmlspecialchars($data['flash']); ?></p>
      <?php endif; ?>

      <!-- ===== 3 numbers ===== -->
      <div class="dash-3">
        <section class="kpi">
          <h2 class="kpi__label">Monthly income</h2>
          <strong class="kpi__value"><?php echo formatMoney($data['total_income'] ?? 0); ?></strong>
        </section>
        <section class="kpi">
          <h2 class="kpi__label">Total expenses</h2>
          <strong class="kpi__value"><?php echo formatMoney($data['total_expenses'] ?? 0); ?></strong>
        </section>
        <section class="kpi">
          <h2 class="kpi__label">Remaining budget</h2>
          <?php $remVal = $data['remaining_budget'] ?? 0; ?>
          <strong class="kpi__value <?php echo $remVal < 0 ? 'dashboard-rem-val is-over' : 'dashboard-rem-val is-ok'; ?>"><?php echo formatMoney($remVal); ?></strong>
        </section>
      </div>

      <div class="dash-2">
        <!-- ===== Spending pie chart (this month) ===== -->
        <section class="dashboard-pie-card">
          <h2 class="card__title">Spending by category</h2>
          <?php if (empty($slices)): ?>
            <p class="dashboard-empty-msg">No expenses this month yet. <a href="<?php echo URLROOT; ?>/customer/addExpense">Add an expense</a></p>
          <?php else: ?>
            <div class="dashboard-pie-chart-wrap">
              <div class="dashboard-pie-circle" style="background: conic-gradient(<?php echo implode(', ', $gradient); ?>);"></div>
              <ul class="dashboard-pie-list">
                <?php foreach ($slices as $sl): ?>
                  <li class="dashboard-pie-row">
                    <span class="dashboard-legend-dot" style="background: <?php echo $sl['colour']; ?>;"></span>
                    <span class="item-name"><?php echo htmlspecialchars($sl['name']); ?></span>
                    <strong><?php echo formatMoney($sl['total']); ?></strong>
                    <small><?php echo round($sl['percent']); ?>%</small>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
        </section>

        <!-- ===== All transactions ===== -->
        <section class="dashboard-pie-card">
          <h2 class="card__title">Recent transactions</h2>
          <?php if (empty($data['transactions'])): ?>
            <p class="dashboard-empty-msg">Nothing recorded yet.</p>
          <?php else: ?>
            <div class="dashboard-tx-list">
              <?php foreach ($data['transactions'] as $t): ?>
                <div class="dashboard-tx-row">
                  <div>
                    <strong class="dashboard-tx-desc"><?php echo htmlspecialchars($t['description'] ?: $t['category']); ?></strong>
                    <small class="dashboard-tx-sub"><?php echo htmlspecialchars($t['category']); ?> &bull; <?php echo htmlspecialchars($t['person']); ?> &bull; <?php echo date('M j, Y', strtotime($t['transaction_date'])); ?></small>
                  </div>
                  <strong class="dashboard-tx-amount <?php echo $t['type'] == 'income' ? 'is-income' : 'is-expense'; ?>">
                    <?php echo ($t['type'] == 'income' ? '+' : '-') . formatMoney($t['amount']); ?>
                  </strong>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      </div>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
