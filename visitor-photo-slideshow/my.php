<?php
// "My photos": a visitor can see and delete their own photos, or erase everything about themselves.
require __DIR__ . '/config.php';

$pdo     = db();
$visitor = current_visitor();
if (!$visitor) {
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = $_POST['op'] ?? '';

    if ($op === 'delete_photo') {
        $ok = delete_photo($pdo, (int)($_POST['id'] ?? 0), (int)$visitor['id']);   // ownership enforced in the query
        flash($ok ? 'success' : 'error', $ok ? 'Photo deleted. It will not be shown again.' : 'That photo was not found.');
        redirect('my.php');
    }
    if ($op === 'delete_all') {
        delete_visitor_data($pdo, (int)$visitor['id']);
        forget_device();
        flash('success', 'Everything about you has been deleted, including all your photos.');
        redirect('login.php');
    }
}

$st = $pdo->prepare('SELECT id, filename, created_at FROM photos WHERE visitor_id = ? ORDER BY created_at DESC, id DESC');
$st->execute([$visitor['id']]);
$photos    = $st->fetchAll();
$retention = env_int('RETENTION_DAYS', 30);

shell_header('My photos', $visitor, 'photos');
?>
<div class="page-head">
  <p class="eyebrow">Your gallery</p>
  <h1>My photos</h1>
  <p class="muted"><?= count($photos) ?> photo<?= count($photos) === 1 ? '' : 's' ?>. They are deleted automatically <?= $retention ?> days after upload, or sooner if you delete them here.</p>
</div>

<?php if (!$photos): ?>
  <div class="card empty">
    <span class="big"><?= icon('photos') ?></span>
    <h2>No photos yet</h2>
    <p class="muted">Add a photo and it will appear here and on the big screen.</p>
    <a class="btn" href="index.php">Add photos</a>
  </div>
<?php else: ?>
  <div class="grid">
    <?php foreach ($photos as $p): ?>
      <div class="tile">
        <img src="uploads/<?= e($p['filename']) ?>" alt="Photo uploaded on <?= e($p['created_at']) ?>" loading="lazy">
        <div class="meta">
          <span class="muted small"><?= e(date('j M Y, g:i A', strtotime($p['created_at']))) ?></span>
          <form method="post" data-confirm="Delete this photo?">
            <?= csrf_field() ?>
            <input type="hidden" name="op" value="delete_photo">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button class="btn small danger block" type="submit">Delete</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="card flat">
  <h2>Delete everything about me</h2>
  <p class="muted small">Removes all your photos, your name and your visitor code from this system. This cannot be undone.</p>
  <form method="post" data-confirm="Delete all your photos and your visitor profile? This cannot be undone.">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="delete_all">
    <button class="btn danger" type="submit">Delete everything</button>
  </form>
</div>
<?php shell_footer(['assets/confirm.js']);
