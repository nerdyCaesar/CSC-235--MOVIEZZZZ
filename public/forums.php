<?php
require __DIR__ . '/../app/bootstrap.php';
$user = current_user();
$error = '';

// Optional filter: forums.php?movie=3 shows only threads about that movie.
$movieId = filter_var(input($_GET, 'movie'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$movie = $movieId ? query('SELECT movie_id, movie_title FROM movies WHERE movie_id = ? AND active = 1', [$movieId])->fetch() : false;
if ($movieId && !$movie) { http_response_code(404); exit('Movie not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_user();
    check_csrf();

    $title = input($_POST, 'forum_title');
    $text = input($_POST, 'post_text');
    $threadMovie = filter_var(input($_POST, 'movie_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

    if ($title === '' || strlen($title) > 200 || $text === '' || strlen($text) > 10000) {
        $error = 'Enter a title (up to 200 characters) and a first post (up to 10,000 characters).';
    } elseif ($threadMovie && !query('SELECT 1 FROM movies WHERE movie_id = ? AND active = 1', [$threadMovie])->fetchColumn()) {
        $error = 'Choose a valid movie or leave it blank.';
    } else {
        // A thread and its first post are saved together, or not at all.
        $pdo = db();
        $pdo->beginTransaction();
        try {
            query('INSERT INTO forums (movie_id, user_id, forum_title) VALUES (?, ?, ?)', [$threadMovie, $user['user_id'], $title]);
            $forumId = $pdo->lastInsertId();
            query('INSERT INTO forum_posts (forum_id, user_id, post_text) VALUES (?, ?, ?)', [$forumId, $user['user_id'], $text]);
            $pdo->commit();
            header('Location: forum.php?id=' . $forumId);
            exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Moviezzz thread save failed. SQLSTATE: ' . $ex->getCode());
            $error = 'Unable to create the thread. Please try again.';
        }
    }
}

// One query for the whole list: author, movie, reply count and vote score.
// Hidden threads never show. A deleted thread shows only while it still has replies (like Reddit).
$where = "f.active = 1 AND (f.deleted_at IS NULL OR EXISTS (
            SELECT 1 FROM forum_posts lp WHERE lp.forum_id = f.forum_id AND lp.active = 1 AND lp.deleted_at IS NULL
              AND lp.post_id <> (SELECT MIN(op.post_id) FROM forum_posts op WHERE op.forum_id = f.forum_id AND op.parent_post_id IS NULL)))";
$params = [];
if ($movieId) { $where .= ' AND f.movie_id = ?'; $params[] = $movieId; }
$threads = query(
    "SELECT f.forum_id, f.forum_title, f.created_at, f.deleted_at, c.username, m.movie_title,
            TIMESTAMPDIFF(SECOND, f.created_at, NOW()) AS age_seconds,
            (SELECT COUNT(*) FROM forum_posts p WHERE p.forum_id = f.forum_id AND p.active = 1 AND p.deleted_at IS NULL) AS post_count,
            (SELECT COALESCE(SUM(v.vote_value), 0) FROM forum_votes v WHERE v.forum_id = f.forum_id) AS score
     FROM forums f
     JOIN credentials c ON c.user_id = f.user_id
     LEFT JOIN movies m ON m.movie_id = f.movie_id
     WHERE $where
     ORDER BY score DESC, f.created_at DESC
     LIMIT 100",
    $params
)->fetchAll();
$movies = query('SELECT movie_id, movie_title FROM movies WHERE active = 1 ORDER BY movie_title')->fetchAll();

page_start($movie ? 'Forums: ' . $movie['movie_title'] : 'Forums');
?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<?php if (input($_GET, 'msg') === 'thread_deleted'): ?><p class="notice">Your thread was deleted.</p><?php endif; ?>
<?php if ($movie): ?>
<p><a href="movie.php?id=<?= e($movie['movie_id']) ?>">Back to <?= e($movie['movie_title']) ?></a> · <a href="forums.php">All threads</a></p>
<?php endif; ?>

<?php if (!$threads): ?><p>No threads yet. Start the first one.</p><?php endif; ?>
<?php foreach ($threads as $t): ?>
<article>
    <h2><a href="forum.php?id=<?= e($t['forum_id']) ?>"><?= e($t['forum_title']) ?></a></h2>
    <p class="thread-meta">
        Started by <?= $t['deleted_at'] ? '[deleted]' : e($t['username']) ?> · <?= time_tag((int)$t['age_seconds'], $t['created_at']) ?>
        <?php if ($t['movie_title']): ?> · About <?= e($t['movie_title']) ?><?php endif; ?>
        · <?= e(plural((int)$t['post_count'], 'post', 'posts')) ?> · Score <?= e($t['score']) ?>
    </p>
</article>
<?php endforeach; ?>

<hr>
<h2>Start a thread</h2>
<?php if ($user): ?>
<form method="post" class="stack">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <label>Title<input name="forum_title" required maxlength="200" value="<?= e(input($_POST, 'forum_title')) ?>"></label>
    <label>Movie (optional)
        <select name="movie_id">
            <option value="">General discussion</option>
            <?php foreach ($movies as $m): ?>
            <option value="<?= e($m['movie_id']) ?>" <?= (int)$m['movie_id'] === (int)($movieId ?? input($_POST, 'movie_id')) ? 'selected' : '' ?>><?= e($m['movie_title']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>First post<textarea rows="5" name="post_text" required maxlength="10000"><?= e(input($_POST, 'post_text')) ?></textarea></label>
    <button>Create thread</button>
</form>
<?php else: ?>
<p><a href="login.php">Log in</a> to start a thread.</p>
<?php endif; ?>
<?php page_end(); ?>
