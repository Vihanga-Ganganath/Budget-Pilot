<?php
$spActive = 'analytics';
$spActiveLink = false;
$pageCss = 'supplier/supplier';
require APPROOT . '/Views/shared/header.php';
$summary = $data['summary'] ?? [];
$monthly = $data['monthly'] ?? [];
$topProducts = $data['topProducts'] ?? [];
$categories = $data['categories'] ?? [];
?>

<div class="toolbar">
    <div>
        <h1 class="page-title">Analytics &amp; Product Performance</h1>
        <p class="subtitle">Engagement, customer interest, reviews and product distribution from recorded activity.</p>
    </div>
    <a class="btn primary" href="<?= URLROOT ?>/supplier/exportAnalytics">Export CSV Report</a>
</div>

<div class="grid3" style="margin-top:20px;">
    <div class="card stat"><div class="stat-label">TOTAL PRODUCTS</div><div class="stat-value"><?= (int)($summary['total_products'] ?? 0) ?></div><div class="trend">Your supplier catalogue</div></div>
    <div class="card stat"><div class="stat-label">PRODUCT VIEWS</div><div class="stat-value"><?= (int)($summary['total_views'] ?? 0) ?></div><div class="trend">Last 30 days</div></div>
    <div class="card stat"><div class="stat-label">ADDED TO CART</div><div class="stat-value"><?= (int)($summary['add_to_cart'] ?? 0) ?></div><div class="trend">Last 30 days</div></div>
</div>

<div class="grid2" style="margin-top:22px;">
    <section class="card">
        <div class="toolbar">
            <div><h2 class="section-title">Product Engagement</h2><p class="section-sub">Views and cart additions over the last six months</p></div>
            <div>
                <button class="btn primary" id="monthlyBtn" type="button">Monthly</button>
                <button class="btn" id="quarterlyBtn" type="button">Quarterly</button>
            </div>
        </div>
        <p id="chartStatus" class="small" aria-live="polite">Showing monthly activity</p>
        <div style="height:320px;position:relative;"><canvas id="engagementChart"></canvas></div>
    </section>

    <section class="card">
        <h2 class="section-title">Product Category Distribution</h2>
        <p class="section-sub">Number of your products in each category</p>
        <div style="height:320px;position:relative;"><canvas id="categoryChart"></canvas></div>
    </section>
</div>

<div class="grid2" style="margin-top:22px;">
    <section class="card">
        <h2 class="section-title">Top Performing Products</h2>
        <p class="section-sub">Ranked by recorded views during the last 30 days</p>
        <div style="overflow-x:auto;margin-top:12px;">
            <table style="width:100%;"><thead><tr><th>PRODUCT</th><th>VIEWS</th><th>ADDED TO CART</th></tr></thead><tbody>
            <?php if ($topProducts): foreach ($topProducts as $product): ?>
                <tr><td><?= htmlspecialchars($product['name']) ?></td><td><?= (int)$product['views'] ?></td><td><?= (int)$product['cart_additions'] ?></td></tr>
            <?php endforeach; else: ?><tr><td colspan="3" style="text-align:center;">No product activity recorded in the last 30 days.</td></tr><?php endif; ?>
            </tbody></table>
        </div>
    </section>
    <section class="card">
        <h2 class="section-title">Customer Reviews</h2>
        <p class="section-sub">Ratings submitted for your products</p>
        <div class="grid2" style="margin-top:20px;">
            <div><div class="stat-label">AVERAGE RATING</div><div class="stat-value"><?= number_format((float)($summary['average_rating'] ?? 0), 2) ?> / 5</div></div>
            <div><div class="stat-label">TOTAL REVIEWS</div><div class="stat-value"><?= (int)($summary['review_count'] ?? 0) ?></div></div>
        </div>
    </section>
</div>

<section class="card" style="margin-top:22px;">
    <h2 class="section-title">Cart Activity · Last 30 Days</h2>
    <div class="grid3" style="margin-top:16px;">
        <div><div class="stat-label">ADDED TO CART</div><div class="stat-value"><?= (int)($summary['add_to_cart'] ?? 0) ?></div></div>
        <div><div class="stat-label">REMOVED FROM CART</div><div class="stat-value"><?= (int)($summary['remove_from_cart'] ?? 0) ?></div></div>
        <div><div class="stat-label">NET CART EVENTS</div><div class="stat-value"><?= (int)($summary['add_to_cart'] ?? 0) - (int)($summary['remove_from_cart'] ?? 0) ?></div></div>
    </div>
    <p class="small" style="margin-top:12px;">These are interaction events, not confirmed purchases or revenue.</p>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const monthlyData = <?= json_encode($monthly, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const categoryData = <?= json_encode($categories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const monthlyBtn = document.getElementById('monthlyBtn');
    const quarterlyBtn = document.getElementById('quarterlyBtn');
    const status = document.getElementById('chartStatus');
    const engagementCanvas = document.getElementById('engagementChart');
    const labels = monthlyData.map(row => row.month);
    const views = monthlyData.map(row => Number(row.views));
    const additions = monthlyData.map(row => Number(row.cart_additions));
    let engagementChart = null;

    function makeQuarterlyData() {
        const grouped = {};
        monthlyData.forEach(row => {
            const parts = row.month.split('-');
            const quarter = Math.ceil(Number(parts[1]) / 3);
            const label = parts[0] + ' Q' + quarter;
            if (!grouped[label]) grouped[label] = { views: 0, additions: 0 };
            grouped[label].views += Number(row.views);
            grouped[label].additions += Number(row.cart_additions);
        });
        return {
            labels: Object.keys(grouped),
            views: Object.values(grouped).map(item => item.views),
            additions: Object.values(grouped).map(item => item.additions)
        };
    }

    if (typeof Chart === 'undefined') {
        status.textContent = 'Chart library could not load. Check your internet connection.';
    } else {
        engagementChart = new Chart(engagementCanvas, {
            type: 'line',
            data: { labels: labels, datasets: [
                { label: 'Product Views', data: views, borderColor: '#19742b', backgroundColor: 'rgba(25,116,43,.10)', borderWidth: 3, tension: .3 },
                { label: 'Added to Cart', data: additions, borderColor: '#1E3A8A', backgroundColor: 'rgba(30,58,138,.10)', borderWidth: 3, tension: .3 }
            ]},
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }

    function showMonthly() {
        if (engagementChart) {
            engagementChart.data.labels = labels;
            engagementChart.data.datasets[0].data = views;
            engagementChart.data.datasets[1].data = additions;
            engagementChart.update();
        }
        status.textContent = 'Showing monthly activity';
        monthlyBtn.classList.add('primary');
        quarterlyBtn.classList.remove('primary');
    }

    function showQuarterly() {
        const quarterly = makeQuarterlyData();
        if (engagementChart) {
            engagementChart.data.labels = quarterly.labels;
            engagementChart.data.datasets[0].data = quarterly.views;
            engagementChart.data.datasets[1].data = quarterly.additions;
            engagementChart.update();
        }
        status.textContent = 'Showing quarterly activity';
        quarterlyBtn.classList.add('primary');
        monthlyBtn.classList.remove('primary');
    }

    monthlyBtn.addEventListener('click', showMonthly);
    quarterlyBtn.addEventListener('click', showQuarterly);
    showMonthly();

    const categoryCanvas = document.getElementById('categoryChart');
    if (typeof Chart !== 'undefined' && categoryCanvas) {
        new Chart(categoryCanvas, {
            type: 'doughnut',
            data: {
                labels: categoryData.map(row => row.category || 'Uncategorized'),
                datasets: [{ data: categoryData.map(row => Number(row.product_count)), backgroundColor: ['#19742b','#9bf18f','#1E3A8A','#CBD5E1','#64748b','#0f766e'] }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }
});
</script>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
