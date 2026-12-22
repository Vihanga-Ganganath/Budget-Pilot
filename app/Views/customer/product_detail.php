<?php $_SESSION['cart_csrf'] ??= bin2hex(random_bytes(32)); ?>
<?php $pageCss = 'customer/product_detail'; require APPROOT . '/Views/shared/header.php'; ?>
<main class="main-content">
<div class="content-header mb-24">
    <a href="<?php echo URLROOT; ?>/customer/grocery" class="pd-back-link">&larr; Back to Catalog</a>
</div>

<!-- Product Top Section -->
<div class="pd-hero-grid">
    <?php
        $p = $data['product'] ?? null;
        if (!$p) {
            echo '<p>Product unavailable.</p></div></main>';
            require APPROOT . '/Views/shared/footer.php';
            return;
        }
        $prodId = (int)$p['id'];
        $prodName = htmlspecialchars($p['name']);
        $prodBrand = htmlspecialchars($p['brand_name'] ?? '');
        $prodPrice = formatMoney($p['final_price']);
        $prodUnit = htmlspecialchars($p['variant_name']);
        $prodDesc = htmlspecialchars($p['description'] ?? '');
        $prodImg = !empty($p['image_url']) ? URLROOT . '/' . htmlspecialchars($p['image_url']) : '';
    ?>
    <!-- Left: Image -->
    <div class="pd-image-box">
        <?php if ($prodImg): ?>
            <img src="<?= $prodImg ?>" alt="<?= $prodName ?>">
        <?php else: ?>
            <span class="pd-image-placeholder">[High-Res Product Image]</span>
        <?php endif; ?>
    </div>
    
    <!-- Right: Info -->
    <div class="pd-info-col">
        <span class="pd-brand-tag"><?= $prodBrand ?></span>
        <h1 class="pd-title"><?= $prodName ?></h1>
        
        <div class="pd-price-row">
            <strong class="pd-price-val"><?= $prodPrice ?></strong>
            <?php $offerRow = $p; require APPROOT . '/Views/customer/promotion-price.php'; ?>
            <span class="pd-price-unit">/ <?= $prodUnit ?></span>
        </div>
        
        <p class="pd-desc">
            <?= $prodDesc ?>
        </p>

        <form method="POST" action="<?= URLROOT; ?>/cart/add" class="pd-form-action">
            <input type="hidden" name="cart_csrf" value="<?= htmlspecialchars($_SESSION['cart_csrf']) ?>">
            <input type="hidden" name="product_id" value="<?= $prodId ?>">
            <div class="pd-stepper">
                <button type="button" onclick="let inp = this.nextElementSibling; inp.value = Math.max(1, parseInt(inp.value || 1) - 1);" class="pd-stepper-btn">-</button>
                <input type="number" name="quantity" value="1" min="1" class="pd-stepper-input">
                <button type="button" onclick="let inp = this.previousElementSibling; inp.value = parseInt(inp.value || 1) + 1;" class="pd-stepper-btn">+</button>
            </div>
            <button type="submit" class="btn pd-add-cart-btn" <?= $p['available'] ? '' : 'disabled' ?>><?= $p['available'] ? 'Add to Cart' : 'Unavailable' ?></button>
        </form>
    </div>
</div>

<div class="dashboard-card pd-tabs-card">
    <p><strong>Nutritional information</strong> <?= htmlspecialchars($p['nutritional_value'] ?: '—') ?></p>
    <p><strong>Ingredients</strong> <?= htmlspecialchars($p['ingredients'] ?: '—') ?></p>
</div>

<!-- Brand Comparison Table -->
<div class="dashboard-card pd-compare-card">
    <h3 class="pd-compare-title">Compare Brands</h3>
    <p class="pd-compare-subtitle">See how this product compares to alternatives in the catalog to ensure you are getting the best value for your budget.</p>
    
    <div class="overflow-x-auto">
        <table class="pd-compare-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Brand</th>
                    <th class="text-right">Price</th>
                    <th class="text-right">Pack / unit price</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_merge([$p], $data['alternatives']) as $offerRow): ?>
                    <tr class="<?= $offerRow['id'] == $prodId ? 'is-active-item' : '' ?>">
                        <td class="cell-primary"><?= htmlspecialchars($offerRow['name']) ?></td>
                        <td><?= htmlspecialchars($offerRow['brand_name']) ?></td>
                        <td class="text-right">
                            <?= formatMoney($offerRow['final_price']) ?>
                            <?php require APPROOT . '/Views/customer/promotion-price.php'; ?>
                        </td>
                        <td class="text-right">
                            <?= htmlspecialchars($offerRow['variant_name']) ?><br>
                            <?= formatMoney($offerRow['unit_price']) ?>/<?= htmlspecialchars($offerRow['unit_label']) ?>
                        </td>
                        <td class="text-right">
                            <?php if ($offerRow['id'] == $prodId): ?>
                                <span class="pd-badge-viewing">Currently Viewing</span>
                            <?php else: ?>
                                <a href="<?= URLROOT ?>/customer/product_detail/<?= (int)$offerRow['id'] ?>">View Details</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

</main>
<?php require APPROOT . '/Views/shared/footer.php'; ?>
