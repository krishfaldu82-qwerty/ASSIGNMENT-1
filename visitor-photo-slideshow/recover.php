<?php
// Handles the "I've been before" form: sign in on a new device with name + visitor code.
require __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php?tab=returning');
}
csrf_check();

if (throttle_blocked('recover', 10, 15)) {
    flash('error', 'Too many wrong attempts. Wait a few minutes and try again.');
    redirect('login.php?tab=returning');
}

$name = normalize_name((string)($_POST['name'] ?? ''));
$code = normalize_code((string)($_POST['code'] ?? ''));

$st = db()->prepare('SELECT id, name FROM visitors WHERE code = ?');
$st->execute([$code]);
$v = $st->fetch();

if ($v && mb_strtolower($v['name']) === mb_strtolower($name)) {
    issue_token((int)$v['id']);
    flash('success', 'Welcome back, ' . $v['name'] . '!');
    redirect('index.php');           // straight to the dashboard
}

throttle_record('recover');
// Same message whether the name or the code was wrong, so nobody can probe which names exist.
flash('error', 'That name and code do not match.');
redirect('login.php?tab=returning');
