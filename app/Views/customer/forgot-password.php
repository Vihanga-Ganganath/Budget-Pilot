<?php
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$step = $data['step'];
$role = $data['role'];
$action = $escape(URLROOT . '/' . $data['path']);
$login = $escape(URLROOT . '/' . $role . '/login');
$titles = [
    'email' => 'Forgot password?',
    'verify' => 'Verify your email',
    'code' => 'Check your email',
    'password' => 'Choose a new password'
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $titles[$step] ?> - Budget Pilot</title>
    <link rel="icon" href="<?= URLROOT ?>/public/assets/logos/favicon.png">
    <link rel="stylesheet" href="<?= URLROOT ?>/public/css/shared/common.css?v=<?= filemtime(APPROOT . '/../public/css/shared/common.css') ?>">
    <link rel="stylesheet" href="<?= URLROOT ?>/public/css/shared/create-account.css?v=<?= filemtime(APPROOT . '/../public/css/shared/create-account.css') ?>">
</head>
<body class="signup email-challenge">
    <main class="right_screen">
        <section class="signup-card">
            <a href="<?= URLROOT ?>/" class="signup-brand">
                <img src="<?= URLROOT ?>/public/assets/logos/budget-pilot-mark.png" alt="" width="32" height="32">
                Budget Pilot
            </a>
            <h1><?= $titles[$step] ?></h1>
            <p class="signup-intro">
                <?php if ($step === 'email'): ?>
                    Enter the email for your <?= $escape($role) ?> account to request a password reset code.
                <?php elseif ($step === 'password'): ?>
                    Use at least 8 characters and no more than 72 bytes.
                <?php else: ?>
                    Use the latest code within 5 minutes. You have five attempts.
                    <?php if ($step === 'verify' && $role === 'supplier'): ?>Supplier access also requires admin approval.<?php endif; ?>
                <?php endif; ?>
            </p>
            <?php if ($data['notice']): ?><p class="otp-notice" role="status"><?= $escape($data['notice']) ?></p><?php endif; ?>
            <?php if ($data['error']): ?><p class="signup-errors" role="alert"><?= $escape($data['error']) ?></p><?php endif; ?>
            <form method="post" action="<?= $action ?>">
                <?php if ($step === 'email'): ?>
                    <div>
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" autocomplete="email" maxlength="150" required>
                    </div>
                    <button type="submit" name="action" value="request">Send reset code</button>
                <?php elseif ($step === 'password'): ?>
                    <div>
                        <label for="new">New password</label>
                        <input type="password" id="new" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required>
                    </div>
                    <div>
                        <label for="confirm">Confirm new password</label>
                        <input type="password" id="confirm" name="confirm_password" minlength="8" maxlength="72" autocomplete="new-password" required>
                    </div>
                    <button type="submit" name="action" value="change">Change password</button>
                <?php else: ?>
                    <div>
                        <label for="otp">Six-digit email code</label>
                        <input type="text" id="otp" name="otp" autocomplete="one-time-code" inputmode="numeric"
                               pattern="[0-9]{6}" maxlength="6" required>
                    </div>
                    <button type="submit" name="action" value="verify"><?= $step === 'verify' ? 'Verify email' : 'Verify reset code' ?></button>
                <?php endif; ?>
            </form>
            <?php if ($step !== 'email'): ?>
                <form method="post" class="otp-actions" action="<?= $action ?>">
                    <?php if ($step !== 'password'): ?>
                        <button type="submit" name="action" value="resend">Resend code</button>
                    <?php endif; ?>
                    <?php if ($step !== 'verify'): ?>
                        <button type="submit" name="action" value="restart">Start again</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
            <p class="signup-login"><a href="<?= $login ?>">Back to sign in</a></p>
        </section>
    </main>
</body>
</html>
