<?php
declare(strict_types=1);

function photo_path(string $filename): string
{
    // basename() guards against a bad value in the database ever pointing outside uploads/.
    return UPLOAD_DIR . '/' . basename($filename);
}

/** Delete one photo (file + row; queue rows go with it). Pass $visitorId to enforce ownership. */
function delete_photo(PDO $pdo, int $photoId, ?int $visitorId = null): bool
{
    $sql  = 'SELECT filename FROM photos WHERE id = ?' . ($visitorId !== null ? ' AND visitor_id = ?' : '');
    $args = $visitorId !== null ? [$photoId, $visitorId] : [$photoId];
    $st   = $pdo->prepare($sql);
    $st->execute($args);
    $filename = $st->fetchColumn();
    if ($filename === false) {
        return false;
    }
    $pdo->prepare('DELETE FROM photos WHERE id = ?')->execute([$photoId]);
    @unlink(photo_path((string)$filename));
    return true;
}

/** Delete a visitor, every photo of theirs, and every device token. */
function delete_visitor_data(PDO $pdo, int $visitorId): void
{
    $st = $pdo->prepare('SELECT filename FROM photos WHERE visitor_id = ?');
    $st->execute([$visitorId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $filename) {
        @unlink(photo_path((string)$filename));
    }
    $pdo->prepare('DELETE FROM visitors WHERE id = ?')->execute([$visitorId]);   // cascades
}

/** Housekeeping, at most once every 10 minutes. Called from the upload and display endpoints. */
function run_cleanup(PDO $pdo, bool $force = false): void
{
    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0755, true);
    }
    $flag = UPLOAD_DIR . '/.last_cleanup';
    if (!$force && is_file($flag) && time() - (int)filemtime($flag) < 600) {
        return;
    }
    @touch($flag);

    $ttl       = max(1, env_int('QUEUE_TTL_MINUTES', 120));
    $retention = max(1, env_int('RETENTION_DAYS', 30));

    // Slides nobody watched (display switched off) should not pile up forever.
    $pdo->exec("DELETE FROM playback_queue WHERE claimed_at IS NULL AND enqueued_at < NOW() - INTERVAL {$ttl} MINUTE");
    // Claimed rows are only history; keep the table small.
    $pdo->exec('DELETE FROM playback_queue WHERE claimed_at IS NOT NULL AND claimed_at < NOW() - INTERVAL 1 DAY');

    // Retention: photos disappear after RETENTION_DAYS.
    $old = $pdo->query("SELECT id FROM photos WHERE created_at < NOW() - INTERVAL {$retention} DAY")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($old as $id) {
        delete_photo($pdo, (int)$id);
    }
    // Visitors with no photos left who have not been seen for the retention period.
    $pdo->exec(
        "DELETE FROM visitors WHERE last_seen_at < NOW() - INTERVAL {$retention} DAY
           AND id NOT IN (SELECT DISTINCT visitor_id FROM photos)"
    );
    $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
}
