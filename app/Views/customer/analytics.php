<?php
$pageCss = 'customer/analytics';
require APPROOT . '/Views/shared/header.php';
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$percent = static fn($part, $total) => $total > 0 ? min(100, max(0, round(100 * $part / $total, 2))) : 0;
$delta = static fn($value) => ($value > 0 ? '+' : '') . formatMoney(round($value, 2));
$period = $data['period'];
$today = $data['today'];
$range = ($data['start']->format('Ymd') === $today->format('Ymd') ? '' : $data['start']->format('j M Y') . ' – ') . $today->format('j M Y');
$chart = $data['chart'];
$active = end($chart);
$peak = max(0, max(array_column($chart, 'income')), max(array_column($chart, 'expense')));
$month = $data['totals']['current'];
$last = $data['totals']['previous'];
$savings = round($month['income'] - $month['expense'], 2);
$remaining = round($data['planned'] - $month['expense'], 2);
?>
<div class="analytics-page">
    <header class="content-header">
        <div>
            <h2 class="page-title">Analytics</h2>
            <p class="page-subtitle">Household summary · <?= $range ?></p>
        </div>
        <nav class="report-period" aria-label="Report period">
            <?php foreach (['daily','weekly','monthly'] as $choice): ?>
                <a href="<?= URLROOT ?>/customer/analytics?period=<?= $choice ?>" <?= $choice === $period ? 'aria-current="page"' : '' ?>><?= ucfirst($choice) ?></a>
            <?php endforeach; ?>
        </nav>
    </header>

    <div class="report-kpis">
        <?php foreach (['income' => 'Total income', 'expense' => 'Total expenses'] as $key => $label): ?>
            <section class="card">
                <h3><?= $label ?></h3>
                <strong class="report-value"><?= formatMoney($active[$key]) ?></strong>
                <small><?= ['daily'=>'Today', 'weekly'=>'This week to date', 'monthly'=>'This month to date'][$period] ?></small>
            </section>
        <?php endforeach; ?>
        <section class="card">
            <h3>Monthly savings</h3>
            <strong class="report-value <?= $savings < 0 ? 'negative' : 'positive' ?>"><?= formatMoney($savings) ?></strong>
            <small><?= $today->format('F') ?> · <?= $savings > 0 ? 'Surplus' : ($savings < 0 ? 'Deficit' : 'Balanced') ?></small>
        </section>
        <section class="card comparison">
            <h3>Previous month comparison</h3>
            <div class="report-line">Spending <b><?= $delta($month['expense'] - $last['expense']) ?></b></div>
            <div class="report-line">Savings <b><?= $delta($savings - ($last['income'] - $last['expense'])) ?></b></div>
            <small><?= $today->format('M') ?> to date vs full <?= $data['previous']->format('M Y') ?></small>
        </section>
    </div>

    <div class="report-grid">
        <section class="card">
            <h3>Income vs. expenses</h3>
            <small><?= ['daily'=>'Last 7 days', 'weekly'=>'Last 6 weeks · Monday starts', 'monthly'=>'Last 6 months'][$period] ?> · through today</small>
            <?php if ($peak > 0): ?>
                <div class="report-legend"><span>Income</span><span>Expenses</span></div>
                <?php foreach ($chart as $point): ?>
                    <div class="report-point">
                        <span><?= $point['label'] ?></span>
                        <svg viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true">
                            <rect y="2" height="8" width="<?= $percent($point['income'], $peak) ?>" />
                            <rect y="14" height="8" width="<?= $percent($point['expense'], $peak) ?>" />
                        </svg>
                        <div><span class="positive" aria-label="Income"><?= formatMoney($point['income']) ?></span><br><span aria-label="Expenses"><?= formatMoney($point['expense']) ?></span></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="report-empty">No income or expenses recorded in this range.</p>
            <?php endif; ?>
            <small class="report-note">Monthly income is counted on the first of each month. Additional income uses the transaction date.</small>
        </section>

        <section class="card">
            <h3>Spending by category</h3>
            <small><?= $range ?></small>
            <?php if (!$data['categories'] || $active['expense'] <= 0): ?>
                <p class="report-empty">No spending recorded for this period.</p>
            <?php else: ?>
                <ol class="report-list">
                    <?php foreach ($data['categories'] as $name => $amount):
                        $share = $percent($amount, $active['expense']); ?>
                        <li>
                            <div class="report-line"><b><?= $escape($name) ?></b><span><?= formatMoney($amount) ?> · <?= number_format($share, 1) ?>%</span></div>
                            <div class="report-track"><i style="width:<?= $share ?>%"></i></div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>

        <section class="card">
            <h3>Budget vs. actual spending</h3>
            <small><?= $today->format('F Y') ?> · monthly plan</small>
            <div class="report-line report-summary"><b><?= formatMoney($month['expense']) ?> spent</b><span>of <?= formatMoney($data['planned']) ?></span></div>
            <div class="report-track <?= $remaining < 0 ? 'over' : '' ?>"><i style="width:<?= $percent($month['expense'], $data['planned']) ?>%"></i></div>
            <p class="<?= $remaining < 0 ? 'negative' : 'positive' ?>">
                <?= !$data['planned'] ? 'No budget set this month.' : formatMoney(abs($remaining)) . ($remaining < 0 ? ' over budget' : ' remaining') ?>
            </p>
            <?php if ($data['budget']): ?>
                <div class="report-table">
                    <table>
                        <thead><tr><th>Category</th><th>Budget</th><th>Actual</th></tr></thead>
                        <tbody>
                        <?php foreach ($data['budget'] as $row): ?>
                            <tr><td><?= $escape($row['category']) ?></td>
                                <td><?= $row['planned'] > 0 ? formatMoney($row['planned']) : 'Unplanned' ?></td>
                                <td class="<?= $row['actual'] > $row['planned'] ? 'negative' : '' ?>"><?= formatMoney($row['actual']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <h3>Significant transactions</h3>
            <small>Largest expenses · <?= $range ?></small>
            <?php if (!$data['largest']): ?>
                <p class="report-empty">No expenses recorded for this period.</p>
            <?php endif; ?>
            <?php foreach ($data['largest'] as $row): ?>
                <div class="report-line report-entry">
                    <div>
                        <b><?= $escape(trim($row['description'] ?? '') ?: $row['category']) ?></b>
                        <small><?= $escape($row['category']) ?> · <?= (new DateTimeImmutable($row['transaction_date']))->format('j M Y') ?></small>
                    </div>
                    <b><?= formatMoney($row['amount']) ?></b>
                </div>
            <?php endforeach; ?>
        </section>
    </div>
</div>
<?php require APPROOT . '/Views/shared/footer.php'; ?>

