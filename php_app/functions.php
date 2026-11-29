<?php
require_once __DIR__ . '/config.php';

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function require_login(): void
{
    if (empty($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
}

function require_role(string $role): void
{
    require_login();

    if ($_SESSION['user']['role'] !== $role) {
        header('Location: ' . ($_SESSION['user']['role'] === 'official' ? 'official.php' : 'index.php'));
        exit;
    }
}

function set_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function show_flash(): void
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="notice ' . h($flash['type']) . '">' . h($flash['message']) . '</div>';
    }
}

function save_upload(string $field): ?string
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The photo could not be uploaded. Please try again.');
    }

    if ($_FILES[$field]['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Photos must be smaller than 5 MB.');
    }

    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$field]['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensions[$mimeType])) {
        throw new RuntimeException('Please upload a JPG, PNG, or WebP image.');
    }

    $uploadDirectory = __DIR__ . '/uploads';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0775, true)) {
        throw new RuntimeException('The upload folder could not be created.');
    }

    $filename = bin2hex(random_bytes(12)) . '.' . $extensions[$mimeType];
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $uploadDirectory . '/' . $filename)) {
        throw new RuntimeException('The photo could not be saved.');
    }

    return 'uploads/' . $filename;
}

function status_name(string $status): string
{
    return ucfirst(str_replace('_', ' ', $status));
}

function display_date(string $date): string
{
    return date('M j, Y · g:i a', strtotime($date));
}
