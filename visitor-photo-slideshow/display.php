<?php
// Open this page on the TV / projector browser:  display.php?key=<DISPLAY_KEY>
require __DIR__ . '/config.php';

$key = env('DISPLAY_KEY');
if ($key === '' || !hash_equals($key, (string)($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Display key missing or wrong. Open display.php?key=YOUR_DISPLAY_KEY');
}

// The address visitors should type. It follows the address this page was opened with,
// so open the display with the computer's network address (not "localhost") for phones to be able to use it.
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
    $host = 'localhost';
}
$dir     = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$joinUrl = (is_https() ? 'https' : 'http') . '://' . $host . $dir . '/';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Slideshow display</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="tv" data-key="<?= e($key) ?>" data-slide="<?= env_int('SLIDE_SECONDS', 8) ?>">
  <img class="layer" id="layerA" alt="">
  <img class="layer" id="layerB" alt="">
  <div class="caption" id="caption"></div>
  <div class="idle on" id="idle">
    <span class="mark"></span>
    <h1>Add your photo to this screen</h1>
    <div class="url"><?= e($joinUrl) ?></div>
    <p id="idleNote">Open the address on your phone. Click anywhere on this screen for full screen.</p>
  </div>
  <script src="assets/display.js" defer></script>
</body>
</html>
