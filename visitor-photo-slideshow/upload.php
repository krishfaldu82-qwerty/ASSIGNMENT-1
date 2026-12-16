<?php
// Receives ONE photo per request (field name "photo"). The page sends several photos one after another,
// so each photo is on the display as soon as its own upload has finished.
require __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only.'], 405);
}

// If the body is bigger than PHP's post_max_size, PHP discards it and $_FILES is empty.
if (empty($_FILES) && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(['ok' => false, 'error' => 'That file is too large for this server.'], 413);
}
if (!csrf_valid()) {
    json_out(['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.'], 403);
}
session_write_close();   // release the session lock so a visitor's uploads never block each other

$pdo     = db();
$visitor = current_visitor();
if (!$visitor) {
    json_out(['ok' => false, 'error' => 'Your sign-in has ended. Open the sign-in page and sign in again.'], 401);
}
if (!isset($_FILES['photo']) || !is_array($_FILES['photo']) || is_array($_FILES['photo']['error'])) {
    json_out(['ok' => false, 'error' => 'No photo was received.'], 400);
}

run_cleanup($pdo);

// ---- limits ----
$visitorId = (int)$visitor['id'];

$st = $pdo->prepare('SELECT COUNT(*) FROM photos WHERE visitor_id = ?');
$st->execute([$visitorId]);
if ((int)$st->fetchColumn() >= env_int('MAX_PHOTOS_PER_VISITOR', 50)) {
    json_out(['ok' => false, 'error' => 'You have reached the photo limit. Delete some of your photos first.'], 429);
}

$perMinute = max(1, env_int('UPLOADS_PER_MINUTE', 10));
$st = $pdo->prepare('SELECT COUNT(*) FROM photos WHERE visitor_id = ? AND created_at > NOW() - INTERVAL 1 MINUTE');
$st->execute([$visitorId]);
if ((int)$st->fetchColumn() >= $perMinute) {
    json_out(['ok' => false, 'error' => 'You are uploading very quickly. Wait a few seconds and try again.'], 429);
}

if (pending_new_count($pdo) >= env_int('MAX_PENDING_NEW', 60)) {
    json_out(['ok' => false, 'error' => 'The screen is very busy right now. Please try again in a few minutes.'], 429);
}

// ---- validate, clean and store the file ----
if (!is_dir(UPLOAD_DIR)) {
    @mkdir(UPLOAD_DIR, 0755, true);
}
try {
    $saved = process_upload($_FILES['photo'], UPLOAD_DIR, env_int('MAX_FILE_MB', 8) * 1048576);
} catch (UploadException $ex) {
    $status = in_array($ex->getCode(), [400, 413, 415, 500], true) ? $ex->getCode() : 400;
    json_out(['ok' => false, 'error' => $ex->getMessage()], $status);
}

// ---- record it and queue it for the display (all or nothing) ----
try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO photos (visitor_id, filename, width, height, bytes) VALUES (?, ?, ?, ?, ?)')
        ->execute([$visitorId, $saved['filename'], $saved['width'], $saved['height'], $saved['bytes']]);
    $photoId = (int)$pdo->lastInsertId();
    $queueId = enqueue($pdo, $photoId, 'new');
    $replays = enqueue_replays($pdo, $visitorId);
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    @unlink(photo_path($saved['filename']));   // do not leave an orphan file behind
    throw $ex;
}

$ahead = new_slides_ahead($pdo, $queueId);
json_out([
    'ok'          => true,
    'ahead'       => $ahead,
    'eta_seconds' => $ahead * env_int('SLIDE_SECONDS', 8),
    'replays'     => $replays,
]);
