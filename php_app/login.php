<?php
require_once __DIR__ . '/functions.php';

if (!empty($_SESSION['user'])) {
    header('Location: ' . ($_SESSION['user']['role'] === 'official' ? 'official.php' : 'index.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $query = db()->prepare('SELECT id, full_name, email, password_hash, role FROM users WHERE email = ?');
    $query->execute([$email]);
    $user = $query->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => $user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
        header('Location: ' . ($user['role'] === 'official' ? 'official.php' : 'index.php'));
        exit;
    }

    $error = 'Email or password is incorrect.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · CampusCare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">
<main class="auth-card">
    <a class="brand" href="login.php"><span class="brand-mark">C</span> CampusCare</a>
    <p class="eyebrow">CAMPUS SERVICE DESK</p>
    <h1>Welcome back</h1>
    <p class="muted">Sign in to report an issue or manage campus requests.</p>
    <?php if ($error !== ''): ?><div class="notice error"><?= h($error) ?></div><?php endif; ?>
    <?php show_flash(); ?>
    <form method="post" class="form-stack">
        <label>Email address<input name="email" type="email" required value="<?= h($_POST['email'] ?? '') ?>"></label>
        <label>Password<input name="password" type="password" required></label>
        <button class="button primary full-width" type="submit">Sign in</button>
    </form>
    <p class="auth-footer">New here? <a href="register.php">Create an account</a></p>
</main>
</body>
</html>
