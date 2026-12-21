<?php $pageCss = 'customer/grocery'; require APPROOT . '/Views/shared/header.php'; ?>
<main class="main-content">
<header class="content-header">
    <div class="header-left">
        <h2 class="page-title">Grocery Catalog</h2>
        <p class="page-subtitle">Comparing prices across verified brands</p>
    </div>
</header>

<?php if (!empty($_SESSION['cart_flash'])): 
    $flashMsg = Flash::pull('cart_flash');
    $flashType = Flash::pull('cart_flash_type', 'success');
?>
    <div class="cart-flash <?= $flashType === 'error' ? 'error' : 'success' ?>">
        <?= htmlspecialchars($flashMsg) ?>
    </div>
<?php endif; ?>

<?php
    $products = $data['products'] ?? [];
    $defaultItems = [
        ['id' => 1, 'brand' => 'GreenHarvest', 'category' => 'Fresh Produce', 'name' => 'Organic Bananas', 'price' => '2.99', 'unit' => 'bunch'],
        ['id' => 2, 'brand' => 'DairyPure', 'category' => 'Dairy', 'name' => 'Whole Milk (1 Gallon)', 'price' => '3.49', 'unit' => 'gal'],
        ['id' => 3, 'brand' => 'Crunchies', 'category' => 'Pantry', 'name' => 'Oat Cereal', 'price' => '4.15', 'unit' => 'box'],
        ['id' => 4, 'brand' => 'GoldenHarvest', 'category' => 'Bakery', 'name' => 'Whole Wheat Bread', 'price' => '3.00', 'unit' => 'loaf']
    ];

    $hasProducts = !empty($products);
    $sourceItems = $hasProducts ? $products : $defaultItems;

    $categoryOptions = [];
    $brandOptions = [];
    foreach ($sourceItems as $item) {
        $catRaw = $hasProducts ? ($item['category_name'] ?? '') : ($item['category'] ?? '');
        $brandRaw = $hasProducts ? ($item['brand_name'] ?? '') : ($item['brand'] ?? '');

        $catTrim = trim((string)$catRaw) ?: 'General';
        $catKey = strtolower($catTrim);
        if (!isset($categoryOptions[$catKey])) {
            $categoryOptions[$catKey] = $catTrim;
        }

        $brandTrim = trim((string)$brandRaw) ?: 'Verified Brand';
        $brandKey = strtolower($brandTrim);
        if (!isset($brandOptions[$brandKey])) {
            $brandOptions[$brandKey] = $brandTrim;
        }
    }
    asort($categoryOptions, SORT_NATURAL | SORT_FLAG_CASE);
    asort($brandOptions, SORT_NATURAL | SORT_FLAG_CASE);
?>

<section class="dashboard-card catalog-filters-card">
    <div class="catalog-filters-row">
        <select id="categoryFilter" class="catalog-select" aria-label="Filter by Category">
            <option value="">All Categories</option>
            <?php foreach ($categoryOptions as $catKey => $catLabel): ?>
                <option value="<?= htmlspecialchars($catKey) ?>"><?= htmlspecialchars($catLabel) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="brandFilter" class="catalog-select" aria-label="Filter by Brand">
            <option value="">Brand: All</option>
            <?php foreach ($brandOptions as $brandKey => $brandLabel): ?>
                <option value="<?= htmlspecialchars($brandKey) ?>"><?= htmlspecialchars($brandLabel) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="priceFilter" class="catalog-select" aria-label="Filter by Price Range">
            <option value="">Price Range</option>
            <option value="0-3">Under <?= formatMoney(3.00) ?></option>
            <option value="3-5"><?= formatMoney(3.00) ?> - <?= formatMoney(5.00) ?></option>
            <option value="5-10"><?= formatMoney(5.00) ?> - <?= formatMoney(10.00) ?></option>
            <option value="10-plus"><?= formatMoney(10.00) ?>+</option>
        </select>
        <button type="button" id="moreFiltersBtn" class="btn catalog-more-btn" aria-expanded="false">More Filters</button>
        <button type="button" id="resetFiltersBtn" class="btn catalog-reset-btn">Reset Filters</button>
    </div>
    <div id="extraFiltersRow" class="catalog-extra-filters is-hidden">
        <input type="search" id="searchFilter" class="catalog-search-input" placeholder="Search product or brand..." aria-label="Search products">
        <select id="sortFilter" class="catalog-select" aria-label="Sort Products">
            <option value="default">Sort: Default</option>
            <option value="price-asc">Price: Low to High</option>
            <option value="price-desc">Price: High to Low</option>
            <option value="name-asc">Name: A to Z</option>
        </select>
    </div>
</section>

<!-- Product Grid -->
<div id="catalogProductGrid" class="catalog-product-grid">

    <?php 
        if ($hasProducts): 
            foreach ($products as $idx => $p):
                $pId = (int)$p['id'];
                $rawName = trim((string)($p['name'] ?? ''));
                $rawBrand = trim((string)($p['brand_name'] ?? '')) ?: 'Verified Brand';
                $rawCat = trim((string)($p['category_name'] ?? '')) ?: 'General';
                $rawPrice = (float)($p['price'] ?? 0);

                $pName = htmlspecialchars($rawName);
                $pBrand = htmlspecialchars($rawBrand);
                $pPrice = formatMoney($rawPrice);
                $pPriceData = number_format($rawPrice, 2, '.', '');
                $pUnit = htmlspecialchars($p['variant_name'] ?? 'unit');
                $pImg = !empty($p['image_url']) ? URLROOT . '/' . htmlspecialchars($p['image_url']) : '';
    ?>
        <div class="catalog-product-card"
             data-category="<?= htmlspecialchars(strtolower($rawCat)) ?>"
             data-brand="<?= htmlspecialchars(strtolower($rawBrand)) ?>"
             data-price="<?= $pPriceData ?>"
             data-name="<?= htmlspecialchars(strtolower($rawName)) ?>"
             data-index="<?= (int)$idx ?>">
            <div class="catalog-img-box">
                <?php if ($pImg): ?>
                    <img src="<?= $pImg ?>" alt="<?= $pName ?>">
                <?php else: ?>
                    <span class="catalog-img-placeholder">[Product Image]</span>
                <?php endif; ?>
            </div>
            <div class="catalog-card-body">
                <span class="catalog-brand-label"><?= $pBrand ?></span>
                <h3 class="catalog-product-title"><?= $pName ?></h3>
                <div class="catalog-price-row">
                    <strong class="catalog-price-val"><?= $pPrice ?></strong>
                    <span class="catalog-unit-label">/ <?= $pUnit ?></span>
                </div>
                <div>
                    <a href="<?= URLROOT; ?>/customer/product_detail/<?= $pId ?>" class="catalog-details-link">View Details</a>
                    <form method="POST" action="<?= URLROOT; ?>/cart/add" class="m-0">
                        <input type="hidden" name="product_id" value="<?= $pId ?>">
                        <input type="hidden" name="quantity" value="1">
                        <button type="submit" class="btn catalog-add-cart-btn">Add to Cart</button>
                    </form>
                </div>
            </div>
        </div>
    <?php 
            endforeach;
        else: 
            // Fallback default catalog items with working Add to Cart forms
            foreach ($defaultItems as $idx => $item):
                $rawPrice = (float)$item['price'];
                $pPriceData = number_format($rawPrice, 2, '.', '');
    ?>
        <div class="catalog-product-card"
             data-category="<?= htmlspecialchars(strtolower($item['category'])) ?>"
             data-brand="<?= htmlspecialchars(strtolower($item['brand'])) ?>"
             data-price="<?= $pPriceData ?>"
             data-name="<?= htmlspecialchars(strtolower($item['name'])) ?>"
             data-index="<?= (int)$idx ?>">
            <div class="catalog-img-box">
                <span class="catalog-img-placeholder">[Product Image]</span>
            </div>
            <div class="catalog-card-body">
                <span class="catalog-brand-label"><?= htmlspecialchars($item['brand']) ?></span>
                <h3 class="catalog-product-title"><?= htmlspecialchars($item['name']) ?></h3>
                <div class="catalog-price-row">
                    <strong class="catalog-price-val"><?= formatMoney($rawPrice) ?></strong>
                    <span class="catalog-unit-label">/ <?= htmlspecialchars($item['unit']) ?></span>
                </div>
                <div>
                    <a href="<?= URLROOT; ?>/customer/product_detail/<?= $item['id'] ?>" class="catalog-details-link">View Details</a>
                    <form method="POST" action="<?= URLROOT; ?>/cart/add" class="m-0">
                        <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                        <input type="hidden" name="quantity" value="1">
                        <button type="submit" class="btn catalog-add-cart-btn">Add to Cart</button>
                    </form>
                </div>
            </div>
        </div>
    <?php 
            endforeach;
        endif; 
    ?>

    <div id="catalogEmptyState" class="catalog-empty-state is-hidden">
        <h3 class="catalog-empty-title">No matching products found</h3>
        <p class="catalog-empty-desc">Try adjusting or resetting your selected Category, Brand, Price Range, or search filters.</p>
        <button type="button" id="emptyResetFiltersBtn" class="btn catalog-more-btn">Reset Filters</button>
    </div>

</div>

<script>
(function () {
    const grid = document.getElementById('catalogProductGrid');
    if (!grid) return;

    const categorySelect = document.getElementById('categoryFilter');
    const brandSelect = document.getElementById('brandFilter');
    const priceSelect = document.getElementById('priceFilter');
    const searchInput = document.getElementById('searchFilter');
    const sortSelect = document.getElementById('sortFilter');
    const moreBtn = document.getElementById('moreFiltersBtn');
    const extraRow = document.getElementById('extraFiltersRow');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const emptyResetBtn = document.getElementById('emptyResetFiltersBtn');
    const emptyState = document.getElementById('catalogEmptyState');

    const cards = Array.from(grid.querySelectorAll('.catalog-product-card'));

    function matchesPrice(price, range) {
        if (!range) return true;
        if (Number.isNaN(price)) return false;
        if (range === '0-3') return price < 3;
        if (range === '3-5') return price >= 3 && price <= 5;
        if (range === '5-10') return price > 5 && price <= 10;
        if (range === '10-plus') return price > 10;
        return true;
    }

    function applySort() {
        if (!sortSelect) return;
        const mode = sortSelect.value;
        const sorted = cards.slice().sort(function (a, b) {
            if (mode === 'price-asc') {
                return (parseFloat(a.dataset.price) || 0) - (parseFloat(b.dataset.price) || 0);
            }
            if (mode === 'price-desc') {
                return (parseFloat(b.dataset.price) || 0) - (parseFloat(a.dataset.price) || 0);
            }
            if (mode === 'name-asc') {
                return (a.dataset.name || '').localeCompare(b.dataset.name || '');
            }
            return (parseInt(a.dataset.index, 10) || 0) - (parseInt(b.dataset.index, 10) || 0);
        });
        sorted.forEach(function (card) {
            grid.appendChild(card);
        });
        if (emptyState) {
            grid.appendChild(emptyState);
        }
    }

    function filterProducts() {
        const selectedCategory = (categorySelect ? categorySelect.value : '').trim().toLowerCase();
        const selectedBrand = (brandSelect ? brandSelect.value : '').trim().toLowerCase();
        const selectedPrice = priceSelect ? priceSelect.value : '';
        const query = (searchInput ? searchInput.value : '').trim().toLowerCase();

        let visibleCount = 0;

        cards.forEach(function (card) {
            const cardCategory = (card.dataset.category || '').toLowerCase();
            const cardBrand = (card.dataset.brand || '').toLowerCase();
            const cardPrice = parseFloat(card.dataset.price || '0');
            const cardName = (card.dataset.name || '').toLowerCase();

            const matchCategory = !selectedCategory || cardCategory === selectedCategory;
            const matchBrand = !selectedBrand || cardBrand === selectedBrand;
            const matchPrice = matchesPrice(cardPrice, selectedPrice);
            const matchSearch = !query || cardName.includes(query) || cardBrand.includes(query) || cardCategory.includes(query);

            if (matchCategory && matchBrand && matchPrice && matchSearch) {
                card.classList.remove('is-hidden');
                visibleCount++;
            } else {
                card.classList.add('is-hidden');
            }
        });

        if (emptyState) {
            if (visibleCount === 0) {
                emptyState.classList.remove('is-hidden');
            } else {
                emptyState.classList.add('is-hidden');
            }
        }
    }

    function resetFilters() {
        if (categorySelect) categorySelect.value = '';
        if (brandSelect) brandSelect.value = '';
        if (priceSelect) priceSelect.value = '';
        if (searchInput) searchInput.value = '';
        if (sortSelect) sortSelect.value = 'default';
        applySort();
        filterProducts();
    }

    if (categorySelect) categorySelect.addEventListener('change', filterProducts);
    if (brandSelect) brandSelect.addEventListener('change', filterProducts);
    if (priceSelect) priceSelect.addEventListener('change', filterProducts);
    if (searchInput) searchInput.addEventListener('input', filterProducts);
    if (sortSelect) {
        sortSelect.addEventListener('change', function () {
            applySort();
            filterProducts();
        });
    }

    if (moreBtn && extraRow) {
        moreBtn.addEventListener('click', function () {
            const isHidden = extraRow.classList.toggle('is-hidden');
            moreBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            moreBtn.textContent = isHidden ? 'More Filters' : 'Fewer Filters';
        });
    }

    if (resetBtn) resetBtn.addEventListener('click', resetFilters);
    if (emptyResetBtn) emptyResetBtn.addEventListener('click', resetFilters);
})();
</script>

</main>
<?php require APPROOT . '/Views/shared/footer.php'; ?>
