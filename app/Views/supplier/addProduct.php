<?php $pageCss = ['supplier/supplier', 'supplier/addProduct']; require APPROOT . '/Views/shared/header.php'; ?>

<header class="content-header">
    <div class="header-left">
        <h2 class="page-title">Add New Product</h2>
        <p class="page-subtitle">Publish a new item to your supplier catalog.</p>
    </div>
</header>

<?php if (!empty($data['status'])): ?>
    <div class="card" role="status" style="margin: 14px 0; border-left: 4px solid #B91C1C;">
        <?php if ($data['status'] === 'csrf_error'): ?>Your form session expired. Refresh the page and try again.
        <?php else: ?>Please check the required product details and try again.<?php endif; ?>
    </div>
<?php endif; ?>

<section class="dashboard-card add-product-card">
    <form method="POST" action="<?php echo URLROOT; ?>/supplier/saveProduct" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken'] ?? '') ?>">
        
        <div class="form-group add-product-group">
            <label class="add-product-label">Product Image</label>
            <input type="file" name="product_image" class="form-control add-product-file" accept="image/jpeg,image/png,image/webp" required>
        </div>
        
        <div class="form-row-2 add-product-row-2">
            <div class="form-group">
                <label class="add-product-label">Product Name</label>
                <input type="text" name="name" class="form-control add-product-input" placeholder="e.g., Organic Apples" required>
            </div>
            <div class="form-group">
                <label class="add-product-label">Category</label>
                <select name="category_id" class="form-control add-product-select" required>
                    <option value="">Select a category...</option>
                    <?php foreach (($data['categories'] ?? []) as $category): ?>
                        <option value="<?= (int)$category['id'] ?>"><?= htmlspecialchars($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-row-3 add-product-row-3">
            <div class="form-group">
                <label class="add-product-label">Variant / Size</label>
                <input type="text" name="variant_name" class="form-control add-product-input" placeholder="e.g., 1L, 500g" required>
            </div>
            <div class="form-group">
                <label class="add-product-label">Initial Stock Quantity</label>
                <input type="number" min="0" step="1" name="stock_quantity" class="form-control add-product-input" value="0" required>
            </div>
            <div class="form-group">
                <label class="add-product-label">Price (<?= CURRENCY_CODE ?>)</label>
                <input type="number" step="0.01" name="price" class="form-control add-product-input" placeholder="0.00" required>
            </div>
        </div>
        
        <div class="form-group add-product-group mb-24">
            <label class="add-product-label">Product Description</label>
            <textarea name="description" class="form-control add-product-textarea" rows="4" placeholder="Enter detailed product description..." required></textarea>
        </div>
        
        <div class="form-row-2 add-product-row-2">
            <div class="form-group">
                <label class="add-product-label">Ingredients</label>
                <textarea name="ingredients" class="form-control add-product-textarea" rows="3" placeholder="List of ingredients..."></textarea>
            </div>
            <div class="form-group">
                <label class="add-product-label">Nutritional Value</label>
                <textarea name="nutritional_value" class="form-control add-product-textarea" rows="3" placeholder="Calories, Macros, etc."></textarea>
            </div>
        </div>
        <div class="form-actions add-product-actions">
            <a href="<?php echo URLROOT; ?>/supplier/catalog" class="btn btn-cancel add-product-btn-cancel">Cancel</a>
            <button type="submit" class="btn add-product-btn-submit">Save Product</button>
        </div>
    </form>
</section>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
