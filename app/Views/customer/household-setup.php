<?php $pageCss = 'customer/household'; require APPROOT . '/Views/shared/header.php'; ?>

<header class="content-header">
    <div class="header-left">
        <h2 class="page-title">Not assigned to a household</h2>
        <p class="page-subtitle">Budgets, expenses and analytics belong to a household. Create one, or join one you were asked to join.</p>
    </div>
</header>

<?php if (!empty($data['flash'])): ?>
    <p class="household-flash" role="status"><?php echo htmlspecialchars($data['flash']); ?></p>
<?php endif; ?>
<?php if (!empty($data['error'])): ?>
    <p class="household-error-text" role="alert"><?php echo htmlspecialchars($data['error']); ?></p>
<?php endif; ?>

<div class="household-setup-grid">
    <section class="dashboard-card household-table-card">
        <h2 class="household-table-title">Create a household</h2>
        <p>You become the head. You manage the budget and the people in it.</p>
        <form action="<?php echo URLROOT; ?>/customer/household" method="post">
            <input type="hidden" name="action" value="create">
            <div class="household-modal-field">
                <label class="household-modal-label" for="householdName">Household name</label>
                <input type="text" id="householdName" name="name" maxlength="100" required class="household-modal-input">
            </div>
            <button type="submit" class="household-modal-btn-save">Create household</button>
        </form>
    </section>

    <section class="dashboard-card household-table-card">
        <h2 class="household-table-title">Join a household</h2>
        <?php if (!$data['invites']): ?>
            <p>You have no requests yet. Ask the head of the household to add you with your email address.</p>
        <?php else: ?>
            <p>Enter the household code from your <a href="<?php echo URLROOT; ?>/customer/notifications?category=family_invite">notifications</a>.</p>
        <?php endif; ?>
        <?php foreach ($data['invites'] as $invite): ?>
            <form action="<?php echo URLROOT; ?>/customer/household" method="post">
                <input type="hidden" name="action" value="join">
                <input type="hidden" name="id" value="<?php echo (int) $invite['id']; ?>">
                <div class="household-modal-field">
                    <label class="household-modal-label" for="code<?php echo (int) $invite['id']; ?>"><?php echo htmlspecialchars($invite['household']); ?> (from <?php echo htmlspecialchars($invite['head']); ?>)</label>
                    <input type="text" id="code<?php echo (int) $invite['id']; ?>" name="code" maxlength="12" required autocomplete="off" placeholder="ABCD-2345" class="household-modal-input">
                </div>
                <button type="submit" class="household-modal-btn-save">Join household</button>
            </form>
        <?php endforeach; ?>
    </section>
</div>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
