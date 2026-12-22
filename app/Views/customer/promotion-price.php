<?php if (!empty($offerRow['discount_label'])): ?>
    <span class="bp-offer">
        <?php if ($offerRow['discount_total'] > 0): ?>
            <del><?= formatMoney($offerRow['original_price']) ?></del>
        <?php endif; ?>
        <span class="bp-offer-label" title="<?= htmlspecialchars($offerRow['promotion_name'] ?? '') ?>">
            <?= htmlspecialchars($offerRow['discount_label']) ?>
        </span>
        <?php if ($offerRow['bundle_size']): ?>
            <small><?= $offerRow['discount_total'] > 0 ? 'Average per pack' : 'Add ' . (int)$offerRow['bundle_size'] . ' packs in total' ?></small>
        <?php endif; ?>
    </span>
<?php endif; ?>
