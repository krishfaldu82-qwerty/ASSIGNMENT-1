<?php
// The display calls this to get the next slide. Each slide is handed out once.
require __DIR__ . '/../config.php';

header('Cache-Control: no-store');

$key = env('DISPLAY_KEY');
if ($key === '' || !hash_equals($key, (string)($_GET['key'] ?? ''))) {
    json_out(['error' => 'Forbidden'], 403);
}

$pdo = db();
run_cleanup($pdo);
$item = claim_next($pdo);

json_out(['item' => $item ? [
    'url'  => 'uploads/' . $item['filename'],
    'name' => $item['name'],
    'kind' => $item['kind'],
] : null]);
