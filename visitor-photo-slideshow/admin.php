<?php
// Moderation: staff can remove any photo immediately and clear the waiting queue.
require __DIR__ . '/config.php';
start_session();

$pdo      = db();
$adminPw  = env('ADMIN_PASSWORD');
$disabled = ($adminPw === '' || $adminPw === 'change-me');   // refuse to run with the placeholder password

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = $_POST['op'] ?? '';

    if ($op === 'login' && !$disabled) {
        if (throttle_blocked('admin', 5, 15)) {
            flash('error', 'Too many wrong attempts. Wait a few minutes.');
        } elseif (hash_equals($adminPw, (string)($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
        } else {
            throttle_record('admin');
            flash('error', 'Wrong password.');
        }
        redirect('admin.php');
    }

    if (!empty($_SESSION['is_admin'])) {
        if ($op === 'delete_photo') {
            delete_photo($pdo, (int)($_POST['id'] ?? 0));
            flash('success', 'Photo removed.');
        } elseif ($op === 'clear_queue') {
            $pdo->exec('DELETE FROM playback_queue WHERE claimed_at IS NULL');
            flash('success', 'Waiting slides cleared.');
        } elseif ($op === 'logout') {
            unset($_SESSION['is_admin']);
        }
    }
    redirect('admin.php');
}


$isAdmin = !empty($_SESSION['is_admin']);
plain_header('Admin', $isAdmin);

if ($disabled): ?>
  <h2>Admin</h2>
  <div class="flash error">Admin is switched off. Set ADMIN_PASSWORD in your .env file to something other than the placeholder.</div>
<?php elseif (!$isAdmin): ?>
  <h2>Admin sign in</h2>
  <form method="post" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="login">
    <label class="field">Password
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button class="btn" type="submit">Sign in</button>
  </form>
<?php else:
    $photos  = $pdo->query(
        'SELECT p.id, p.filename, p.created_at, v.name
           FROM photos p JOIN visitors v ON v.id = p.visitor_id
          ORDER BY p.created_at DESC, p.id DESC LIMIT 200'
    )->fetchAll();
    $pending = (int)$pdo->query('SELECT COUNT(*) FROM playback_queue WHERE claimed_at IS NULL')->fetchColumn();
?>
  <div class="row">
    <h2>Moderation</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="logout"><button class="btn small ghost" type="submit">Sign out</button></form>
  </div>
  <div class="card row">
    <span><?= $pending ?> slide(s) waiting to be shown.</span>
    <form method="post" data-confirm="Remove every waiting slide? The photos themselves are kept.">
      <?= csrf_field() ?><input type="hidden" name="op" value="clear_queue">
      <button class="btn small danger" type="submit">Clear waiting slides</button>
    </form>
  </div>

  <?php if (!$photos): ?>
    <p class="muted">No photos have been uploaded yet.</p>
  <?php else: ?>
    <div class="grid">
      <?php foreach ($photos as $p): ?>
        <div class="tile">
          <img src="uploads/<?= e($p['filename']) ?>" alt="Photo by <?= e($p['name']) ?>" loading="lazy">
          <div class="meta">
            <strong><?= e($p['name']) ?></strong>
            <span class="muted small"><?= e(date('j M, g:i A', strtotime($p['created_at']))) ?></span>
            <form method="post" data-confirm="Remove this photo permanently?">
              <?= csrf_field() ?>
              <input type="hidden" name="op" value="delete_photo">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn small danger" type="submit">Remove</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php endif;

plain_footer(['assets/confirm.js']);
