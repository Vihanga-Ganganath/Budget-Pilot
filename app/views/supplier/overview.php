
<?php
$spActive = 'overview';
$spActiveLink = false;

$products = $data['products'] ?? [];
$notices = $data['notices'] ?? [];

// Calculate statistics using database records.
$productIds = [];
$totalStock = 0;
$activeCount = 0;

foreach ($products as $product) {
    $id = $product['id'] ?? null;

    // A product may have multiple variants.
    if ($id !== null) {
        $productIds[$id] = true;
    }

    $totalStock += (int)($product['stock_quantity'] ?? 0);

    if (($product['status'] ?? '') === 'Active' && $id !== null) {
        $activeCount = $activeCount + 1;
    }
}

$totalProducts = count($productIds);
?>

<?php $pageCss = 'supplier/supplier'; require APPROOT . '/Views/shared/header.php'; ?>

<h1 class="page-title">Supplier Dashboard</h1>
<p class="subtitle">
    Welcome! Manage your products and inventory here.
</p>

<!-- Product Statistics -->
<div class="grid3">

    <div class="card stat">
        <div>
            <div class="stat-label">Total Products</div>
            <div class="stat-value">
                <?php echo $totalProducts; ?>
            </div>
        </div>
    </div>

    <div class="card stat">
        <div>
            <div class="stat-label">Total Stock</div>
            <div class="stat-value">
                <?php echo $totalStock; ?>
            </div>
        </div>
    </div>

    <div class="card stat">
        <div>
            <div class="stat-label">Active Listings</div>
            <div class="stat-value">
                <?php echo $activeCount; ?>
            </div>
        </div>
    </div>

</div>

<!-- Quick Actions -->
<section class="card" style="margin-top:22px;">

    <h2 class="section-title">Quick Actions</h2>

    <p class="small">
        Use these options to manage your products.
    </p>

    <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:18px;">

        <a href="<?php echo URLROOT; ?>/supplier/addProduct"
           class="btn btn-primary"
           style="background:#16A34A;color:white;">
            + Add New Product
        </a>

        <a href="<?php echo URLROOT; ?>/supplier/catalog"
           class="btn btn-secondary"
           style="border:1px solid #1E3A8A;color:#1E3A8A;">
            View Product Catalog
        </a>

    </div>

</section>

<!-- Admin Notices -->
<section class="card" style="margin-top:22px;">

    <h2 class="section-title">Admin Notices</h2>

    <?php if (!empty($notices)): ?>

        <?php foreach ($notices as $notice): ?>

            <div style="padding:12px 0;border-bottom:1px solid #E6E9F0;">

                <strong>
                    <?php echo htmlspecialchars($notice->title); ?>
                </strong>

                <p>
                    <?php echo nl2br(htmlspecialchars($notice->message)); ?>
                </p>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <p class="small">
            No announcements available.
        </p>

    <?php endif; ?>

</section>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
