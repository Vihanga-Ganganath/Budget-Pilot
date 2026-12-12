<?php
$spActive = 'pricing';
$spActiveLink = false;
$pageCss = ['supplier/supplier', 'supplier/manage_pricing'];
require APPROOT . '/Views/shared/header.php';
$variants = $data['variants'] ?? [];
$history = $data['priceHistory'] ?? [];
?>

<div class="toolbar">
    <div>
        <h1 class="page-title">Pricing &amp; Inventory</h1>
        <p class="subtitle">Update product variant prices and stock quantities. Every change is recorded.</p>
    </div>
    <a class="btn" href="<?= URLROOT ?>/supplier/catalog">Back to Product Catalog</a>
</div>

<?php if (!empty($data['flash'])): ?>
    <div class="card" style="margin:16px 0;border-left:4px solid <?= ($data['flashType'] ?? '') === 'success' ? '#16A34A' : '#B91C1C' ?>;">
        <?= htmlspecialchars($data['flash']) ?>
    </div>
<?php endif; ?>

<section class="card" style="margin-top:20px;">
    <div class="toolbar">
        <div>
            <h2 class="section-title">Your Product Variants</h2>
            <p class="section-sub">Edit the price and available stock for each variant.</p>
        </div>
        <span class="pill blue"><?= count($variants) ?> variants</span>
    </div>
    <?php if ($variants): ?>
        <div style="display:grid;gap:14px;margin-top:18px;">
            <?php foreach ($variants as $variant): ?>
                <form method="POST" action="<?= URLROOT ?>/supplier/manage_pricing" class="card" style="padding:16px;border:1px solid #E2E8F0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken']) ?>">
                    <input type="hidden" name="variant_id" value="<?= (int)$variant['variant_id'] ?>">
                    <input type="hidden" name="action" value="update_variant">
                    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
                        <div>
                            <strong><?= htmlspecialchars($variant['product_name']) ?></strong>
                            <div class="small"><?= htmlspecialchars($variant['variant_name']) ?> · SKU: <?= htmlspecialchars($variant['sku']) ?></div>
                            <div class="small"><?= htmlspecialchars($variant['category_name'] ?? 'Uncategorized') ?></div>
                        </div>
                        <span class="pill <?= (int)$variant['is_hidden'] ? 'red' : 'green' ?>"><?= (int)$variant['is_hidden'] ? 'Hidden variant' : 'Visible variant' ?></span>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;align-items:end;">
                        <label>Price
                            <input class="input" type="number" name="price" min="0" step="0.01" required value="<?= htmlspecialchars((string)$variant['price']) ?>">
                        </label>
                        <label>Stock quantity
                            <input class="input" type="number" name="stock_quantity" min="0" step="1" required value="<?= (int)$variant['stock_quantity'] ?>">
                        </label>
                        <label>Reason for change
                            <input class="input" type="text" name="reason" maxlength="255" placeholder="e.g. Supplier price revision / restock">
                        </label>
                        <button class="btn primary" type="submit">Save Changes</button>
                    </div>
                </form>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="small">You haven't added any product variants yet.</p>
    <?php endif; ?>
</section>

<section class="card" style="margin-top:22px;">
    <h2 class="section-title">Price Change History</h2>
    <p class="section-sub">A record is saved whenever a variant price changes.</p>
    <div style="overflow-x:auto;margin-top:14px;">
        <table style="width:100%;">
            <thead><tr><th>PRODUCT</th><th>VARIANT / SKU</th><th>OLD PRICE</th><th>NEW PRICE</th><th>REASON</th><th>CHANGED</th></tr></thead>
            <tbody>
            <?php if ($history): foreach ($history as $row): ?>
                <tr>
                    <td><?= htmlspecialchars($row['product_name']) ?></td>
                    <td><?= htmlspecialchars($row['variant_name']) ?><div class="small"><?= htmlspecialchars($row['sku']) ?></div></td>
                    <td><?= number_format((float)$row['old_price'], 2) ?></td>
                    <td><?= number_format((float)$row['new_price'], 2) ?></td>
                    <td><?= htmlspecialchars($row['change_reason'] ?? '-') ?></td>
                    <td><?= htmlspecialchars(date('Y-m-d H:i', strtotime($row['changed_at']))) ?></td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="6" style="text-align:center;">No price changes recorded yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
