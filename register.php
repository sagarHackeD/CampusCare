<?php
require_once __DIR__ . '/functions.php';

if (!empty($_SESSION['user'])) {
    header('Location: ' . ($_SESSION['user']['role'] === 'official' ? 'official.php' : 'index.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        $error = 'Enter your name, a valid email, and a password of at least 6 characters.';
    } else {
        $check = db()->prepare('SELECT id FROM users WHERE email = ?');
        $check->execute([$email]);

        if ($check->fetch()) {
            $error = 'An account with that email already exists.';
        } else {
            $insert = db()->prepare(
                'INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)'
            );
            $insert->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            set_flash('Account created. You can now sign in.');
            header('Location: login.php');
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account · CampusCare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">
<main class="auth-card">
    <a class="brand" href="login.php"><span class="brand-mark">C</span> CampusCare</a>
    <p class="eyebrow">COMMUNITY PORTAL</p>
    <h1>Create your account</h1>
    <p class="muted">Report campus issues and follow their progress.</p>
    <?php if ($error !== ''): ?><div class="notice error"><?= h($error) ?></div><?php endif; ?>
    <?php show_flash(); ?>
    <form method="post" class="form-stack">
        <label>Full name<input name="full_name" required maxlength="100" value="<?= h($_POST['full_name'] ?? '') ?>"></label>
        <label>Email address<input name="email" type="email" required maxlength="190" value="<?= h($_POST['email'] ?? '') ?>"></label>
        <label>Password<input name="password" type="password" required minlength="6"></label>
        <button class="button primary full-width" type="submit">Create account</button>
    </form>
    <p class="auth-footer">Already registered? <a href="login.php">Sign in</a></p>
</main>
</body>
</html>
