<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/validation.php';

const UPLOAD_DIR     = __DIR__ . '/uploads';
const VISITOR_COOKIE = 'slideshow_visitor';
const CONSENT_VERSION = 'v1';

// ---------- settings from .env (falls back to .env.example defaults) ----------
function load_env_file(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $out = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $out[trim($k)] = trim($v, " \t\"'");
    }
    return $out;
}

$GLOBALS['ENV'] = array_merge(load_env_file(__DIR__ . '/.env.example'), load_env_file(__DIR__ . '/.env'));

function env(string $key, string $default = ''): string
{
    return $GLOBALS['ENV'][$key] ?? $default;
}

function env_int(string $key, int $default): int
{
    $v = env($key, '');
    return ctype_digit($v) ? (int)$v : $default;
}

date_default_timezone_set(env('TIMEZONE', 'UTC'));

function consent_text(): string
{
    return 'I agree that the photos I upload will be shown publicly on the display screen at this venue, '
         . 'together with my name, and will be shown again when I visit again. '
         . 'I own these photos or have the right to share them, and anyone clearly shown in them is happy for them to be displayed. '
         . 'I can delete my photos at any time from "My photos". Photos are also deleted automatically after '
         . env_int('RETENTION_DAYS', 30) . ' days.';
}

// ---------- errors ----------
set_exception_handler(function (Throwable $e): void {
    error_log((string)$e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo 'Something went wrong on the server. Check that MySQL is running and that database.sql has been imported.';
});

// ---------- security headers (no inline scripts or styles are used anywhere) ----------
function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'");
}
send_security_headers();

// ---------- small helpers ----------
function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

// ---------- sessions are started only when needed (the display's polling never starts one) ----------
function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
        session_start();
    }
}

function flash(string $type, string $msg): void
{
    start_session();
    $_SESSION['flash'] = [$type, $msg];
}

function take_flash(): ?array
{
    start_session();
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    start_session();
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && hash_equals($_SESSION['csrf'] ?? '', $sent);
}

function csrf_check(): void
{
    if (!csrf_valid()) {
        http_response_code(400);
        exit('This form has expired. Go back, refresh the page and try again.');
    }
}

// ---------- database ----------
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . env('DB_HOST', 'localhost') . ';dbname=' . env('DB_NAME', 'photo_slideshow') . ';charset=utf8mb4',
            env('DB_USER', 'root'),
            env('DB_PASS', ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

// ---------- visitor identification ----------
function set_token_cookie(string $token): void
{
    setcookie(VISITOR_COOKIE, $token, [
        'expires'  => time() + 60 * 60 * 24 * 365,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => is_https(),
    ]);
    $_COOKIE[VISITOR_COOKIE] = $token;
}

/** Remember this browser as the given visitor. Only the hash of the token is stored. */
function issue_token(int $visitorId): void
{
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO visitor_tokens (token_hash, visitor_id) VALUES (?, ?)')
        ->execute([hash('sha256', $token), $visitorId]);
    set_token_cookie($token);
}

/** The visitor this browser belongs to, or null. */
function current_visitor(): ?array
{
    $token = $_COOKIE[VISITOR_COOKIE] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $st = db()->prepare(
        'SELECT v.* FROM visitor_tokens t JOIN visitors v ON v.id = t.visitor_id WHERE t.token_hash = ?'
    );
    $st->execute([hash('sha256', $token)]);
    $visitor = $st->fetch() ?: null;
    if ($visitor) {
        db()->prepare('UPDATE visitors SET last_seen_at = NOW() WHERE id = ?')->execute([$visitor['id']]);
    }
    return $visitor;
}

function create_visitor(string $name): int
{
    $pdo = db();
    for ($attempt = 0; $attempt < 10; $attempt++) {
        try {
            $pdo->prepare(
                'INSERT INTO visitors (name, code, consent_version, consent_at) VALUES (?, ?, ?, NOW())'
            )->execute([$name, generate_code(), CONSENT_VERSION]);
            $id = (int)$pdo->lastInsertId();
            issue_token($id);
            return $id;
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {   // 23000 = duplicate code, try another
                throw $ex;
            }
        }
    }
    throw new RuntimeException('Could not generate a unique visitor code.');
}

/** Stop recognising this browser (the visitor and their photos stay). */
function forget_device(): void
{
    $token = $_COOKIE[VISITOR_COOKIE] ?? '';
    if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
        db()->prepare('DELETE FROM visitor_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }
    setcookie(VISITOR_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    unset($_COOKIE[VISITOR_COOKIE]);
}

// ---------- slowing down guessing ----------
function throttle_blocked(string $kind, int $max, int $minutes): bool
{
    $minutes = max(1, $minutes);
    $st = db()->prepare(
        "SELECT COUNT(*) FROM login_attempts WHERE kind = ? AND ip = ? AND attempted_at > NOW() - INTERVAL {$minutes} MINUTE"
    );
    $st->execute([$kind, client_ip()]);
    return (int)$st->fetchColumn() >= $max;
}

function throttle_record(string $kind): void
{
    db()->prepare('INSERT INTO login_attempts (kind, ip) VALUES (?, ?)')->execute([$kind, client_ip()]);
}

require_once __DIR__ . '/lib/images.php';
require_once __DIR__ . '/lib/photos.php';
require_once __DIR__ . '/lib/queue.php';
require_once __DIR__ . '/lib/layout.php';
