<?php
require __DIR__ . '/../app/bootstrap.php';

$admin = require_admin();

// Tabs: admin.php?tab=reviews (default), ?tab=forums, ?tab=suggestions and ?tab=users
$tab = in_array(input($_GET, 'tab'), ['forums', 'suggestions', 'users'], true) ? input($_GET, 'tab') : 'reviews';
// On the reviews tab, ?all=1 shows every review instead of only reported ones.
$showAll = input($_GET, 'all') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = input($_POST, 'action');
    $back = 'admin.php?tab=' . $tab . ($showAll ? '&all=1' : '');

    $reviewId = filter_var(input($_POST, 'review_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $suggestionId = filter_var(input($_POST, 'suggestion_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $forumId = filter_var(input($_POST, 'forum_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $postId = filter_var(input($_POST, 'post_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $userId = filter_var(input($_POST, 'user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($reviewId && in_array($action, ['hide', 'restore'], true)) {
        // Hiding or restoring a review also resolves any report on it.
        query('UPDATE reviews SET active = ? WHERE review_id = ?', [$action === 'restore' ? 1 : 0, $reviewId]);
        resolve_reports('review', $reviewId);
        $back .= '#review-' . $reviewId;
    } elseif ($reviewId && $action === 'clear_flag') {
        // Admin looked at the report and decided the review is fine.
        resolve_reports('review', $reviewId);
        $back .= '#review-' . $reviewId;
    } elseif ($forumId && in_array($action, ['hide_thread', 'restore_thread'], true)) {
        // Hiding or restoring a thread also resolves any report on it.
        query('UPDATE forums SET active = ? WHERE forum_id = ?', [$action === 'restore_thread' ? 1 : 0, $forumId]);
        resolve_reports('thread', $forumId);
        $back .= '#thread-' . $forumId;
    } elseif ($forumId && $action === 'clear_thread_flag') {
        resolve_reports('thread', $forumId);
        $back .= '#thread-' . $forumId;
    } elseif ($postId && in_array($action, ['hide_post', 'restore_post'], true)) {
        // Same for a reply.
        query('UPDATE forum_posts SET active = ? WHERE post_id = ?', [$action === 'restore_post' ? 1 : 0, $postId]);
        resolve_reports('post', $postId);
        $back .= '#post-' . $postId;
    } elseif ($postId && $action === 'clear_post_flag') {
        resolve_reports('post', $postId);
        $back .= '#post-' . $postId;
    } elseif ($userId && in_array($action, ['deactivate', 'reactivate'], true)) {
        // Deactivated users are logged out on their next click and can't log in.
        // Their posts stay up, like Reddit. Admins (including yourself) can't be deactivated,
        // so the site can never be left without an admin.
        $isAdminTarget = query("SELECT 1 FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND r.role_type = 'admin'", [$userId])->fetchColumn();
        if (!$isAdminTarget) {
            query('UPDATE users SET active = ? WHERE user_id = ?', [$action === 'reactivate' ? 1 : 0, $userId]);
        }
        $back = 'admin.php?tab=users' . (input($_GET, 'sort') !== '' ? '&sort=' . urlencode(input($_GET, 'sort')) : '') . '#user-' . $userId;
    } elseif ($suggestionId && in_array($action, ['mark_added', 'dismiss', 'reopen'], true)) {
        $status = ['mark_added' => 'added', 'dismiss' => 'dismissed', 'reopen' => 'new'][$action];
        query('UPDATE movie_suggestions SET status = ? WHERE suggestion_id = ?', [$status, $suggestionId]);
        $back .= '#suggestion-' . $suggestionId;
    }

    header('Location: ' . $back);
    exit;
}

// Counts for the tab badges.
$flaggedCount = (int)query('SELECT COUNT(*) FROM reviews WHERE flagged = 1')->fetchColumn();
$newSuggestions = (int)query("SELECT COUNT(*) FROM movie_suggestions WHERE status = 'new'")->fetchColumn();
$flaggedForumCount = (int)query('SELECT (SELECT COUNT(*) FROM forums WHERE flagged = 1) + (SELECT COUNT(*) FROM forum_posts WHERE flagged = 1)')->fetchColumn();

page_start('Admin Dashboard');
?>
<nav class="tabs">
    <a href="admin.php?tab=reviews" class="<?= $tab === 'reviews' ? 'active' : '' ?>">
        Flagged reviews<?php if ($flaggedCount): ?><span class="badge"><?= e($flaggedCount) ?></span><?php endif; ?>
    </a>
    <a href="admin.php?tab=forums" class="<?= $tab === 'forums' ? 'active' : '' ?>">
        Flagged forums<?php if ($flaggedForumCount): ?><span class="badge"><?= e($flaggedForumCount) ?></span><?php endif; ?>
    </a>
    <a href="admin.php?tab=suggestions" class="<?= $tab === 'suggestions' ? 'active' : '' ?>">
        Movie suggestions<?php if ($newSuggestions): ?><span class="badge"><?= e($newSuggestions) ?></span><?php endif; ?>
    </a>
    <a href="admin.php?tab=users" class="<?= $tab === 'users' ? 'active' : '' ?>">Users</a>
</nav>

<?php if ($tab === 'reviews'): ?>
<?php
$reviews = query(
    'SELECT r.review_id, r.stars, r.review_text, r.active, r.flagged, r.created_at, r.edited_at,
            c.username, m.movie_id, m.movie_title,
            TIMESTAMPDIFF(SECOND, r.created_at, NOW()) AS age_seconds
     FROM reviews r
     JOIN credentials c ON c.user_id = r.user_id
     JOIN movies m ON m.movie_id = r.movie_id' .
    ($showAll ? '' : ' WHERE r.flagged = 1') . '
     ORDER BY r.flagged DESC, r.created_at DESC'
)->fetchAll();
?>
<h2>Manage Flagged Reviews</h2>
<p class="muted">
    <?php if ($showAll): ?>
        Showing all reviews, reported ones first. <a href="admin.php?tab=reviews">Show only reported reviews</a>
    <?php else: ?>
        Reviews users have reported. <a href="admin.php?tab=reviews&amp;all=1">Show all reviews</a> to hide or restore any review.
    <?php endif; ?>
    Reported forum threads and replies are in the <a href="admin.php?tab=forums">Flagged forums</a> tab.
</p>

<?php if (!$reviews): ?><p>No reported reviews right now.</p><?php endif; ?>
<?php foreach ($reviews as $r): ?>
    <article id="review-<?= e($r['review_id']) ?>" class="report-card">
        <h3><?= e($r['movie_title']) ?></h3>
        <p class="thread-meta">
            <strong><?= e($r['username']) ?></strong> · <?= e($r['stars']) ?>/5 · <?= time_tag((int)$r['age_seconds'], $r['created_at']) ?><?= edited_tag($r['edited_at']) ?>
            · <?= $r['active'] ? 'Visible' : '<strong class="error-text">Hidden</strong>' ?>
            <?php if ($r['flagged']): ?> · <strong class="error-text">Reported</strong><?php endif; ?>
        </p>
        <?php if ($r['review_text'] !== null && $r['review_text'] !== ''): ?><p class="review-text"><?= e($r['review_text']) ?></p><?php endif; ?>
        <div class="actions">
            <?php // Hidden reviews don't show on the movie page, so link to the movie itself. ?>
            <a class="button" href="movie.php?id=<?= e($r['movie_id']) ?><?= $r['active'] ? '#review-' . e($r['review_id']) : '' ?>"><?= $r['active'] ? 'Go to review' : 'Go to movie' ?></a>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="review_id" value="<?= e($r['review_id']) ?>">
                <input type="hidden" name="action" value="<?= $r['active'] ? 'hide' : 'restore' ?>">
                <button><?= $r['active'] ? 'Hide review' : 'Restore review' ?></button>
            </form>
            <?php if ($r['flagged']): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="review_id" value="<?= e($r['review_id']) ?>">
                <input type="hidden" name="action" value="clear_flag">
                <button>Dismiss report</button>
            </form>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>

<?php elseif ($tab === 'forums'): ?>
<?php
// Reported threads, with the thread's opening post so the admin can see what was reported.
$threads = query(
    "SELECT f.forum_id, f.forum_title, f.active, f.created_at, c.username, m.movie_title,
            TIMESTAMPDIFF(SECOND, f.created_at, NOW()) AS age_seconds,
            (SELECT p.post_text FROM forum_posts p WHERE p.forum_id = f.forum_id AND p.parent_post_id IS NULL
             ORDER BY p.post_id LIMIT 1) AS opening_text
     FROM forums f
     JOIN credentials c ON c.user_id = f.user_id
     LEFT JOIN movies m ON m.movie_id = f.movie_id
     WHERE f.flagged = 1
     ORDER BY f.created_at DESC"
)->fetchAll();
// Reported replies, with the thread they're in.
$posts = query(
    "SELECT p.post_id, p.forum_id, p.post_text, p.active, p.created_at, c.username, f.forum_title,
            TIMESTAMPDIFF(SECOND, p.created_at, NOW()) AS age_seconds
     FROM forum_posts p
     JOIN credentials c ON c.user_id = p.user_id
     JOIN forums f ON f.forum_id = p.forum_id
     WHERE p.flagged = 1
     ORDER BY p.created_at DESC"
)->fetchAll();
?>
<h2>Manage Flagged Forums</h2>
<p class="muted">Threads and replies users have reported. Hide or dismiss them here, or open them to see the full conversation.</p>

<h3>Reported threads</h3>
<?php if (!$threads): ?><p>No reported threads right now.</p><?php endif; ?>
<?php foreach ($threads as $t): ?>
    <article id="thread-<?= e($t['forum_id']) ?>" class="report-card">
        <h3><?= e($t['forum_title']) ?></h3>
        <p class="thread-meta">
            Started by <?= e($t['username']) ?> · <?= time_tag((int)$t['age_seconds'], $t['created_at']) ?>
            <?php if ($t['movie_title']): ?> · About <?= e($t['movie_title']) ?><?php endif; ?>
            · <?= $t['active'] ? 'Visible' : '<strong class="error-text">Hidden</strong>' ?>
            · <strong class="error-text">Reported</strong>
        </p>
        <?php if ($t['opening_text'] !== null): ?><p class="review-text"><?= e($t['opening_text']) ?></p><?php endif; ?>
        <div class="actions">
            <a class="button" href="forum.php?id=<?= e($t['forum_id']) ?>">Go to forum</a>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="forum_id" value="<?= e($t['forum_id']) ?>">
                <input type="hidden" name="action" value="<?= $t['active'] ? 'hide_thread' : 'restore_thread' ?>">
                <button><?= $t['active'] ? 'Hide thread' : 'Restore thread' ?></button>
            </form>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="forum_id" value="<?= e($t['forum_id']) ?>">
                <input type="hidden" name="action" value="clear_thread_flag">
                <button>Dismiss report</button>
            </form>
        </div>
    </article>
<?php endforeach; ?>

<h3>Reported replies</h3>
<?php if (!$posts): ?><p>No reported replies right now.</p><?php endif; ?>
<?php foreach ($posts as $p): ?>
    <article id="post-<?= e($p['post_id']) ?>" class="report-card">
        <h3>Reply in <?= e($p['forum_title']) ?></h3>
        <p class="thread-meta">
            <strong><?= e($p['username']) ?></strong> · <?= time_tag((int)$p['age_seconds'], $p['created_at']) ?>
            · <?= $p['active'] ? 'Visible' : '<strong class="error-text">Hidden</strong>' ?>
            · <strong class="error-text">Reported</strong>
        </p>
        <p class="review-text"><?= e($p['post_text']) ?></p>
        <div class="actions">
            <a class="button" href="forum.php?id=<?= e($p['forum_id']) ?>#post-<?= e($p['post_id']) ?>">Go to reply</a>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="post_id" value="<?= e($p['post_id']) ?>">
                <input type="hidden" name="action" value="<?= $p['active'] ? 'hide_post' : 'restore_post' ?>">
                <button><?= $p['active'] ? 'Hide reply' : 'Restore reply' ?></button>
            </form>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="post_id" value="<?= e($p['post_id']) ?>">
                <input type="hidden" name="action" value="clear_post_flag">
                <button>Dismiss report</button>
            </form>
        </div>
    </article>
<?php endforeach; ?>

<?php elseif ($tab === 'users'): ?>
<?php
// ---------------------------------------------------------------------
// USERS TAB: every account, its info, and everything it has posted.
// "Posts" = reviews + forum threads + forum replies (deleted ones not counted).
// "Reported" = how many times anything this user posted has been reported, ever
// (dismissed reports still count, since that history is kept in the reports table).
// ---------------------------------------------------------------------
$userSorts = [
    'joined_asc'    => ['Joined: oldest first',   'u.created_at ASC'],
    'joined_desc'   => ['Joined: newest first',   'u.created_at DESC'],
    'posts_asc'     => ['Posts: fewest first',    'post_count ASC'],
    'posts_desc'    => ['Posts: most first',      'post_count DESC'],
    'reported_desc' => ['Reported: most first',   'report_count DESC'],
    'reported_asc'  => ['Reported: fewest first', 'report_count ASC'],
];
$userSort = array_key_exists(input($_GET, 'sort'), $userSorts) ? input($_GET, 'sort') : 'joined_asc';

$users = query(
    "SELECT u.user_id, u.active, u.created_at, c.username, ct.first_name, ct.last_name, ct.email, r.role_type,
            TIMESTAMPDIFF(SECOND, u.created_at, NOW()) AS age_seconds,
            (SELECT COUNT(*) FROM reviews rv WHERE rv.user_id = u.user_id) AS review_count,
            (SELECT COUNT(*) FROM forums f WHERE f.user_id = u.user_id AND f.deleted_at IS NULL) AS thread_count,
            (SELECT COUNT(*) FROM forum_posts p WHERE p.user_id = u.user_id AND p.deleted_at IS NULL
               AND p.post_id <> (SELECT MIN(op.post_id) FROM forum_posts op WHERE op.forum_id = p.forum_id AND op.parent_post_id IS NULL)
            ) AS reply_count,
            (SELECT COUNT(*) FROM reports rp JOIN reviews rv ON rp.item_type = 'review' AND rv.review_id = rp.item_id WHERE rv.user_id = u.user_id)
          + (SELECT COUNT(*) FROM reports rp JOIN forums f ON rp.item_type = 'thread' AND f.forum_id = rp.item_id WHERE f.user_id = u.user_id)
          + (SELECT COUNT(*) FROM reports rp JOIN forum_posts p ON rp.item_type = 'post' AND p.post_id = rp.item_id WHERE p.user_id = u.user_id)
            AS report_count
     FROM users u
     JOIN credentials c ON c.user_id = u.user_id
     JOIN contacts ct ON ct.contact_id = u.contact_id
     JOIN roles r ON r.role_id = u.role_id"
)->fetchAll();
foreach ($users as &$u) {
    $u['post_count'] = $u['review_count'] + $u['thread_count'] + $u['reply_count'];
}
unset($u);
// Sort in PHP (post_count is added up above).
// Join date uses the account ID as a tiebreaker, since two accounts can be made in the same second.
// Other sorts fall back to oldest account first when counts are tied.
[$sortField, $sortDir] = explode(' ', str_replace(['u.created_at'], ['created_at'], $userSorts[$userSort][1]));
usort($users, function ($a, $b) use ($sortField, $sortDir) {
    $byJoin = [$a['created_at'], (int)$a['user_id']] <=> [$b['created_at'], (int)$b['user_id']];
    if ($sortField === 'created_at') return $sortDir === 'DESC' ? -$byJoin : $byJoin;
    $cmp = (int)$a[$sortField] <=> (int)$b[$sortField];
    if ($sortDir === 'DESC') $cmp = -$cmp;
    return $cmp ?: $byJoin;
});

// Everything each user has posted, loaded in three queries and grouped by user.
// Each item gets: type, title, text, link, status, open report, times reported, date.
$items = [];
$reportCount = fn(string $type, string $col) => "(SELECT COUNT(*) FROM reports rp WHERE rp.item_type = '$type' AND rp.item_id = $col)";
foreach (query("SELECT rv.review_id, rv.user_id, rv.stars, rv.review_text AS body, rv.active, rv.flagged, rv.created_at,
                       NULL AS deleted_at, m.movie_title, m.movie_id,
                       TIMESTAMPDIFF(SECOND, rv.created_at, NOW()) AS age_seconds, {$reportCount('review', 'rv.review_id')} AS times_reported
                FROM reviews rv JOIN movies m ON m.movie_id = rv.movie_id")->fetchAll() as $r) {
    $items[$r['user_id']][] = $r + ['type' => 'Review', 'title' => $r['movie_title'] . ' · ' . $r['stars'] . '/5',
                                    'link' => 'movie.php?id=' . $r['movie_id'] . '#review-' . $r['review_id']];
}
foreach (query("SELECT f.forum_id, f.user_id, f.forum_title, f.active, f.flagged, f.created_at, f.deleted_at,
                       (SELECT op.post_text FROM forum_posts op WHERE op.forum_id = f.forum_id AND op.parent_post_id IS NULL ORDER BY op.post_id LIMIT 1) AS body,
                       TIMESTAMPDIFF(SECOND, f.created_at, NOW()) AS age_seconds, {$reportCount('thread', 'f.forum_id')} AS times_reported
                FROM forums f")->fetchAll() as $t) {
    $items[$t['user_id']][] = $t + ['type' => 'Thread', 'title' => $t['forum_title'], 'link' => 'forum.php?id=' . $t['forum_id']];
}
foreach (query("SELECT p.post_id, p.forum_id, p.user_id, p.post_text AS body, p.active, p.flagged, p.created_at, p.deleted_at, f.forum_title,
                       TIMESTAMPDIFF(SECOND, p.created_at, NOW()) AS age_seconds, {$reportCount('post', 'p.post_id')} AS times_reported
                FROM forum_posts p JOIN forums f ON f.forum_id = p.forum_id
                WHERE p.post_id <> (SELECT MIN(op.post_id) FROM forum_posts op WHERE op.forum_id = p.forum_id AND op.parent_post_id IS NULL)")->fetchAll() as $p) {
    $items[$p['user_id']][] = $p + ['type' => 'Reply', 'title' => 'in ' . $p['forum_title'],
                                    'link' => 'forum.php?id=' . $p['forum_id'] . '#post-' . $p['post_id']];
}
// Reported (open report) items on top, then newest first.
foreach ($items as &$list) {
    usort($list, fn($a, $b) => [(int)$b['flagged'], $b['created_at']] <=> [(int)$a['flagged'], $a['created_at']]);
}
unset($list);
?>
<h2>Users</h2>
<form method="get" class="filters compact">
    <input type="hidden" name="tab" value="users">
    <label>Sort by<select name="sort" onchange="this.form.submit()">
        <?php foreach ($userSorts as $key => [$label]): ?>
        <option value="<?= e($key) ?>" <?= $userSort === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select></label>
    <noscript><button>Sort</button></noscript>
</form>
<p class="muted"><?= e(count($users)) ?> accounts. Posts = reviews + threads + replies. Reported = total times anything they posted was reported. Click a user to see their info and posts.</p>

<?php foreach ($users as $u): $mine = $items[$u['user_id']] ?? []; ?>
<details class="user-card" id="user-<?= e($u['user_id']) ?>">
    <summary>
        <strong><?= e($u['username']) ?></strong>
        <?php if ($u['role_type'] === 'admin'): ?><span class="pill">admin</span><?php endif; ?>
        <?php if (!$u['active']): ?><span class="pill muted-pill">deactivated</span><?php endif; ?>
        <span class="muted">· joined <?= time_tag((int)$u['age_seconds'], $u['created_at']) ?>
        · <?= e(plural((int)$u['post_count'], 'post', 'posts')) ?></span>
        <?php if ($u['report_count']): ?><span class="error-text">· reported <?= e($u['report_count']) ?>×</span><?php endif; ?>
    </summary>
    <div class="user-body">
        <p>
            <strong>Name:</strong> <?= e($u['first_name'] . ' ' . $u['last_name']) ?><br>
            <strong>Email:</strong> <?= e($u['email']) ?><br>
            <strong>Role:</strong> <?= e($u['role_type']) ?> · <strong>Status:</strong> <?= $u['active'] ? 'Active' : 'Deactivated' ?><br>
            <strong>Joined:</strong> <?= e(nice_datetime($u['created_at'])) ?><br>
            <strong>Posts:</strong> <?= e(plural((int)$u['review_count'], 'review', 'reviews')) ?> · <?= e(plural((int)$u['thread_count'], 'thread', 'threads')) ?> · <?= e(plural((int)$u['reply_count'], 'reply', 'replies')) ?>
            · <strong>Times reported:</strong> <?= e($u['report_count']) ?>
        </p>
        <?php if ($u['role_type'] !== 'admin'): ?>
        <form method="post" action="admin.php?tab=users&amp;sort=<?= e($userSort) ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="user_id" value="<?= e($u['user_id']) ?>">
            <input type="hidden" name="action" value="<?= $u['active'] ? 'deactivate' : 'reactivate' ?>">
            <button class="small<?= $u['active'] ? ' danger' : '' ?>"><?= $u['active'] ? 'Deactivate account' : 'Reactivate account' ?></button>
            <span class="muted"><?= $u['active'] ? 'They\'ll be logged out and can\'t log in. Their posts stay up.' : 'They can log in again.' ?></span>
        </form>
        <?php endif; ?>
        <?php if (!$mine): ?><p class="muted">No posts yet.</p><?php endif; ?>
        <?php foreach ($mine as $it): ?>
        <div class="user-item<?= $it['flagged'] ? ' flagged' : '' ?>">
            <p class="thread-meta">
                <strong><?= e($it['type']) ?></strong> · <?= e($it['title']) ?> · <?= time_tag((int)$it['age_seconds'], $it['created_at']) ?>
                <?php if ($it['flagged']): ?> · <strong class="error-text">Reported (open)</strong><?php endif; ?>
                <?php if ($it['times_reported']): ?> · reported <?= e($it['times_reported']) ?>×<?php endif; ?>
                <?php if ($it['deleted_at']): ?> · <em>deleted by user</em><?php elseif (!$it['active']): ?> · <strong class="error-text">Hidden</strong><?php endif; ?>
            </p>
            <?php if (!$it['deleted_at'] && $it['body'] !== null && $it['body'] !== ''): ?><p class="review-text"><?= e($it['body']) ?></p><?php endif; ?>
            <?php if (!$it['deleted_at']): ?><a href="<?= e($it['link']) ?>">Go to <?= e(strtolower($it['type'])) ?></a><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</details>
<?php endforeach; ?>

<?php else: ?>
<?php
// New suggestions first, then handled ones, newest first within each group.
$suggestions = query(
    "SELECT s.*, c.username, TIMESTAMPDIFF(SECOND, s.created_at, NOW()) AS age_seconds
     FROM movie_suggestions s
     JOIN credentials c ON c.user_id = s.user_id
     ORDER BY s.status = 'new' DESC, s.created_at DESC
     LIMIT 200"
)->fetchAll();
?>
<h2>Movie Suggestions</h2>
<p class="muted">Movies users want added. "Add this movie" opens the Add a movie form with the title filled in and marks the suggestion as added when you save. "Mark as added" is for movies you've already added another way.</p>

<?php if (!$suggestions): ?><p>No suggestions yet.</p><?php endif; ?>
<?php foreach ($suggestions as $s): ?>
    <article id="suggestion-<?= e($s['suggestion_id']) ?>">
        <p class="status status-<?= e($s['status']) ?>"><?= e($s['status']) ?></p>
        <h3><?= e($s['suggested_title']) ?><?php if ($s['release_year']): ?> (<?= e($s['release_year']) ?>)<?php endif; ?></h3>
        <p class="thread-meta">Suggested by <?= e($s['username']) ?> · <?= time_tag((int)$s['age_seconds'], $s['created_at']) ?></p>
        <?php if ($s['note']): ?><p class="review-text"><?= e($s['note']) ?></p><?php endif; ?>
        <div class="actions">
            <?php if ($s['status'] === 'new'): ?>
            <a class="button" href="add_movie.php?suggestion=<?= e($s['suggestion_id']) ?>">Add this movie</a>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="suggestion_id" value="<?= e($s['suggestion_id']) ?>">
                <input type="hidden" name="action" value="mark_added">
                <button>Mark as added</button>
            </form>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="suggestion_id" value="<?= e($s['suggestion_id']) ?>">
                <input type="hidden" name="action" value="dismiss">
                <button>Dismiss</button>
            </form>
            <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="suggestion_id" value="<?= e($s['suggestion_id']) ?>">
                <input type="hidden" name="action" value="reopen">
                <button class="small">Move back to new</button>
            </form>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
<?php endif; ?>

<?php page_end(); ?>
