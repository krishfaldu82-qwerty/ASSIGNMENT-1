<?php
// Dashboard: where a visitor lands after signing in or signing up.
require __DIR__ . '/config.php';

$visitor = current_visitor();
if (!$visitor) {
    redirect('login.php');
}
$pdo = db();

$st = $pdo->prepare('SELECT COUNT(*) FROM photos WHERE visitor_id = ?');
$st->execute([$visitor['id']]);
$count   = (int)$st->fetchColumn();
$pending = (int)$pdo->query('SELECT COUNT(*) FROM playback_queue WHERE claimed_at IS NULL')->fetchColumn();

$st = $pdo->prepare('SELECT id, filename, created_at FROM photos WHERE visitor_id = ? ORDER BY created_at DESC, id DESC LIMIT 6');
$st->execute([$visitor['id']]);
$recent = $st->fetchAll();

$maxFiles  = env_int('MAX_FILES_PER_SELECTION', 5);
$maxMb     = env_int('MAX_FILE_MB', 8);
$maxPhotos = env_int('MAX_PHOTOS_PER_VISITOR', 50);
$retention = env_int('RETENTION_DAYS', 30);
$hour      = (int)date('G');
$greeting  = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

shell_header('Dashboard', $visitor, 'home');
?>
<div class="page-head">
  <p class="eyebrow"><?= e(date('l, j F')) ?></p>
  <h1><?= e($greeting) ?>, <?= e($visitor['name']) ?></h1>
  <p class="muted"><?= $count > 0
      ? 'Welcome back. Add a new photo and your earlier ones will follow it onto the screen.'
      : 'Add your first photo. It appears on the big screen the moment it has uploaded.' ?></p>
</div>

<section class="stats" aria-label="Overview">
  <div class="stat"><span class="chip a"><?= icon('photos') ?></span><div><div class="num"><?= $count ?></div><div class="lbl">Your photos (max <?= $maxPhotos ?>)</div></div></div>
  <div class="stat"><span class="chip b"><?= icon('queue') ?></span><div><div class="num"><?= $pending ?></div><div class="lbl">Slides waiting on the screen</div></div></div>
  <div class="stat"><span class="chip c"><?= icon('clock') ?></span><div><div class="num"><?= env_int('SLIDE_SECONDS', 8) ?>s</div><div class="lbl">Each slide is shown for</div></div></div>
</section>

<div class="cols">
  <div>
    <section class="card" id="uploader"
             data-csrf="<?= e(csrf_token()) ?>"
             data-max-bytes="<?= $maxMb * 1048576 ?>"
             data-max-mb="<?= $maxMb ?>"
             data-max-files="<?= $maxFiles ?>">
      <h2>Add photos</h2>
      <p class="muted small">JPEG, PNG or WebP, up to <?= $maxMb ?> MB each, up to <?= $maxFiles ?> at a time.</p>
      <div class="drop" id="drop">
        <span class="big"><?= icon('upload') ?></span>
        <strong>Drop photos here</strong>
        <span class="muted small">or</span>
        <input type="file" id="picker" accept="image/jpeg,image/png,image/webp" multiple>
        <label class="btn" for="picker">Choose photos</label>
      </div>
      <ul class="file-list" aria-live="polite"></ul>
    </section>

    <section class="card">
      <div class="row"><h2>Recently added</h2><a class="btn small ghost" href="my.php">See all</a></div>
      <?php if (!$recent): ?>
        <p class="muted">Nothing yet. Your photos will show up here.</p>
      <?php else: ?>
        <div class="strip">
          <?php foreach ($recent as $p): ?>
            <a href="my.php"><img src="uploads/<?= e($p['filename']) ?>" alt="Photo you uploaded on <?= e(date('j M', strtotime($p['created_at']))) ?>" loading="lazy"></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <div>
    <section class="card">
      <h2>Your visitor code</h2>
      <p class="code"><?= e($visitor['code']) ?></p>
      <p class="muted small">Keep it safe. On another phone, choose "I've been before" and sign in with your name and this code to get your photos back.</p>
    </section>

    <section class="card">
      <h2>How it works</h2>
      <ol class="steps">
        <li><span><b>Choose photos.</b> Each one uploads and joins the queue.</span></li>
        <li><span><b>Watch the screen.</b> New photos always play before older ones.</span></li>
        <li><span><b>Come back anytime.</b> Next visit we replay up to <?= env_int('REPLAY_LIMIT', 10) ?> of your earlier photos.</span></li>
      </ol>
    </section>

    <section class="card flat">
      <h2>Your privacy</h2>
      <p class="muted small">Photos are shown publicly with your name. Delete any photo from <a href="my.php"><u>My photos</u></a> whenever you like. They are removed automatically after <?= $retention ?> days.</p>
    </section>
  </div>
</div>
<?php shell_footer(['assets/app.js']);
