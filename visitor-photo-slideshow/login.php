<?php
// The only page a signed-out visitor sees. New visitors sign up here; returning visitors sign in with name + code.
require __DIR__ . '/config.php';

if (current_visitor()) {
    redirect('index.php');          // already signed in: go straight to the dashboard
}

$tab    = (($_GET['tab'] ?? '') === 'returning') ? 'returning' : 'new';
$errors = [];
$name   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = normalize_name((string)($_POST['name'] ?? ''));
    if (!valid_name($name)) {
        $errors[] = 'Enter your name using letters, numbers, spaces, . \' or - (up to ' . NAME_MAX_LENGTH . ' characters).';
    }
    if (empty($_POST['consent'])) {
        $errors[] = 'Tick the box to confirm you agree to your photos being shown on the display.';
    }
    if (!$errors) {
        create_visitor($name);
        flash('success', 'Welcome, ' . $name . '! Your visitor code is on the right. Add your first photo.');
        redirect('index.php');
    }
}

auth_header($tab === 'new' ? 'Sign up' : 'Sign in');
?>
<section class="hero">
  <a class="brand" href="login.php"><span class="mark"></span>Slideshow</a>
  <div>
    <h1>Your photo on the <em>big screen</em>, instantly.</h1>
    <p class="lead">Add a photo from your phone and watch it appear on the display the moment it uploads. Come back later and your earlier photos play again.</p>
  </div>
  <div class="collage" aria-hidden="true">
    <div class="polaroid pol-1"><div class="pic a"></div><div class="cap">Priya</div></div>
    <div class="polaroid pol-2"><div class="pic b"></div><div class="cap">Daniel</div></div>
    <div class="polaroid pol-3"><div class="pic c"></div><div class="cap">Meera</div></div>
  </div>
  <ul class="points">
    <li><span class="dot"><?= icon('upload') ?></span>Upload from any phone, no app needed</li>
    <li><span class="dot"><?= icon('screen') ?></span>Shown for <?= env_int('SLIDE_SECONDS', 8) ?> seconds on the display</li>
    <li><span class="dot"><?= icon('shield') ?></span>Delete your photos any time</li>
  </ul>
</section>

<section class="auth-panel">
  <div class="auth-card">
    <h2><?= $tab === 'new' ? 'Join the slideshow' : 'Welcome back' ?></h2>
    <p class="muted"><?= $tab === 'new'
        ? 'Tell us your name and agree to the privacy note. It takes ten seconds.'
        : 'Sign in on this phone with your name and the visitor code you were given.' ?></p>

    <div class="tabs" role="tablist">
      <a href="login.php" class="<?= $tab === 'new' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'new' ? 'true' : 'false' ?>">I'm new here</a>
      <a href="login.php?tab=returning" class="<?= $tab === 'returning' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'returning' ? 'true' : 'false' ?>">I've been before</a>
    </div>

    <?php show_flash(); ?>
    <?php foreach ($errors as $er): ?><div class="flash error"><?= e($er) ?></div><?php endforeach; ?>

    <?php if ($tab === 'new'): ?>
      <form method="post" action="login.php">
        <?= csrf_field() ?>
        <label class="field">Your name
          <input type="text" name="name" value="<?= e($name) ?>" maxlength="<?= NAME_MAX_LENGTH ?>" autocomplete="name" placeholder="e.g. Asha Patel" required autofocus>
        </label>
        <label class="consent">
          <input type="checkbox" name="consent" value="1" required>
          <span><?= e(consent_text()) ?></span>
        </label>
        <button class="btn block" type="submit">Create my visit</button>
      </form>
    <?php else: ?>
      <form method="post" action="recover.php">
        <?= csrf_field() ?>
        <label class="field">Your name
          <input type="text" name="name" maxlength="<?= NAME_MAX_LENGTH ?>" autocomplete="name" required autofocus>
        </label>
        <label class="field">Visitor code
          <input type="text" class="code-input" name="code" maxlength="10" autocomplete="off" autocapitalize="characters" placeholder="K7M2QX" required>
        </label>
        <button class="btn block" type="submit">Sign in</button>
      </form>
      <p class="auth-foot">Lost your code? You can <a href="login.php">start a new visit</a>. Your old photos stay until they expire.</p>
    <?php endif; ?>

    <p class="auth-foot">Photos are shown publicly on the display with your name. No e-mail or phone number is collected.</p>
  </div>
</section>
<?php auth_footer();
