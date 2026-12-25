<?php
$portal = $isSupplier ? 'supplier' : 'customer';
$title = $isSupplier ? 'Register your business' : 'Create your account';
$nameKey = $isSupplier ? 'company_name' : 'name';
$escape = static fn($value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title ?> - Budget Pilot</title>
    <link rel="icon" href="<?= URLROOT ?>/public/assets/logos/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Outfit:wght@500;600;700&amp;display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= URLROOT ?>/public/css/shared/common.css?v=<?= filemtime(APPROOT . '/../public/css/shared/common.css') ?>">
    <link rel="stylesheet" href="<?= URLROOT ?>/public/css/shared/create-account.css?v=<?= filemtime(APPROOT . '/../public/css/shared/create-account.css') ?>">
    <script defer src="<?= URLROOT ?>/public/js/shared/register.js?v=<?= filemtime(APPROOT . '/../public/js/shared/register.js') ?>"></script>
</head>
<body class="signup signup--<?= $portal ?>">
    <?php $signupImage = $isSupplier ? 'supplier-register.jpeg' : 'customer-register.jpeg'; ?>
    <div class="left_screen" aria-hidden="true">
        <img src="<?= URLROOT ?>/public/assets/logos/<?= $signupImage ?>" alt="" decoding="async">
    </div>
    <main class="right_screen">
        <div class="signup-card">
            <a class="signup-brand" href="<?= URLROOT ?>/" aria-label="Budget Pilot home">
                <img src="<?= URLROOT ?>/public/assets/logos/budget-pilot-mark.png" width="32" height="32" alt="">
                Budget Pilot
            </a>
            <h1><?= $title ?></h1>
            <p class="signup-intro"><?= $isSupplier
                ? 'An admin will review your application before you can sign in.'
                : 'After signing in, you can create or join a household.' ?></p>
            <?php if ($data['errors']): ?>
                <div class="signup-errors" role="alert">
                    <?php foreach ($data['errors'] as $error): ?>
                        <p><?= $escape($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form method="post" action="<?= URLROOT ?>/<?= $portal ?>/register">
                <div>
                    <label for="signup-name"><?= $isSupplier ? 'Company or brand name' : 'Full name' ?></label>
                    <input id="signup-name" name="<?= $nameKey ?>" autocomplete="<?= $isSupplier ? 'organization' : 'name' ?>"
                           value="<?= $escape($data[$nameKey]) ?>" maxlength="100" required>
                </div>
                <div>
                    <label for="email"><?= $isSupplier ? 'Business email' : 'Email address' ?></label>
                    <input id="email" type="email" name="email" autocomplete="email" maxlength="150" value="<?= $escape($data['email']) ?>" required>
                </div>
                <?php if ($isSupplier): ?>
                    <div>
                        <label for="description">Business description <span>(optional)</span></label>
                        <textarea id="description" name="description" rows="2"><?= $escape($data['description']) ?></textarea>
                    </div>
                <?php endif; ?>
                <?php foreach (['password' => 'Password', 'password_confirm' => 'Confirm password'] as $key => $label): ?>
                    <div>
                        <label for="<?= $key ?>"><?= $label ?></label>
                        <div class="signup-password">
                            <input type="password" id="<?= $key ?>" name="<?= $key ?>" minlength="8" required
                                   autocomplete="new-password" aria-describedby="<?= $key ?>-hint">
                            <button type="button" hidden aria-controls="<?= $key ?>" aria-label="Show <?= strtolower($label) ?>">Show</button>
                        </div>
                        <small id="<?= $key ?>-hint" aria-live="polite"><?= $key === 'password' ? 'Use at least 8 characters.' : '' ?></small>
                    </div>
                <?php endforeach; ?>
                <button type="submit"><?= $isSupplier ? 'Submit application' : 'Create account' ?></button>
            </form>
            <p class="signup-login">Already have an account? <a href="<?= URLROOT ?>/<?= $portal ?>/login">Sign in</a></p>
        </div>
    </main>
</body>
</html>
