<?php
$lists = $data['lists'];
$escapeList = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$listEndpoint = URLROOT . '/cart/savedList';
$listFields = static function (string $action, int $id = 0) use ($escapeList) { ?>
    <input type="hidden" name="cart_csrf" value="<?= $escapeList($_SESSION['cart_csrf']) ?>">
    <input type="hidden" name="action" value="<?= $escapeList($action) ?>">
    <input type="hidden" name="list_id" value="<?= $id ?>">
<?php }; ?>
<div class="saved-lists">
    <?php foreach (['mine' => 'My Saved Lists', 'received' => 'Shared with Me'] as $section => $title):
        $mine = $section === 'mine'; ?>
        <section class="dashboard-card">
            <h3><?= $title ?> <span><?= count($lists[$section]) ?></span></h3>
            <?php if ($mine): ?>
                <p>Save your current cart privately. Choose who can see it later.</p>
                <form class="list-row" method="post" action="<?= $listEndpoint ?>">
                    <?php $listFields('save'); ?>
                    <input type="text" name="name" aria-label="New list name" placeholder="e.g. Weekly groceries" maxlength="150" required>
                    <button class="list-primary" <?= !$items ? 'disabled' : '' ?>>Save cart</button>
                </form>
            <?php else: ?>
                <p>Adding a list combines quantities with your cart at current prices.</p>
            <?php endif; ?>
            <?php if (!$lists[$section]): ?>
                <p class="list-empty"><?= $mine ? 'No saved lists yet.' : 'No household members have shared a list with you yet.' ?></p>
            <?php endif; ?>
            <?php foreach ($lists[$section] as $id => $list): ?>
                <article>
                    <div class="list-row">
                        <h4><?= $escapeList($list['name']) ?></h4>
                        <?php if (!$mine): ?><span class="list-owner">Owner · <?= $escapeList($list['owner']) ?></span><?php endif; ?>
                    </div>
                    <?php if ($mine): ?>
                        <p><?= $list['recipients'] ? 'Shared with ' . $escapeList(implode(', ', $list['recipients'])) : 'Private' ?></p>
                    <?php endif; ?>
                    <details>
                        <summary>View items (<?= count($list['items']) ?>)</summary>
                        <?php foreach ($list['items'] as [$product, $qty]): ?>
                            <div class="list-row"><?= $escapeList($product) ?><b>× <?= $qty ?></b></div>
                        <?php endforeach; ?>
                    </details>
                    <?php if ($mine): ?>
                        <details>
                            <summary>Share with</summary>
                            <form method="post" action="<?= $listEndpoint ?>">
                                <?php $listFields('share', $id); ?>
                                <?php foreach ($lists['members'] as $member => $label): ?>
                                    <label><input type="checkbox" name="members[]" value="<?= (int)$member ?>"
                                        <?= isset($list['recipients'][$member]) ? 'checked' : '' ?>> <?= $escapeList($label) ?></label>
                                <?php endforeach; ?>
                                <p><?= $lists['members'] ? 'Uncheck everyone and save to make this list private.' : 'No other active household members.' ?></p>
                                <button class="list-primary">Save sharing</button>
                            </form>
                        </details>
                        <details>
                            <summary>Rename</summary>
                            <form class="list-row" method="post" action="<?= $listEndpoint ?>">
                                <?php $listFields('rename', $id); ?>
                                <input type="text" aria-label="List name" name="name" value="<?= $escapeList($list['name']) ?>" maxlength="150" required>
                                <button>Save name</button>
                            </form>
                        </details>
                    <?php endif; ?>
                    <div class="list-row">
                        <form method="post" action="<?= $listEndpoint ?>">
                            <?php $listFields('load', $id); ?>
                            <button class="list-primary" <?= !$list['items'] ? 'disabled' : '' ?>>Add to cart</button>
                        </form>
                        <?php if ($mine): ?>
                            <form method="post" action="<?= $listEndpoint ?>" onsubmit="return confirm('Delete this saved list for everyone?')">
                                <?php $listFields('delete', $id); ?>
                                <button class="list-delete">Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
