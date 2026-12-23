<?php
$pageCss = ['admin/base', 'admin/settings'];
require APPROOT . '/Views/shared/header.php';
$esc = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$avatarUrl = $data['avatar_url'] ?? '';
$adminName = $data['profile']->name;
$adminEmail = $data['profile']->email;
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1));
$csrf = $esc($data['csrf']);
?>
<header class="content-header">
    <div class="header-left">
        <h2 class="page-title">Settings &amp; Configuration</h2>
        <p class="page-subtitle">Manage your profile and account security.</p>
    </div>
</header>

<?php if (!empty($data['flash'])): ?>
    <?php
    $ft = $data['flash_type'] ?? 'success';
    $fbg = $ft === 'success' ? '#DCFCE7' : ($ft === 'warning' ? '#FFFBEB' : '#FEF2F2');
    $fbd = $ft === 'success' ? '#86EFAC' : ($ft === 'warning' ? '#FDE68A' : '#FECACA');
    $ftx = $ft === 'success' ? '#15803D' : ($ft === 'warning' ? '#D97706' : '#DC2626');
    ?>
    <div class="flash-msg-banner" role="status" style="background:<?= $fbg ?>;border:1px solid <?= $fbd ?>;color:<?= $ftx ?>;">
        <?= $esc($data['flash']) ?>
        <button type="button" aria-label="Dismiss message" onclick="this.parentElement.remove()" class="flash-close-btn" style="color:<?= $ftx ?>;">&times;</button>
    </div>
<?php endif; ?>

<div class="settings-columns">
    <section class="dashboard-card">
        <h3 class="settings-card-title">Profile Information</h3>
        <p class="page-subtitle settings-card-subtitle">Update your profile details and picture.</p>

        <div class="avatar-zone">
            <div class="avatar-wrap">
                <?php if ($avatarUrl): ?>
                    <img src="<?= $esc($avatarUrl) ?>" alt="Profile photo">
                <?php else: ?>
                    <div class="avatar-initials"><?= $esc($adminInitial) ?></div>
                <?php endif; ?>
            </div>
            <div class="avatar-actions-wrap">
                <div class="avatar-actions">
                    <button type="button" class="btn btn-outline-navy btn-sm" id="changePhotoBtn">Upload Photo</button>
                    <?php if ($avatarUrl): ?>
                        <form method="post" action="<?= URLROOT ?>/admin/deleteAvatar" onsubmit="return confirm('Remove your profile picture?')">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <button type="submit" class="btn btn-reject btn-sm">Remove Photo</button>
                        </form>
                    <?php endif; ?>
                </div>
                <p class="settings-field-hint">JPG, PNG, GIF or WebP. Up to 2 MB.</p>
            </div>
        </div>

        <form method="post" action="<?= URLROOT ?>/admin/updateProfile">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <div class="form-field-group">
                <label for="profile-name-input">Full Name</label>
                <input type="text" id="profile-name-input" name="name" value="<?= $esc($adminName) ?>" required maxlength="100" autocomplete="name">
            </div>
            <div class="form-field-group">
                <label for="profile-email-input">Email Address</label>
                <input type="email" id="profile-email-input" name="email" value="<?= $esc($adminEmail) ?>" required maxlength="150" autocomplete="email">
            </div>
            <div class="form-field-group">
                <label for="profile-role-input">Role / Title</label>
                <input type="text" id="profile-role-input" value="System Administrator" disabled>
            </div>
            <div class="form-field-group">
                <label for="profile-password-input">Current Password</label>
                <input type="password" id="profile-password-input" name="profile_password" autocomplete="current-password" aria-describedby="email-password-hint">
                <p class="settings-field-hint" id="email-password-hint">Required only if you change your email address.</p>
            </div>
            <button class="btn btn-navy btn-sm" id="save-profile-btn" type="submit">Save Profile</button>
        </form>
    </section>

    <section class="dashboard-card">
        <h3 class="settings-card-title">Security Settings</h3>
        <p class="page-subtitle settings-card-subtitle">Change the password for your admin account.</p>

        <form method="post" action="<?= URLROOT ?>/admin/updatePassword">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <div class="form-field-group">
                <label for="current-password-input">Current Password</label>
                <input type="password" id="current-password-input" name="current_password" required autocomplete="current-password">
            </div>
            <div class="form-field-group">
                <label for="new-password-input">New Password</label>
                <input type="password" id="new-password-input" name="new_password" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="new-password-hint">
                <p class="settings-field-hint" id="new-password-hint">Use at least 8 characters (maximum 72 bytes).</p>
            </div>
            <div class="form-field-group">
                <label for="confirm-password-input">Confirm New Password</label>
                <input type="password" id="confirm-password-input" name="confirm_password" required minlength="8" maxlength="72" autocomplete="new-password">
            </div>
            <button class="btn btn-navy btn-sm" id="update-security-btn" type="submit">Update Security</button>
        </form>
    </section>
</div>

<div class="admin-footer-note"><?= date('Y') ?> Budget Pilot. All Systems Operational.</div>

<!-- Avatar preview and confirmation. The selected file belongs to the real upload form. -->
<div id="avatarPreviewOverlay" role="dialog" aria-modal="true" aria-labelledby="avatar-preview-title">
    <div class="preview-card">
        <img id="previewImg" alt="Selected profile picture">
        <h4 id="avatar-preview-title">Preview Profile Picture</h4>
        <p>Save this as your new profile picture?</p>
        <div class="preview-actions">
            <button type="button" class="btn btn-cancel btn-sm" id="previewCancel">Cancel</button>
            <button type="button" class="btn btn-navy btn-sm" id="previewConfirm">Save Picture</button>
        </div>
    </div>
</div>

<form method="post" action="<?= URLROOT ?>/admin/uploadAvatar" enctype="multipart/form-data" id="avatarUploadForm" class="avatar-hidden-input">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="file" id="avatarFileInput" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp">
</form>

<script src="<?= URLROOT ?>/public/js/admin/admin.js?v=<?= filemtime(APPROOT . '/../public/js/admin/admin.js') ?>"></script>
<script>
(function () {
    const fileInput = document.getElementById('avatarFileInput');
    const uploadForm = document.getElementById('avatarUploadForm');
    const overlay = document.getElementById('avatarPreviewOverlay');
    const preview = document.getElementById('previewImg');
    const confirmBtn = document.getElementById('previewConfirm');
    const cancelBtn = document.getElementById('previewCancel');
    const changeBtn = document.getElementById('changePhotoBtn');
    const emailInput = document.getElementById('profile-email-input');
    const profilePassword = document.getElementById('profile-password-input');
    const originalEmail = emailInput.value;

    function checkEmailChange() {
        profilePassword.required = emailInput.value.trim() !== originalEmail;
    }
    emailInput.addEventListener('input', checkEmailChange);
    checkEmailChange();

    changeBtn.addEventListener('click', function () { fileInput.click(); });
    function closePreview() {
        overlay.classList.remove('show');
        preview.removeAttribute('src');
        fileInput.value = '';
        changeBtn.focus();
    }
    fileInput.addEventListener('change', function () {
        const file = fileInput.files[0];
        if (!file) return;
        if (!/^image\/(jpeg|png|gif|webp)$/.test(file.type) || file.size > 2 * 1024 * 1024) {
            alert('Choose a JPG, PNG, GIF or WebP image up to 2 MB.');
            fileInput.value = '';
            return;
        }
        const reader = new FileReader();
        reader.onload = function () {
            preview.src = reader.result;
            overlay.classList.add('show');
            cancelBtn.focus();
        };
        reader.onerror = function () {
            alert('The image could not be read. Please try again.');
            fileInput.value = '';
        };
        reader.readAsDataURL(file);
    });
    cancelBtn.addEventListener('click', closePreview);
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay) closePreview();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && overlay.classList.contains('show')) closePreview();
    });
    confirmBtn.addEventListener('click', function () {
        if (!fileInput.files.length) return;
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'Saving…';
        uploadForm.submit();
    });
})();
</script>

<?php require APPROOT . '/Views/shared/footer.php'; ?>
