<?php
require_once __DIR__ . '/functions.php';
require_role('user');

$userId = (int) $_SESSION['user']['id'];
$categories = ['Roads & pathways', 'Water & plumbing', 'Electrical', 'Cleanliness', 'Buildings', 'Other'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_complaint') {
    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $latitude = $_POST['latitude'] ?? '';
    $longitude = $_POST['longitude'] ?? '';

    if ($title === '' || $description === '' || $location === '' || !in_array($category, $categories, true)) {
        $error = 'Please complete the title, category, description, and location.';
    } else {
        try {
            $photoPath = save_upload('photo');
            $lat = is_numeric($latitude) ? (float) $latitude : null;
            $lng = is_numeric($longitude) ? (float) $longitude : null;

            $insert = db()->prepare(
                'INSERT INTO complaints (user_id, title, category, description, location, latitude, longitude, photo_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$userId, $title, $category, $description, $location, $lat, $lng, $photoPath]);
            $complaintId = (int) db()->lastInsertId();

            $update = db()->prepare(
                'INSERT INTO complaint_updates (complaint_id, status, message) VALUES (?, ?, ?)'
            );
            $update->execute([$complaintId, 'submitted', 'Your complaint has been submitted.']);

            set_flash('Complaint submitted. Its reference number is #' . $complaintId . '.');
            header('Location: index.php');
            exit;
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    $complaintId = (int) ($_POST['complaint_id'] ?? 0);
    $rating = (int) ($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');

    $check = db()->prepare('SELECT id FROM complaints WHERE id = ? AND user_id = ? AND status = ?');
    $check->execute([$complaintId, $userId, 'resolved']);

    if (!$check->fetch() || $rating < 1 || $rating > 5) {
        set_flash('A review can be added only to a resolved complaint. Choose a rating from 1 to 5.', 'error');
    } else {
        $review = db()->prepare(
            'INSERT INTO reviews (complaint_id, user_id, rating, comment) VALUES (?, ?, ?, ?)'
        );
        $review->execute([$complaintId, $userId, $rating, $comment !== '' ? $comment : null]);
        set_flash('Thank you for reviewing the completed work.');
    }

    header('Location: index.php');
    exit;
}

$query = db()->prepare('SELECT * FROM complaints WHERE user_id = ? ORDER BY created_at DESC');
$query->execute([$userId]);
$complaints = $query->fetchAll();

$updatesByComplaint = [];
$reviewsByComplaint = [];
if ($complaints) {
    $updates = db()->prepare(
        'SELECT u.* FROM complaint_updates u
         JOIN complaints c ON c.id = u.complaint_id
         WHERE c.user_id = ? ORDER BY u.created_at ASC'
    );
    $updates->execute([$userId]);
    foreach ($updates->fetchAll() as $update) {
        $updatesByComplaint[$update['complaint_id']][] = $update;
    }

    $reviews = db()->prepare(
        'SELECT r.* FROM reviews r
         JOIN complaints c ON c.id = r.complaint_id
         WHERE c.user_id = ?'
    );
    $reviews->execute([$userId]);
    foreach ($reviews->fetchAll() as $review) {
        $reviewsByComplaint[$review['complaint_id']] = $review;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My complaints · CampusCare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="index.php"><span class="brand-mark">C</span> CampusCare</a>
    <nav><span class="welcome">Hi, <?= h($_SESSION['user']['full_name']) ?></span><a class="nav-link" href="logout.php">Sign out</a></nav>
</header>
<main class="page-shell">
    <section class="page-heading">
        <div><p class="eyebrow">YOUR CAMPUS, BETTER</p><h1>My complaints</h1><p class="muted">Report a problem and follow every update until it’s resolved.</p></div>
        <span class="heading-icon">✳</span>
    </section>
    <?php show_flash(); ?>
    <?php if ($error !== ''): ?><div class="notice error"><?= h($error) ?></div><?php endif; ?>

    <div class="dashboard-grid">
        <section class="panel">
            <div class="section-title"><div><p class="eyebrow">NEW REQUEST</p><h2>Report an issue</h2></div><span class="small-icon">＋</span></div>
            <form method="post" enctype="multipart/form-data" class="form-stack" id="complaint-form">
                <input type="hidden" name="action" value="submit_complaint">
                <label>Short title<input name="title" maxlength="120" placeholder="e.g. Broken light near library" required></label>
                <label>Category
                    <select name="category" required>
                        <option value="">Choose a category</option>
                        <?php foreach ($categories as $category): ?><option value="<?= h($category) ?>"><?= h($category) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>What needs attention?<textarea name="description" rows="4" placeholder="Describe the issue and any helpful details..." required></textarea></label>
                <label>Location<input name="location" id="location" maxlength="255" placeholder="Building, area, or nearby landmark" required></label>
                <input type="hidden" name="latitude" id="latitude">
                <input type="hidden" name="longitude" id="longitude">
                <button class="button secondary location-button" type="button" id="location-button">◎ Use my current location</button>
                <p class="helper" id="location-message">You can enter the location manually if you prefer.</p>
                <label class="upload-box">Add a photo <span class="optional">Optional · up to 5 MB</span>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment">
                </label>
                <button class="button primary full-width" type="submit">Submit complaint <span>→</span></button>
            </form>
        </section>

        <section class="complaint-list">
            <div class="section-title list-heading"><div><p class="eyebrow">TRACKING</p><h2>Your requests</h2></div><span class="count-pill"><?= count($complaints) ?> total</span></div>
            <?php if (!$complaints): ?>
                <div class="empty-state"><span class="empty-icon">⌁</span><h3>No complaints yet</h3><p>When you report a campus issue, its status and updates will show here.</p></div>
            <?php endif; ?>
            <?php foreach ($complaints as $complaint): ?>
                <article class="complaint-card">
                    <div class="card-topline"><span class="reference">REQUEST #<?= (int) $complaint['id'] ?></span><span class="status status-<?= h($complaint['status']) ?>"><?= h(status_name($complaint['status'])) ?></span></div>
                    <h3><?= h($complaint['title']) ?></h3>
                    <p class="muted card-description"><?= h($complaint['description']) ?></p>
                    <div class="meta-row"><span>⌖ <?= h($complaint['location']) ?></span><span><?= h($complaint['category']) ?></span></div>
                    <?php if ($complaint['photo_path']): ?><a href="<?= h($complaint['photo_path']) ?>" target="_blank" rel="noopener"><img class="complaint-photo" src="<?= h($complaint['photo_path']) ?>" alt="Photo attached to complaint"></a><?php endif; ?>
                    <?php if ($complaint['latitude'] !== null && $complaint['longitude'] !== null): ?>
                        <a class="map-link" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= h($complaint['latitude']) ?>&mlon=<?= h($complaint['longitude']) ?>#map=18/<?= h($complaint['latitude']) ?>/<?= h($complaint['longitude']) ?>">View GPS location ↗</a>
                    <?php endif; ?>
                    <div class="timeline">
                        <?php foreach ($updatesByComplaint[$complaint['id']] ?? [] as $update): ?>
                            <div class="timeline-item">
                                <span class="timeline-dot"></span>
                                <div><div class="timeline-heading"><strong><?= h(status_name($update['status'])) ?></strong><time><?= h(display_date($update['created_at'])) ?></time></div>
                                    <p><?= h($update['message']) ?></p>
                                    <?php if ($update['photo_path']): ?><a href="<?= h($update['photo_path']) ?>" target="_blank" rel="noopener"><img class="update-photo" src="<?= h($update['photo_path']) ?>" alt="Photo from an official update"></a><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($complaint['status'] === 'resolved' && empty($reviewsByComplaint[$complaint['id']])): ?>
                        <form method="post" class="review-form">
                            <input type="hidden" name="action" value="submit_review">
                            <input type="hidden" name="complaint_id" value="<?= (int) $complaint['id'] ?>">
                            <h4>How was the repair?</h4>
                            <label>Rating
                                <select name="rating" required>
                                    <option value="">Choose a rating</option>
                                    <option value="5">5 — Excellent</option>
                                    <option value="4">4 — Good</option>
                                    <option value="3">3 — Okay</option>
                                    <option value="2">2 — Needs improvement</option>
                                    <option value="1">1 — Poor</option>
                                </select>
                            </label>
                            <label>Comment <span class="optional">Optional</span><textarea name="comment" rows="2" placeholder="Share a note about the work..."></textarea></label>
                            <button class="button secondary" type="submit">Send review</button>
                        </form>
                    <?php elseif (!empty($reviewsByComplaint[$complaint['id']])): ?>
                        <div class="review-saved"><strong>Your review: <?= (int) $reviewsByComplaint[$complaint['id']]['rating'] ?>/5</strong>
                            <?php if ($reviewsByComplaint[$complaint['id']]['comment']): ?><p><?= h($reviewsByComplaint[$complaint['id']]['comment']) ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <p class="card-date">Submitted <?= h(display_date($complaint['created_at'])) ?></p>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
</main>
<script>
document.getElementById('location-button').addEventListener('click', function () {
    const message = document.getElementById('location-message');
    if (!navigator.geolocation) {
        message.textContent = 'Location is not supported by this browser. Please enter it manually.';
        return;
    }

    message.textContent = 'Waiting for location permission...';
    navigator.geolocation.getCurrentPosition(function (position) {
        document.getElementById('latitude').value = position.coords.latitude;
        document.getElementById('longitude').value = position.coords.longitude;
        message.textContent = 'GPS location added. Please add a building or landmark above too.';
    }, function () {
        message.textContent = 'Could not get your location. Please enter it manually.';
    }, { enableHighAccuracy: true, timeout: 10000 });
});
</script>
</body>
</html>
