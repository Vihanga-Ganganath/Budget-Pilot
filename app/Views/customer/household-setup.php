<?php $pageCss = 'customer/household'; require APPROOT . '/Views/shared/header.php'; ?>

<header class="content-header">
    <div class="header-left">
        <h2 class="page-title">Create or join a household</h2>
        <p class="page-subtitle">Budgets, expenses and analytics belong to a household. You are not in one yet.</p>
    </div>
</header>

<?php if (!empty($data['error'])): ?>
    <p class="household-error-text" role="alert"><?php echo htmlspecialchars($data['error']); ?></p>
<?php endif; ?>

<div class="household-setup-grid">
    <section class="dashboard-card household-table-card">
        <h2 class="household-table-title">Create a household</h2>
        <p class="household-role-note">You become the account holder. You manage the budget and the people in it.</p>
        <form action="<?php echo URLROOT; ?>/customer/householdSetup" method="post">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="household_csrf" value="<?php echo htmlspecialchars($_SESSION['household_csrf']); ?>">
            <div class="household-modal-field">
                <label class="household-modal-label" for="householdName">Household name</label>
                <input type="text" id="householdName" name="name" maxlength="100" required value="<?php echo htmlspecialchars($data['name']); ?>" class="household-modal-input">
            </div>
            <button type="submit" class="household-modal-btn-save">Create household</button>
        </form>
    </section>

    <section class="dashboard-card household-table-card">
        <h2 class="household-table-title">Join a household</h2>
        <p class="household-role-note">Ask the account holder for the code on their Household page. You join as a member.</p>
        <form action="<?php echo URLROOT; ?>/customer/householdSetup" method="post">
            <input type="hidden" name="action" value="join">
            <input type="hidden" name="household_csrf" value="<?php echo htmlspecialchars($_SESSION['household_csrf']); ?>">
            <div class="household-modal-field">
                <label class="household-modal-label" for="householdCode">Household code</label>
                <input type="text" id="householdCode" name="code" maxlength="12" required autocomplete="off" placeholder="ABCD-2345" value="<?php echo htmlspecialchars($data['code']); ?>" class="household-modal-input">
            </div>
            <button type="submit" class="household-modal-btn-save">Join household</button>
        </form>
    </section>
</div>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
