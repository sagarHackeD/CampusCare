<?php
require_once __DIR__ . '/functions.php';
require_role('official');

$statuses = [
    'acknowledged' => 'Acknowledged',
    'in_progress' => 'In progress',
    'resolved' => 'Resolved',
    'rejected' => 'Rejected',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $complaintId = (int) ($_POST['complaint_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $message = trim($_POST['message'] ?? '');

    if (!isset($statuses[$status]) || $message === '') {
        set_flash('Choose a status and add an update message.', 'error');
    } else {
        $exists = db()->prepare('SELECT id FROM complaints WHERE id = ?');
        $exists->execute([$complaintId]);

        if (!$exists->fetch()) {
            set_flash('That complaint could not be found.', 'error');
        } else {
            try {
                $photoPath = save_upload('photo');
                $updateComplaint = db()->prepare('UPDATE complaints SET status = ? WHERE id = ?');
                $updateComplaint->execute([$status, $complaintId]);

                $insertUpdate = db()->prepare(
                    'INSERT INTO complaint_updates (complaint_id, official_id, status, message, photo_path)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $insertUpdate->execute([
                    $complaintId,
                    (int) $_SESSION['user']['id'],
                    $status,
                    $message,
                    $photoPath,
                ]);
                set_flash('Complaint #' . $complaintId . ' has been updated.');
            } catch (RuntimeException $exception) {
                set_flash($exception->getMessage(), 'error');
            }
        }
    }

    header('Location: official.php');
    exit;
}

$complaints = db()->query(
    'SELECT c.*, u.full_name AS reporter_name, u.email AS reporter_email
     FROM complaints c JOIN users u ON u.id = c.user_id
     ORDER BY FIELD(c.status, "submitted", "acknowledged", "in_progress", "resolved", "rejected"),
              c.created_at DESC'
)->fetchAll();

$allUpdates = db()->query(
    'SELECT * FROM complaint_updates ORDER BY created_at ASC'
)->fetchAll();
$updatesByComplaint = [];
foreach ($allUpdates as $update) {
    $updatesByComplaint[$update['complaint_id']][] = $update;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Official dashboard · CampusCare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="official.php"><span class="brand-mark">C</span> CampusCare <span class="portal-label">OFFICIAL PORTAL</span></a>
    <nav><span class="welcome">Hi, <?= h($_SESSION['user']['full_name']) ?></span><a class="nav-link" href="logout.php">Sign out</a></nav>
</header>
<main class="page-shell">
    <section class="page-heading">
        <div><p class="eyebrow">SERVICE TEAM</p><h1>Complaint dashboard</h1><p class="muted">Review reports and keep the community informed.</p></div>
        <div class="official-count"><strong><?= count($complaints) ?></strong><span>total requests</span></div>
    </section>
    <?php show_flash(); ?>
    <?php if (!$complaints): ?>
        <div class="empty-state"><span class="empty-icon">⌁</span><h3>Nothing to work on yet</h3><p>New community complaints will appear here.</p></div>
    <?php endif; ?>
    <section class="official-list">
        <?php foreach ($complaints as $complaint): ?>
            <article class="official-card">
                <div class="official-card-main">
                    <div class="card-topline"><span class="reference">REQUEST #<?= (int) $complaint['id'] ?> · <?= h($complaint['category']) ?></span><span class="status status-<?= h($complaint['status']) ?>"><?= h(status_name($complaint['status'])) ?></span></div>
                    <h2><?= h($complaint['title']) ?></h2>
                    <p><?= h($complaint['description']) ?></p>
                    <div class="meta-row"><span>⌖ <?= h($complaint['location']) ?></span><span>Reported by <?= h($complaint['reporter_name']) ?></span></div>
                    <p class="card-date"><?= h($complaint['reporter_email']) ?> · <?= h(display_date($complaint['created_at'])) ?></p>
                    <?php if ($complaint['photo_path']): ?><a href="<?= h($complaint['photo_path']) ?>" target="_blank" rel="noopener"><img class="complaint-photo" src="<?= h($complaint['photo_path']) ?>" alt="Photo attached to complaint"></a><?php endif; ?>
                    <?php if ($complaint['latitude'] !== null && $complaint['longitude'] !== null): ?>
                        <a class="map-link" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= h($complaint['latitude']) ?>&mlon=<?= h($complaint['longitude']) ?>#map=18/<?= h($complaint['latitude']) ?>/<?= h($complaint['longitude']) ?>">View GPS location ↗</a>
                    <?php endif; ?>
                    <?php if (!empty($updatesByComplaint[$complaint['id']])): ?>
                        <div class="official-history"><strong>Update history</strong>
                            <?php foreach ($updatesByComplaint[$complaint['id']] as $update): ?>
                                <p><span class="history-status"><?= h(status_name($update['status'])) ?></span> · <?= h($update['message']) ?> <time><?= h(display_date($update['created_at'])) ?></time>
                                    <?php if ($update['photo_path']): ?><a href="<?= h($update['photo_path']) ?>" target="_blank" rel="noopener">View photo</a><?php endif; ?>
                                </p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <form method="post" enctype="multipart/form-data" class="official-update">
                    <input type="hidden" name="complaint_id" value="<?= (int) $complaint['id'] ?>">
                    <p class="eyebrow">POST AN UPDATE</p>
                    <label>Status
                        <select name="status" required>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?= h($value) ?>" <?= $complaint['status'] === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Progress note<textarea name="message" rows="3" placeholder="Describe what was done or what happens next..." required></textarea></label>
                    <label class="upload-box">Completion photo <span class="optional">Optional</span>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment">
                    </label>
                    <button class="button primary full-width" type="submit">Save update</button>
                </form>
            </article>
        <?php endforeach; ?>
    </section>
</main>
</body>
</html>
