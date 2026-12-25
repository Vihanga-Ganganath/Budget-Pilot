<?php
$pageCss = 'customer/settings';
require APPROOT . '/Views/shared/header.php';
$esc = static fn($text) => htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$action = URLROOT . '/customer/settings';
?>
<div class="customer-settings">
    <header class="content-header">
        <div>
            <h1 class="page-title">Settings</h1>
            <p class="page-subtitle">Manage your profile and password.</p>
        </div>
    </header>
    <?php if ($data['flash']): ?>
        <p class="settings-message <?= $data['flash_type'] === 'error' ? 'is-error' : '' ?>" role="status"><?= $esc($data['flash']) ?></p>
    <?php endif; ?>
    <div class="settings-columns">
        <section class="dashboard-card">
            <h2>Profile Information</h2>
            <p class="page-subtitle">Update your profile details and picture.</p>
            <form class="avatar-zone" method="post" action="<?= $action ?>" enctype="multipart/form-data" id="photoForm">
                <input type="hidden" name="form" value="photo">
                <input hidden type="file" name="photo" accept="image/jpeg,image/png,image/gif,image/webp">
                <div class="avatar-wrap">
                    <?php if (!empty($data['photo'])): ?>
                        <img src="<?= $esc($data['photo']) ?>" alt="Profile photo">
                    <?php else: ?>
                        <?= $esc(mb_strtoupper(mb_substr(trim($data['name']), 0, 1))) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <button type="button" class="btn photo-outline" id="choosePhoto" aria-describedby="photoHint">Upload Photo</button>
                    <small id="photoHint">JPG, PNG, GIF or WebP. Up to 2 MB.</small>
                    <small id="photoError" role="alert"></small>
                </div>
                <dialog class="photo-preview" aria-labelledby="previewTitle">
                    <img alt="Selected profile picture">
                    <h2 id="previewTitle">Preview Profile Picture</h2>
                    <p>Save this as your new profile picture?</p>
                    <button type="button" class="btn photo-outline" autofocus>Cancel</button>
                    <button type="submit" class="btn">Save Picture</button>
                </dialog>
            </form>
            <form method="post" action="<?= $action ?>">
                <input type="hidden" name="form" value="profile">
                <div class="form-field-group">
                    <label for="name">Full Name</label>
                    <input id="name" name="name" type="text" value="<?= $esc($data['name']) ?>" autocomplete="name" maxlength="100" required>
                </div>
                <div class="form-field-group">
                    <label for="email">Email Address</label>
                    <input id="email" type="email" value="<?= $esc($data['email']) ?>" readonly>
                </div>
                <button class="btn btn-sm" type="submit">Save Profile</button>
            </form>
        </section>
        <section class="dashboard-card" id="passwordCard">
            <h2>Change Password</h2>
            <p class="page-subtitle">Enter your current password to choose a new one.</p>
            <form method="post" action="<?= $action ?>">
                <input type="hidden" name="form" value="password">
                <div class="form-field-group">
                    <label for="current_password">Current Password</label>
                    <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                </div>
                <div class="form-field-group">
                    <label for="new_password">New Password</label>
                    <input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required aria-describedby="password-help">
                    <small id="password-help">Use at least 8 characters and no more than 72 bytes.</small>
                </div>
                <div class="form-field-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                </div>
                <button class="btn btn-sm" type="submit">Update Password</button>
            </form>
        </section>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('photoForm');
    const input = form.elements.photo;
    const choose = document.getElementById('choosePhoto');
    const error = document.getElementById('photoError');
    const dialog = form.querySelector('dialog');
    const preview = dialog.querySelector('img');
    const save = dialog.querySelector('[type="submit"]');
    const types = {jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp'};

    choose.addEventListener('click', () => input.click());
    input.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) return;
        const extension = file.name.toLowerCase().split('.').pop();
        if (!file.name.includes('.') || types[extension] !== file.type || !file.size || file.size > 2 * 1024 * 1024) {
            error.textContent = 'Choose a JPG, PNG, GIF or WebP image up to 2 MB.';
            input.value = '';
            return;
        }
        error.textContent = '';
        save.disabled = true;
        preview.src = URL.createObjectURL(file);
        dialog.showModal();
    });
    preview.addEventListener('load', () => { save.disabled = false; });
    preview.addEventListener('error', () => {
        error.textContent = 'The image could not be read. Please choose another photo.';
        dialog.close();
    });
    dialog.querySelector('[type="button"]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right ||
            event.clientY < box.top || event.clientY > box.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
        URL.revokeObjectURL(preview.src);
        preview.removeAttribute('src');
        input.value = '';
        choose.focus();
    });
    form.addEventListener('submit', event => {
        if (!dialog.open || save.disabled || !input.files.length) {
            event.preventDefault();
            return;
        }
        save.disabled = true;
        save.textContent = 'Saving…';
    });
})();
</script>
<?php require APPROOT . '/Views/shared/footer.php'; ?>
