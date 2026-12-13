<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$statement = $pdo->prepare('SELECT id, username, password FROM users WHERE id = :id LIMIT 1');
$statement->execute(['id' => $_SESSION['admin_id']]);
$admin = $statement->fetch();
if (!$admin) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$error = '';
$formUsername = $admin['username'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $formUsername = trim((string) ($_POST['username'] ?? ''));
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!preg_match('/\A[a-zA-Z0-9_.-]{3,80}\z/', $formUsername)) {
        $error = 'Username must be 3–80 characters and use only letters, numbers, dots, dashes, or underscores.';
    } elseif (!password_verify($currentPassword, $admin['password'])) {
        $error = 'The current password is incorrect.';
    } elseif ($newPassword !== '' && (strlen($newPassword) < 12 || strlen($newPassword) > 72)) {
        $error = 'A new password must be between 12 and 72 bytes long.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'The new password and confirmation do not match.';
    } else {
        $duplicate = $pdo->prepare('SELECT id FROM users WHERE username = :username AND id <> :id LIMIT 1');
        $duplicate->execute(['username' => $formUsername, 'id' => $admin['id']]);
        if ($duplicate->fetch()) {
            $error = 'That username is already in use.';
        } else {
            $passwordHash = $newPassword === '' ? $admin['password'] : password_hash($newPassword, PASSWORD_DEFAULT);
            $update = $pdo->prepare('UPDATE users SET username = :username, password = :password WHERE id = :id');
            $update->execute([
                'username' => $formUsername,
                'password' => $passwordHash,
                'id' => $admin['id'],
            ]);
            session_regenerate_id(true);
            $_SESSION['admin_username'] = $formUsername;
            flash('success', 'Administrator account updated.');
            header('Location: account.php');
            exit;
        }
    }
}

admin_header('Account');
?>
<section class="page-heading"><p class="eyebrow">SECURE YOUR WORKSPACE</p><h1>Account management</h1><p>Change your administrator username or password. Your current password is required for every update.</p></section>
<?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
<section class="panel account-panel">
    <h2>Administrator credentials</h2>
    <form class="admin-form" method="post" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="form-grid">
            <label>Username<input name="username" value="<?= e($formUsername) ?>" required minlength="3" maxlength="80" autocomplete="username"></label>
            <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
            <label>New password <span class="field-hint">Leave blank to keep your current password</span><input type="password" name="new_password" minlength="12" maxlength="72" autocomplete="new-password"></label>
            <label>Confirm new password<input type="password" name="confirm_password" minlength="12" maxlength="72" autocomplete="new-password"></label>
        </div>
        <p class="account-security-note">New passwords must be 12–72 bytes long. Passwords are stored as secure hashes and are never displayed.</p>
        <button class="admin-button" type="submit">Update account <span>→</span></button>
    </form>
</section>
<?php admin_footer(); ?>
