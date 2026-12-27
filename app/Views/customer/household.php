<?php $pageCss = 'customer/household'; require APPROOT . '/Views/shared/header.php'; ?>
<?php
$sum    = $data['summary'];
$isHead = $data['is_head'];
?>

<header class="content-header">
    <div class="header-left">
        <h2 class="page-title">Household Management</h2>
        <p class="page-subtitle">Manage family members and view combined spending.</p>
    </div>
    <div class="header-right">
        <?php if ($isHead): ?>
            <a href="<?php echo URLROOT; ?>/customer/household?add=1" class="household-btn-add">+ Add Member</a>
        <?php endif; ?>
    </div>
</header>

<?php if (!empty($data['flash'])): ?>
    <p class="household-flash" role="status"><?php echo htmlspecialchars($data['flash']); ?></p>
<?php endif; ?>
<?php if (!empty($data['error'])): ?>
    <p class="household-error-text" role="alert"><?php echo htmlspecialchars($data['error']); ?></p>
<?php endif; ?>

<!-- Summary Cards (this month) -->
<section class="household-summary-grid">
    <div class="dashboard-card household-stat-card">
        <h3 class="household-stat-label">Household Budget</h3>
        <div class="household-stat-value is-primary"><?php echo formatMoney($sum['budget']); ?></div>
    </div>
    <div class="dashboard-card household-stat-card">
        <h3 class="household-stat-label">Spent by Everyone</h3>
        <div class="household-stat-value"><?php echo formatMoney($sum['spent']); ?></div>
    </div>
    <div class="dashboard-card household-stat-card">
        <h3 class="household-stat-label">Left This Month</h3>
        <div class="household-stat-value <?php echo $sum['left'] < 0 ? 'is-over' : 'is-ok'; ?>"><?php echo formatMoney($sum['left']); ?></div>
    </div>
</section>

<!-- People in the household, then requests that are still waiting -->
<section class="dashboard-card household-table-card">
    <h2 class="household-table-title">People in this household</h2>
    <div class="household-table-wrap">
        <table class="household-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data['members'] as $m): ?>
                    <?php $isMe = ($m['id'] == $_SESSION['user_id']); ?>
                    <tr>
                        <td class="cell-name"><?php echo htmlspecialchars($m['name']) . ($isMe ? ' (You)' : ''); ?></td>
                        <td><?php echo htmlspecialchars($m['email']); ?></td>
                        <td><?php echo $m['household_role'] === 'head' ? '<strong>Head</strong>' : 'Member'; ?></td>
                        <td class="text-right">
                            <?php if ($isMe): ?>
                                <!-- your own details are edited in Settings -->
                                <a href="<?php echo URLROOT; ?>/customer/settings" class="household-btn-edit">Edit</a>
                            <?php elseif ($isHead): ?>
                                <form action="<?php echo URLROOT; ?>/customer/household" method="post" class="household-inline-form"
                                      onsubmit="return confirm('Remove this person from the household? Their account and past records are kept.');">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                                    <button type="submit" class="btn household-btn-remove">Remove</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php foreach ($data['invites'] as $invite): ?>
                    <tr>
                        <td class="cell-name"><?php echo htmlspecialchars($invite['name']); ?></td>
                        <td><?php echo htmlspecialchars($invite['email']); ?></td>
                        <td>Request pending</td>
                        <td class="text-right">
                            <form action="<?php echo URLROOT; ?>/customer/household" method="post" class="household-inline-form">
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="id" value="<?php echo (int) $invite['id']; ?>">
                                <button type="submit" class="btn household-btn-remove">Cancel</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($isHead): ?>
        <p class="household-code-row">Household code: <strong class="household-code"><?php echo htmlspecialchars($data['join_code']); ?></strong></p>
        <p>People you add get this code in their notifications. It only works for them.</p>
    <?php else: ?>
        <p>Only the head can add or remove people.</p>
    <?php endif; ?>
</section>

<!-- Add Member form (opens with ?add=1) -->
<?php if ($isHead && isset($_GET['add'])): ?>
<div class="modal household-modal-overlay">
    <div class="household-modal-box">
        <h2 class="household-modal-title">Add Member</h2>
        <form action="<?php echo URLROOT; ?>/customer/household" method="post">
            <input type="hidden" name="action" value="invite">
            <div class="household-modal-field">
                <label class="household-modal-label" for="inviteEmail">Email address of their Budget Pilot account</label>
                <input type="email" id="inviteEmail" name="email" maxlength="150" required placeholder="name@example.com" class="household-modal-input">
            </div>
            <div class="household-modal-btn-row">
                <a href="<?php echo URLROOT; ?>/customer/household" class="household-modal-btn-cancel">Cancel</a>
                <button type="submit" class="household-modal-btn-save">Send request</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
