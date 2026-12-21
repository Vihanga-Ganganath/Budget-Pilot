<?php
$spActive = 'promotions';
$spActiveLink = false;
$pageCss = ['supplier/supplier', 'supplier/promotions'];
require APPROOT . '/Views/shared/header.php';
$promotions = $data['promotions'] ?? [];
$products = $data['products'] ?? [];
$editing = $data['editingPromotion'] ?? null;
$selectedIds = $data['selectedProductIds'] ?? [];
$values = $data['formValues'] ?? [];
$errors = $data['formErrors'] ?? [];
$pick = function($key, $default = '') use ($values, $editing) {
    if (array_key_exists($key, $values)) return $values[$key];
    if ($editing && array_key_exists($key, $editing)) return $editing[$key];
    return $default;
};
$formatDate = function($value) {
    return $value ? date('Y-m-d\TH:i', strtotime($value)) : '';
};
?>

<div class="toolbar">
    <div>
        <h1 class="page-title">Promotions &amp; Marketing</h1>
        <p class="subtitle">Create and manage discount campaigns for your own products.</p>
    </div>
</div>

<?php if (!empty($data['flash'])): ?>
    <div class="card" style="margin:16px 0;border-left:4px solid <?= ($data['flashType'] ?? '') === 'success' ? '#16A34A' : '#B91C1C' ?>;">
        <?= htmlspecialchars($data['flash']) ?>
    </div>
<?php endif; ?>
<?php if ($errors): ?>
    <div class="card" style="margin:16px 0;border-left:4px solid #B91C1C;">
        <strong>Please correct the following:</strong>
        <ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="grid2" style="margin-top:20px;align-items:start;">
    <section class="card">
        <div class="toolbar">
            <div><h2 class="section-title">Your Campaigns</h2><p class="section-sub">Only promotions created by your supplier account appear here.</p></div>
            <span class="pill blue"><?= count($promotions) ?> total</span>
        </div>
        <div style="overflow-x:auto;margin-top:14px;">
            <table style="width:100%;">
                <thead><tr><th>CAMPAIGN</th><th>DISCOUNT</th><th>VALIDITY</th><th>PRODUCTS</th><th>STATUS</th><th>ACTIONS</th></tr></thead>
                <tbody>
                <?php if ($promotions): foreach ($promotions as $promo):
                    $now = time(); $startTime = strtotime($promo['start_date']); $endTime = strtotime($promo['end_date']);
                    $isActive = (int)$promo['is_active'] === 1;
                    $status = !$isActive ? 'Paused' : ($now < $startTime ? 'Scheduled' : ($now > $endTime ? 'Expired' : 'Active'));
                    $discountText = $promo['discount_type'] === 'percentage'
                        ? number_format((float)$promo['discount_value'], 2) . '%'
                        : ($promo['discount_type'] === 'fixed_amount'
                            ? formatMoney($promo['discount_value']) . ' fixed'
                            : 'Buy ' . (int)$promo['buy_quantity'] . ' Get ' . (int)$promo['get_quantity']);
                ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($promo['title']) ?></strong><?php if ($promo['promo_code']): ?><div class="small">Code: <?= htmlspecialchars($promo['promo_code']) ?></div><?php endif; ?></td>
                        <td><?= htmlspecialchars($discountText) ?></td>
                        <td><?= htmlspecialchars(date('Y-m-d', $startTime)) ?><br><span class="small">to <?= htmlspecialchars(date('Y-m-d', $endTime)) ?></span></td>
                        <td title="<?= htmlspecialchars($promo['product_names'] ?? '') ?>"><?= (int)$promo['product_count'] ?> product(s)</td>
                        <td><span class="pill <?= $status === 'Active' ? 'green' : ($status === 'Expired' ? 'red' : 'blue') ?>"><?= htmlspecialchars($status) ?></span></td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                <a class="btn" href="<?= URLROOT ?>/supplier/promotions?edit=<?= (int)$promo['id'] ?>">Edit</a>
                                <form method="POST" action="<?= URLROOT ?>/supplier/promotions">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken']) ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="promotion_id" value="<?= (int)$promo['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= $isActive ? 0 : 1 ?>">
                                    <button class="btn" type="submit"><?= $isActive ? 'Pause' : 'Activate' ?></button>
                                </form>
                                <form method="POST" action="<?= URLROOT ?>/supplier/promotions" onsubmit="return confirm('Delete this promotion?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken']) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="promotion_id" value="<?= (int)$promo['id'] ?>">
                                    <button class="btn" type="submit">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="6" style="text-align:center;">No promotions created yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2 class="section-title"><?= $editing ? 'Edit Promotion' : 'Create Promotion' ?></h2>
        <p class="section-sub">Choose the products, discount and date range for this campaign.</p>
        <form method="POST" action="<?= URLROOT ?>/supplier/promotions" style="margin-top:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken']) ?>">
            <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
            <?php if ($editing): ?><input type="hidden" name="promotion_id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>

            <label>Campaign name
                <input class="input" type="text" name="title" maxlength="150" required value="<?= htmlspecialchars((string)$pick('title')) ?>">
            </label>
            <label style="display:block;margin-top:12px;">Description
                <textarea class="input" name="description" rows="3" style="width:100%;"><?= htmlspecialchars((string)$pick('description')) ?></textarea>
            </label>
            <label style="display:block;margin-top:12px;">Promo code (optional)
                <input class="input" type="text" name="promo_code" maxlength="50" value="<?= htmlspecialchars((string)$pick('promo_code')) ?>" placeholder="e.g. FRESH10">
            </label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;">
                <label>Discount type
                    <select class="input" name="discount_type" id="discountType" style="width:100%;">
                        <option value="percentage" <?= $pick('discount_type','percentage') === 'percentage' ? 'selected' : '' ?>>Percentage</option>
                        <option value="fixed_amount" <?= $pick('discount_type') === 'fixed_amount' ? 'selected' : '' ?>>Fixed amount (<?= CURRENCY_CODE ?>)</option>
                        <option value="buy_x_get_y" <?= $pick('discount_type') === 'buy_x_get_y' ? 'selected' : '' ?>>Buy X Get Y</option>
                    </select>
                </label>
                <label>Discount value
                    <input class="input" type="number" name="discount_value" min="0.01" step="0.01" value="<?= htmlspecialchars((string)$pick('discount_value')) ?>">
                </label>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;">
                <label>Buy quantity
                    <input class="input" type="number" name="buy_quantity" min="0" step="1" value="<?= (int)$pick('buy_quantity',0) ?>">
                </label>
                <label>Get quantity
                    <input class="input" type="number" name="get_quantity" min="0" step="1" value="<?= (int)$pick('get_quantity',0) ?>">
                </label>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;">
                <label>Start date
                    <input class="input" type="datetime-local" name="start_date" required value="<?= htmlspecialchars((string)$pick('start_date') ? $formatDate($pick('start_date')) : '') ?>">
                </label>
                <label>End date
                    <input class="input" type="datetime-local" name="end_date" required value="<?= htmlspecialchars((string)$pick('end_date') ? $formatDate($pick('end_date')) : '') ?>">
                </label>
            </div>
            <fieldset style="border:1px solid #E2E8F0;border-radius:8px;padding:12px;margin-top:14px;">
                <legend>Applicable products</legend>
                <?php if ($products): foreach ($products as $product): ?>
                    <label style="display:flex;gap:8px;align-items:center;padding:5px 0;">
                        <input type="checkbox" name="product_ids[]" value="<?= (int)$product['id'] ?>" <?= in_array((int)$product['id'], $selectedIds, true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars($product['name']) ?>
                    </label>
                <?php endforeach; else: ?>
                    <p class="small">Add a product before creating a promotion.</p>
                <?php endif; ?>
            </fieldset>
            <label style="display:flex;gap:8px;align-items:center;margin:14px 0;">
                <input type="checkbox" name="is_active" value="1" <?= !$editing || (int)$pick('is_active',1) === 1 ? 'checked' : '' ?>> Campaign active
            </label>
            <button class="btn primary" type="submit" <?= !$products ? 'disabled' : '' ?>><?= $editing ? 'Save Promotion' : 'Create Promotion' ?></button>
            <?php if ($editing): ?><a class="btn" href="<?= URLROOT ?>/supplier/promotions">Cancel Edit</a><?php endif; ?>
        </form>
        <p class="small" style="margin-top:12px;">Promotions are stored in your supplier account and linked only to products you own. Customer-side promotion application is integrated when the Customer module reads these records.</p>
    </section>
</div>
<?php require APPROOT . '/Views/shared/footer.php'; ?>
