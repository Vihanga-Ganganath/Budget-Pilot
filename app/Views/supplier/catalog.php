
<?php
$spActive = 'catalog';
$spActiveLink = false;

$products = $data['products'] ?? [];

// Count unique products
$productIds = [];

foreach ($products as $product) {
    $productIds[$product['id']] = true;
}

$totalProducts = count($productIds);
?>

<?php $pageCss = 'supplier/supplier'; require APPROOT . '/Views/shared/header.php'; ?>

<h1 class="page-title">Product Catalog</h1>

<p class="subtitle">
    View and manage your grocery products.
</p>

<!-- Add Product Button -->
<div style="margin:22px 0;">

    <a href="<?= URLROOT ?>/supplier/addProduct"
       class="btn"
       style="background:#16A34A;color:white;">
        + Add New Product
    </a>

</div>

<!-- Product Table -->
<section class="card table-card">

    <div class="toolbar">
        <h2 class="section-title">
            My Products
            <span class="pill blue">
                <?= $totalProducts ?> Products
            </span>
        </h2>
    </div>

    <div style="overflow-x:auto;">

        <table style="width:100%;">

            <thead>
                <tr>
                    <th>PRODUCT</th>
                    <th>CATEGORY</th>
                    <th>VARIANT</th>
                    <th>PRICE (<?= CURRENCY_CODE ?>)</th>
                    <th>STOCK</th>
                    <th>STATUS</th>
                    <th>ACTIONS</th>
                </tr>
            </thead>

            <tbody>

            <?php if (!empty($products)): ?>

                <?php foreach ($products as $product): ?>

                <tr>

                    <!-- Product Name and Image -->
                    <td>
                        <div style="display:flex;
                                    align-items:center;
                                    gap:10px;">

                            <?php if (!empty($product['image_url'])): ?>

                                <img
                                    src="<?= URLROOT . '/' .
                                    htmlspecialchars($product['image_url']) ?>"
                                    alt="Product"
                                    style="width:45px;
                                           height:45px;
                                           object-fit:cover;
                                           border-radius:8px;">

                            <?php else: ?>

                                <span>No Image</span>

                            <?php endif; ?>

                            <strong>
                                <?= htmlspecialchars($product['name']) ?>
                            </strong>

                        </div>
                    </td>

                    <!-- Category -->
                    <td>
                        <?= htmlspecialchars(
                            $product['category_name'] ?? 'N/A'
                        ) ?>
                    </td>

                    <!-- Variant -->
                    <td>
                        <?= htmlspecialchars(
                            $product['variant_name'] ?? 'N/A'
                        ) ?>
                    </td>

                    <!-- Price -->
                    <td>
                        <?= formatMoney((float)($product['price'] ?? 0)) ?>
                    </td>

                    <!-- Stock -->
                    <td>
                        <?= (int)($product['stock_quantity'] ?? 0) ?>
                    </td>

                    <!-- Status -->
                    <td>
                        <?= htmlspecialchars(
                            $product['status'] ?? 'N/A'
                        ) ?>
                    </td>

                    <!-- Actions -->
                    <td>
                        <div style="display:flex;
                                    gap:8px;
                                    flex-wrap:wrap;">

                            <a class="btn"
                               href="<?= URLROOT ?>/supplier/editProduct/<?= (int)$product['id'] ?>"
                               style="border:1px solid #1E3A8A;
                                      color:#1E3A8A;
                                      background:white;">
                                Edit
                            </a>

                            
<form method="POST"
      action="<?= URLROOT ?>/supplier/deleteProduct/<?= (int)$product['id'] ?>"
      onsubmit="return confirm('Are you sure you want to delete this product?');">

    <input type="hidden"
           name="csrf_token"
           value="<?= htmlspecialchars($data['csrfToken']) ?>">

    <button type="submit" class="btn">
        Delete
    </button>

</form>


                        </div>
                    </td>

                </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="7"
                        style="text-align:center;padding:25px;">
                        No products found.
                        Click Add New Product to get started.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
