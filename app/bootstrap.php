<?php
declare(strict_types=1);
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();
header('Content-Type: text/html; charset=UTF-8');

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function db(): PDO {
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $path = __DIR__ . '/config.local.php';
    if (!is_file($path)) {
        http_response_code(503);
        exit('Setup needed: copy app/config.example.php to app/config.local.php and edit the database settings.');
    }
    $c = require $path;
    try {
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4",
            $c['username'], $c['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
    } catch (PDOException $ex) {
        error_log('Moviezzz database connection failed. SQLSTATE: ' . $ex->getCode());
        http_response_code(503);
        exit('Database connection failed. Check the running MySQL server, port, database name and app/config.local.php.');
    }
    return $pdo;
}
function query(string $sql, array $params = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($params);
    return $s;
}
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function check_csrf(): void {
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals(csrf(), $_POST['csrf'])) {
        http_response_code(403); exit('Invalid form token. Reload the page and try again.');
    }
}
function current_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    $u = query('SELECT u.user_id, c.username, r.role_type FROM users u JOIN credentials c ON c.user_id=u.user_id JOIN roles r ON r.role_id=u.role_id WHERE u.user_id=? AND u.active=1', [$_SESSION['user_id']])->fetch();
    if (!$u) { unset($_SESSION['user_id']); return null; }
    return $u;
}
function require_user(): array {
    $u = current_user();
    if (!$u) { header('Location: login.php'); exit; }
    return $u;
}
function require_admin(): array {
    $user = require_user();

    if ($user['role_type'] !== 'admin') {
        http_response_code(403);
        exit('Access denied. Admins only.');
    }

    return $user;
}
// ---------------------------------------------------------------------
// Display helpers
// ---------------------------------------------------------------------
// Turns a post's age into "just now", "5 min ago", "3 days ago", etc.
// $seconds comes from MySQL (TIMESTAMPDIFF against NOW()), so PHP and MySQL
// time zones can't disagree. Anything a year or older shows the date only.
function time_ago(int $seconds, string $timestamp): string {
    $plural = fn(int $n, string $unit) => $n . ' ' . $unit . ($n === 1 ? '' : 's') . ' ago';
    if ($seconds < 60) return 'just now';
    if ($seconds < 3600) return intdiv($seconds, 60) . ' min ago';
    if ($seconds < 86400) return $plural(intdiv($seconds, 3600), 'hour');
    $days = intdiv($seconds, 86400);
    if ($days < 7) return $plural($days, 'day');
    if ($days < 30) return $plural(intdiv($days, 7), 'week');
    if ($days < 365) return $plural(max(1, intdiv($days, 30)), 'month');
    return date('M j, Y', strtotime($timestamp));
}
// Wraps time_ago() in a <time> tag; hovering shows the exact date and time.
function time_tag(int $seconds, string $timestamp): string {
    return '<time datetime="' . e($timestamp) . '" title="' . e($timestamp) . '">' . e(time_ago($seconds, $timestamp)) . '</time>';
}

// "1 review", "2 reviews": picks the singular or plural word for a count.
function plural(int $count, string $one, string $many): string {
    return $count . ' ' . ($count === 1 ? $one : $many);
}
// Readable date: "Mar 15, 2024".
function nice_date(string $date): string {
    return date('M j, Y', strtotime($date));
}
// "edited" marker shown after a date, e.g. "3 days ago · edited"
function edited_tag(?string $editedAt): string {
    return $editedAt ? ' · <span class="muted" title="Edited ' . e($editedAt) . '">edited</span>' : '';
}
// A small "click to open" form, used for Reply, Edit and Delete-with-confirmation.
function inline_form(string $label, string $action, array $fields, string $body, string $class = ''): void { ?>
    <details class="reply-box <?= e($class) ?>">
      <summary><?= e($label) ?></summary>
      <form method="post" class="stack">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <?php foreach ($fields as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
        <?= $body ?>
      </form>
    </details>
<?php }

// ---------------------------------------------------------------------
// Reports (reviews, forum threads and forum replies all use these)
// ---------------------------------------------------------------------
// Which table and ID column each kind of reportable item lives in.
const REPORT_TABLES = [
    'review' => ['reviews', 'review_id'],
    'thread' => ['forums', 'forum_id'],
    'post'   => ['forum_posts', 'post_id'],
];

// Records that $reporterId reported this item and marks it as needing an admin.
// Each person can report an item only once (the database enforces this), so
// reporting it again does nothing.
function add_report(string $type, int $itemId, int $reporterId): void {
    [$table, $key] = REPORT_TABLES[$type];
    $added = query('INSERT IGNORE INTO reports (reporter_id, item_type, item_id) VALUES (?, ?, ?)', [$reporterId, $type, $itemId])->rowCount();
    if ($added) query("UPDATE $table SET flagged = 1 WHERE $key = ?", [$itemId]);
}

// An admin hid the item or dismissed the report: clear the flag and close its open reports.
// The report rows stay, so the Users tab can still count them.
function resolve_reports(string $type, int $itemId): void {
    [$table, $key] = REPORT_TABLES[$type];
    query("UPDATE $table SET flagged = 0 WHERE $key = ?", [$itemId]);
    query('UPDATE reports SET resolved_at = NOW() WHERE item_type = ? AND item_id = ? AND resolved_at IS NULL', [$type, $itemId]);
}

// IDs of items of this type the current user has reported, as [id => true].
function my_reported_ids(?array $user, string $type): array {
    if (!$user) return [];
    $ids = query('SELECT item_id FROM reports WHERE reporter_id = ? AND item_type = ?', [$user['user_id'], $type])->fetchAll(PDO::FETCH_COLUMN);
    return array_fill_keys(array_map('intval', $ids), true);
}

// The one Report control used everywhere, so it looks and behaves the same:
//  - Admins see "Reported" (red) plus "Dismiss report" on items with an open report.
//  - The person who reported it sees "Reported" (gray).
//  - Anyone else who's allowed to report sees a small red "Report" button.
//  - Everyone else sees nothing, so a report stays private to admins and the reporter.
// $fields are the hidden form fields (action, item ID) the page needs.
function report_control(?array $user = null, bool $canReport = false, bool $reportedByMe = false,
                        bool $flagged = false, array $reportFields = [], ?array $dismissFields = null): void {
    $isAdmin = $user && $user['role_type'] === 'admin';
    $hidden = fn(array $fields) => implode('', array_map(
        fn($k, $v) => '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">', array_keys($fields), $fields));
    if ($isAdmin && $flagged) {
        echo '<strong class="error-text report-label">Reported</strong>';
        if ($dismissFields) {
            echo '<form method="post" class="inline"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
               . $hidden($dismissFields) . '<button class="small">Dismiss report</button></form>';
        }
    } elseif ($reportedByMe) {
        echo '<span class="muted report-label">Reported</span>';
    } elseif ($canReport && !$isAdmin) {
        echo '<form method="post" class="inline"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
           . $hidden($reportFields) . '<button class="small report">Report</button></form>';
    }
}

// ---------------------------------------------------------------------
// Admin tools
// ---------------------------------------------------------------------
// Readable date and time: "Dec 2, 2026 at 2:50 AM".
function nice_datetime(string $timestamp): string {
    return date('M j, Y \a\t g:i A', strtotime($timestamp));
}
// The admin-only "⋯" menu on a movie (card or movie page). Opens a small dropdown with "Edit movie".
function movie_menu(?array $user, int $movieId): string {
    if (!$user || $user['role_type'] !== 'admin') return '';
    return '<details class="kebab"><summary title="Movie options" aria-label="Movie options">⋯</summary>'
         . '<div class="kebab-menu"><a href="add_movie.php?id=' . e($movieId) . '">Edit movie</a></div></details>';
}

function input(array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : '';
}
function page_start(string $title): void {
    $user = current_user();
    // ?v= changes whenever style.css changes, so browsers load the new version instead of a cached one.
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' · Moviezzz</title><link rel="stylesheet" href="style.css?v=5"></head><body><header><a class="brand" href="index.php">MOVIEZZZ</a><nav><a href="index.php">Movies</a> <a href="forums.php">Forums</a> ';
    if ($user) {
        if ($user['role_type'] === 'admin') {
    echo '<a href="admin.php">Admin Dashboard</a> ';
}
        echo '<a href="index.php?favorites=1">Favorites</a> <span>'.e($user['username']).'</span> <form class="inline" method="post" action="logout.php"><input type="hidden" name="csrf" value="'.e(csrf()).'"><button>Log out</button></form>';
    } else echo '<a href="login.php">Log in</a> <a href="register.php">Register</a>';
    echo '</nav></header><main><h1>'.e($title).'</h1>';
}
function page_end(): void {
    echo '</main><footer>Moviezzz · CSC 235 · Team N · Sample movies are fictional</footer></body></html>';
}
