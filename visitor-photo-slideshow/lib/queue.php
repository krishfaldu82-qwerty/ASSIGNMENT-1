<?php
declare(strict_types=1);

// The playback queue. The display asks for the next item; each item is handed out exactly once.

function enqueue(PDO $pdo, int $photoId, string $kind): int
{
    $pdo->prepare('INSERT INTO playback_queue (photo_id, kind) VALUES (?, ?)')->execute([$photoId, $kind]);
    return (int)$pdo->lastInsertId();
}

function pending_new_count(PDO $pdo): int
{
    return (int)$pdo->query("SELECT COUNT(*) FROM playback_queue WHERE claimed_at IS NULL AND kind = 'new'")->fetchColumn();
}

/** How many 'new' slides are still waiting in front of the given queue entry. */
function new_slides_ahead(PDO $pdo, int $queueId): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM playback_queue WHERE claimed_at IS NULL AND kind = 'new' AND id < ?");
    $st->execute([$queueId]);
    return (int)$st->fetchColumn();
}

/**
 * A returning visitor's earlier photos play after their new one.
 * "Earlier" means uploaded at least VISIT_GAP_MINUTES ago, so photos from the current visit never repeat.
 * Replays are queued at most once per visit (cooldown), and never twice at the same time.
 *
 * @return int number of replay slides queued
 */
function enqueue_replays(PDO $pdo, int $visitorId): int
{
    $gap   = max(1, env_int('VISIT_GAP_MINUTES', 30));
    $limit = max(0, env_int('REPLAY_LIMIT', 10));
    if ($limit === 0) {
        return 0;
    }

    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM playback_queue q JOIN photos p ON p.id = q.photo_id
          WHERE p.visitor_id = ? AND q.kind = 'replay' AND q.enqueued_at > NOW() - INTERVAL {$gap} MINUTE"
    );
    $st->execute([$visitorId]);
    if ((int)$st->fetchColumn() > 0) {
        return 0;   // already replayed during this visit
    }

    $st = $pdo->prepare(
        "SELECT id FROM photos
          WHERE visitor_id = ? AND created_at < NOW() - INTERVAL {$gap} MINUTE
            AND id NOT IN (SELECT photo_id FROM playback_queue WHERE claimed_at IS NULL)
          ORDER BY created_at DESC, id DESC
          LIMIT {$limit}"
    );
    $st->execute([$visitorId]);
    $ids = array_reverse($st->fetchAll(PDO::FETCH_COLUMN));   // oldest first, so the story plays in order

    foreach ($ids as $id) {
        enqueue($pdo, (int)$id, 'replay');
    }
    return count($ids);
}

/**
 * Hand the next slide to the display. New uploads jump ahead of replays; otherwise first come, first served.
 * The claim is ONE atomic UPDATE, so two displays (or two requests) can never receive the same slide.
 */
function claim_next(PDO $pdo): ?array
{
    for ($try = 0; $try < 5; $try++) {
        $token = bin2hex(random_bytes(8));
        $st = $pdo->prepare(
            "UPDATE playback_queue SET claimed_at = NOW(), claim_token = ?
              WHERE claimed_at IS NULL
              ORDER BY (kind = 'replay'), id
              LIMIT 1"
        );
        $st->execute([$token]);
        if ($st->rowCount() === 0) {
            return null;   // nothing waiting
        }
        $st = $pdo->prepare(
            'SELECT q.kind, p.filename, v.name
               FROM playback_queue q
               JOIN photos   p ON p.id = q.photo_id
               JOIN visitors v ON v.id = p.visitor_id
              WHERE q.claim_token = ?'
        );
        $st->execute([$token]);
        $row = $st->fetch();
        if ($row) {
            return $row;
        }
        // The photo was deleted between claiming and reading it; try the next one.
    }
    return null;
}
