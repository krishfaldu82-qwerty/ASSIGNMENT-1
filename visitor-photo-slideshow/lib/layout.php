<?php
declare(strict_types=1);

/** Small inline SVG icons (stroke = currentColor, so they follow the text colour). */
function icon(string $name): string
{
    $paths = [
        'home'   => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'photos' => '<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-8 8"/>',
        'logout' => '<path d="M9 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'upload' => '<path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 20h16"/>',
        'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'queue'  => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h10"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'screen' => '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/>',
        'repeat' => '<path d="M17 2l4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

function html_head(string $title, string $bodyClass): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b1017">
<title><?= e($title) ?> · Photo slideshow</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

function show_flash(): void
{
    $flash = take_flash();
    if ($flash) {
        echo '<div class="flash ' . e($flash[0]) . '" role="status">' . e($flash[1]) . '</div>';
    }
}

function scripts(array $files): void
{
    foreach ($files as $f) {
        echo '<script src="' . e($f) . '" defer></script>' . "\n";
    }
    echo "</body>\n</html>\n";
}

// ---------- signed-in pages: sidebar + content ----------
function shell_header(string $title, array $visitor, string $active): void
{
    html_head($title, 'app-body');
    $initial = mb_strtoupper(mb_substr((string)$visitor['name'], 0, 1));
    $items   = ['home' => ['index.php', 'Dashboard', 'home'], 'photos' => ['my.php', 'My photos', 'photos']];
    ?>
<div class="shell">
  <aside class="side">
    <a class="brand" href="index.php"><span class="mark"></span>Slideshow</a>
    <nav class="menu" aria-label="Main">
      <?php foreach ($items as $key => [$href, $label, $ico]): ?>
        <a href="<?= $href ?>" class="<?= $key === $active ? 'on' : '' ?>" <?= $key === $active ? 'aria-current="page"' : '' ?>><?= icon($ico) ?><span><?= $label ?></span></a>
      <?php endforeach; ?>
    </nav>
    <div class="user">
      <div class="user-top">
        <div class="avatar"><?= e($initial) ?></div>
        <div class="who"><strong><?= e($visitor['name']) ?></strong><small><?= e($visitor['code']) ?></small></div>
      </div>
      <form method="post" action="logout.php">
        <?= csrf_field() ?>
        <button class="btn small ghost block" type="submit" title="Sign out of this device. Your photos stay saved."><?= icon('logout') ?><span>Sign out</span></button>
      </form>
    </div>
  </aside>
  <main class="main">
    <?php show_flash();
}

function shell_footer(array $scripts = []): void
{
    echo "  </main>\n</div>\n";
    scripts($scripts);
}

// ---------- sign-in page: full-screen split layout (the page itself prints its own content) ----------
function auth_header(string $title): void
{
    html_head($title, 'auth-body');
}

function auth_footer(array $scripts = []): void
{
    scripts($scripts);
}

// ---------- plain pages (admin) ----------
function plain_header(string $title, bool $wide = false): void
{
    html_head($title, 'plain-body');
    ?>
<header class="topbar">
  <a class="brand" href="index.php"><span class="mark"></span>Slideshow</a>
  <span class="muted small">Staff area</span>
</header>
<main class="wrap<?= $wide ? ' wide' : '' ?>">
<?php
    show_flash();
}

function plain_footer(array $scripts = []): void
{
    echo "</main>\n";
    scripts($scripts);
}
