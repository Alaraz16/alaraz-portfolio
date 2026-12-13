<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$usernameValue = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'time' => time()];
    if (time() - $attempts['time'] > 900) {
        $attempts = ['count' => 0, 'time' => time()];
    }

    $username = trim((string) ($_POST['username'] ?? ''));
    $usernameValue = $username;
    if (!preg_match('/\A[a-zA-Z0-9_.-]{3,80}\z/', $username)) {
        $error = 'Enter a valid administrator username.';
    } else {
        $statement = $pdo->prepare('SELECT id, username, password FROM users WHERE username = :username LIMIT 1');
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();
        if ($attempts['count'] < 8 && $user && password_verify((string) ($_POST['password'] ?? ''), $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $user['id'];
            $_SESSION['admin_username'] = $user['username'];
            unset($_SESSION['login_attempts']);
            header('Location: dashboard.php');
            exit;
        }

        $attempts['count']++;
        $_SESSION['login_attempts'] = $attempts;
        $error = $attempts['count'] >= 8 ? 'Too many attempts. Wait 15 minutes before trying again.' : 'The username or password was not correct.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administrator Login · Earl Crismar B. Alaraz</title>
    <?php theme_bootstrap_script(); ?>
    <link rel="stylesheet" href="../assets/css/admin.css?v=20261214-1">
</head>
<body class="login-page">
<main class="login-shell">
    <section class="login-editorial">
        <?php logo_pull_cord('admin', true); ?>
        <div class="login-editorial-copy">
            <p class="login-kicker"><span></span> PRIVATE ADMINISTRATOR ACCESS</p>
            <h1>Welcome to<br><em>your workspace.</em></h1>
            <p>Manage the details, skills, projects, and experiences that shape your portfolio.</p>
            <div class="login-edition"><span>EARL CRISMAR B. ALARAZ</span><span>PORTFOLIO STUDIO · EST. 2026</span></div>
        </div>
        <span class="login-orbit orbit-one" aria-hidden="true"></span><span class="login-orbit orbit-two" aria-hidden="true"></span>
        <span class="login-side-note" aria-hidden="true">STUDIO / 01</span>
    </section>
    <section class="login-form-panel">
        <div class="login-form-wrap">
            <p class="eyebrow">ADMINISTRATION</p>
            <h2>Sign in.</h2>
            <p class="login-subtitle">Enter your administrator credentials to continue.</p>
            <?php if ($error): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" class="login-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="username">Username</label>
                <input id="username" name="username" value="<?= e($usernameValue) ?>" autocomplete="username" required maxlength="80" autofocus>
                <label for="password">Password</label>
                <div class="password-field"><input id="password" type="password" name="password" autocomplete="current-password" required>
                    <button class="password-toggle" type="button" aria-controls="password" aria-pressed="false">Show</button>
                </div>
                <button class="admin-button login-submit" type="submit">Sign in <span>→</span></button>
            </form>
            <a class="login-return" href="../index.php">← Back to portfolio</a>
            <p class="login-security-note"><span aria-hidden="true">◇</span> This area is restricted to the portfolio administrator.</p>
        </div>
    </section>
</main>
<script src="../assets/js/admin.js?v=20261213-1"></script>
<script src="../assets/js/ui.js?v=20261208-3"></script>
</body>
</html>
