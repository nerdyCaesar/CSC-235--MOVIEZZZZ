<?php
require __DIR__ . '/../app/bootstrap.php';

$id = filter_var(input($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit('Invalid movie ID.'); }

$movie = query(
    'SELECT m.*, ar.rating_name
     FROM movies m
     LEFT JOIN age_ratings ar ON ar.rating_id = m.rating_id
     WHERE m.movie_id = ? AND m.active = 1',
    [$id]
)->fetch();
if (!$movie) { http_response_code(404); exit('Movie not found.'); }

$user = current_user();
$error = '';

// ---------------------------------------------------------------------
// Form actions: review, delete review, favorite, unfavorite, vote, report.
// The user ID always comes from the session, never from the form.
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_user();
    check_csrf();
    $action = input($_POST, 'action');
    $me = (int)$user['user_id'];
    $reviewId = filter_var(input($_POST, 'review_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    // Votes and reports are only allowed on someone else's visible review of THIS movie.
    $canActOnReview = fn() => $reviewId && query(
        'SELECT 1 FROM reviews WHERE review_id = ? AND movie_id = ? AND user_id != ? AND active = 1',
        [$reviewId, $id, $me]
    )->fetchColumn();

    try {
        if ($action === 'review') {
            $stars = filter_var(input($_POST, 'stars'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
            $text = input($_POST, 'review_text');
            if (!$stars || mb_strlen($text) > 10000) {
                $error = 'Choose 1–5 stars and keep the review within 10,000 characters.';
            } else {
                // One review per user per movie: saving again updates it and marks it "edited".
                // Editing never unhides a review an admin has hidden.
                query(
                    'INSERT INTO reviews (movie_id, user_id, stars, review_text) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE stars = VALUES(stars), review_text = VALUES(review_text), edited_at = NOW()',
                    [$id, $me, $stars, $text ?: null]
                );
            }

        } elseif ($action === 'delete_review') {
            query('DELETE FROM reviews WHERE movie_id = ? AND user_id = ?', [$id, $me]);

        } elseif ($action === 'favorite') {
            // Saving twice does nothing (the favorites primary key is user + movie).
            query('INSERT IGNORE INTO favorites (user_id, movie_id) VALUES (?, ?)', [$me, $id]);

        } elseif ($action === 'unfavorite') {
            query('DELETE FROM favorites WHERE user_id = ? AND movie_id = ?', [$me, $id]);

        } elseif ($action === 'vote') {
            $vote = filter_var(input($_POST, 'vote'), FILTER_VALIDATE_INT);
            if (!in_array($vote, [1, -1], true)) {
                $error = 'Invalid vote.';
            } elseif (!$canActOnReview()) {
                $error = 'You cannot vote on this review.';
            } else {
                $existing = query('SELECT vote_value FROM review_votes WHERE review_id = ? AND user_id = ?', [$reviewId, $me])->fetchColumn();
                if ((int)$existing === $vote) {
                    // Clicking the same vote again removes it.
                    query('DELETE FROM review_votes WHERE review_id = ? AND user_id = ?', [$reviewId, $me]);
                } else {
                    // Add a new vote, or switch a like to a dislike (or back).
                    query(
                        'INSERT INTO review_votes (review_id, user_id, vote_value) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE vote_value = VALUES(vote_value)',
                        [$reviewId, $me, $vote]
                    );
                }
            }

        } elseif ($action === 'flag') {
            if (!$canActOnReview()) {
                $error = 'You cannot report this review.';
            } else {
                add_report('review', (int)$reviewId, $me);
            }

        } else {
            http_response_code(400);
            $error = 'Unknown action.';
        }

        if (!$error) {
            if (in_array($action, ['vote', 'flag'], true)) {
                // Votes and reports jump back to the review you clicked instead of the top of the page.
                header('Location: movie.php?id=' . $id . '#review-' . $reviewId);
            } else {
                // Each action gets its own confirmation message (shown at the top of the page).
                $messages = ['review' => 'review_saved', 'delete_review' => 'review_deleted',
                             'favorite' => 'favorited', 'unfavorite' => 'unfavorited'];
                header('Location: movie.php?id=' . $id . '&msg=' . $messages[$action]);
            }
            exit;
        }
    } catch (PDOException $ex) {
        error_log('Moviezzz save failed. SQLSTATE: ' . $ex->getCode());
        $error = 'Unable to save. Please try again.';
    }
}

// ---------------------------------------------------------------------
// Data for the page
// ---------------------------------------------------------------------
$stats = query('SELECT * FROM movie_rating_stats WHERE movie_id = ?', [$id])->fetch();
$genres = query(
    'SELECT g.genre_name FROM genres g JOIN movie_genres mg ON mg.genre_id = g.genre_id
     WHERE mg.movie_id = ? ORDER BY g.genre_name',
    [$id]
)->fetchAll(PDO::FETCH_COLUMN);
$actors = query(
    'SELECT a.actor_name FROM actors a JOIN movie_actors ma ON ma.actor_id = a.actor_id
     WHERE ma.movie_id = ? ORDER BY ma.billing_order IS NULL, ma.billing_order, a.actor_name',
    [$id]
)->fetchAll(PDO::FETCH_COLUMN);
$directors = query(
    'SELECT d.director_name FROM directors d JOIN movie_directors md ON md.director_id = d.director_id
     WHERE md.movie_id = ? ORDER BY d.director_name',
    [$id]
)->fetchAll(PDO::FETCH_COLUMN);

// Visible reviews with their like/dislike counts and the current user's own vote,
// all in one query (instead of two extra queries for every review).
$reviews = query(
    'SELECT r.*, c.username,
            TIMESTAMPDIFF(SECOND, r.created_at, NOW()) AS age_seconds,
            (SELECT COUNT(*) FROM review_votes v WHERE v.review_id = r.review_id AND v.vote_value = 1) AS likes,
            (SELECT COUNT(*) FROM review_votes v WHERE v.review_id = r.review_id AND v.vote_value = -1) AS dislikes,
            (SELECT v.vote_value FROM review_votes v WHERE v.review_id = r.review_id AND v.user_id = ?) AS my_vote
     FROM reviews r
     JOIN credentials c ON c.user_id = r.user_id
     WHERE r.movie_id = ? AND r.active = 1
     ORDER BY r.created_at DESC
     LIMIT 100',
    [$user['user_id'] ?? 0, $id]
)->fetchAll();
$myReports = my_reported_ids($user, 'review');
$mine = $user ? query('SELECT * FROM reviews WHERE movie_id = ? AND user_id = ?', [$id, $user['user_id']])->fetch() : false;
$favorite = $user ? query('SELECT 1 FROM favorites WHERE movie_id = ? AND user_id = ?', [$id, $user['user_id']])->fetchColumn() : false;

$notices = [
    'review_saved'   => 'Your review was saved.',
    'review_deleted' => 'Your review was deleted.',
    'favorited'      => 'Added to your favorites.',
    'unfavorited'    => 'Removed from your favorites.',
    'movie_added'    => 'Movie added to the catalog.',
    'movie_updated'  => 'Movie updated.',
];
$msg = input($_GET, 'msg');

page_start($movie['movie_title']);
?>
<?= movie_menu($user, (int)$id) ?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<?php if (isset($notices[$msg])): ?><p class="notice"><?= e($notices[$msg]) ?></p><?php endif; ?>

<!-- Movie details -->
<p><?= e($movie['synopsis']) ?></p>
<p>
    <strong><?= e($stats['average_rating'] ?? 'Unrated') ?></strong> <?= $stats ? '/ 5' : '' ?>
    · <?= e(plural((int)($stats['review_count'] ?? 0), 'review', 'reviews')) ?>
</p>
<p>
    <?= e($movie['runtime_minutes'] ? $movie['runtime_minutes'] . ' minutes' : 'Runtime unknown') ?>
    · <?= e($movie['rating_name'] ?? 'Age rating unknown') ?>
    · <?= e($movie['release_date'] ? nice_date($movie['release_date']) : 'Release date unknown') ?>
</p>
<p>
    <strong>Genres:</strong> <?= e(implode(', ', $genres)) ?><br>
    <strong>Cast:</strong> <?= e(implode(', ', $actors)) ?><br>
    <strong>Directors:</strong> <?= e(implode(', ', $directors)) ?>
</p>

<?php if ($user): ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="<?= $favorite ? 'unfavorite' : 'favorite' ?>">
    <button><?= $favorite ? 'Remove favorite' : 'Save to favorites' ?></button>
</form>

<!-- Your review -->
<hr>
<h2><?= $mine ? 'Update your review' : 'Your review' ?></h2>
<?php if ($mine && !$mine['active']): ?>
<p class="notice">Your review is hidden by moderation. Updating it keeps it hidden until an administrator restores it.</p>
<?php endif; ?>
<form method="post" class="stack">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="review">
    <label>Stars
        <select name="stars" required>
            <?php if (!$mine): ?><option value="" selected disabled>Choose…</option><?php endif; ?>
            <?php for ($i = 1; $i <= 5; $i++): ?>
            <option value="<?= $i ?>" <?= $mine && (int)$mine['stars'] === $i ? 'selected' : '' ?>><?= $i ?></option>
            <?php endfor; ?>
        </select>
    </label>
    <label>Written review (optional)<textarea rows="5" name="review_text" maxlength="10000"><?= e($mine['review_text'] ?? '') ?></textarea></label>
    <button>Save review</button>
</form>
<?php if ($mine): ?>
<div class="actions">
    <?php inline_form('Delete my review', 'delete_review', [],
        '<p class="muted">Delete your review? This can\'t be undone.</p><button class="small danger">Yes, delete</button>', 'delete-box'); ?>
</div>
<?php endif; ?>
<?php else: ?>
<p><a href="login.php">Log in</a> to review or save this movie.</p>
<?php endif; ?>

<p><a href="forums.php?movie=<?= e($id) ?>">Discuss this movie in the forums</a></p>

<!-- Community reviews -->
<hr>
<h2>Community reviews</h2>
<?php if (!$reviews): ?><p>No visible reviews yet.</p><?php endif; ?>

<?php foreach ($reviews as $r): ?>
    <article id="review-<?= e($r['review_id']) ?>">
        <h3><?= e($r['username']) ?> · <?= e($r['stars']) ?>/5</h3>
        <p class="thread-meta">
            <?= time_tag((int)$r['age_seconds'], $r['created_at']) ?><?= edited_tag($r['edited_at']) ?>
            · <?= e(plural((int)$r['likes'], 'like', 'likes')) ?> · <?= e(plural((int)$r['dislikes'], 'dislike', 'dislikes')) ?>
        </p>
        <?php // Kept on one line: .review-text keeps whitespace, so spaces here would show up as an indent. ?>
        <?php if ($r['review_text'] !== null && $r['review_text'] !== ''): ?><p class="review-text"><?= e($r['review_text']) ?></p><?php endif; ?>

        <div class="actions">
        <?php if ($user && (int)$user['user_id'] !== (int)$r['user_id']): ?>
            <form method="post" class="inline">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="action" value="vote">
                <input type="hidden" name="review_id" value="<?= e($r['review_id']) ?>">
                <input type="hidden" name="vote" value="1">
                <button><?= (int)$r['my_vote'] === 1 ? 'Unlike' : 'Like' ?></button>
            </form>
            <form method="post" class="inline">
                <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                <input type="hidden" name="action" value="vote">
                <input type="hidden" name="review_id" value="<?= e($r['review_id']) ?>">
                <input type="hidden" name="vote" value="-1">
                <button><?= (int)$r['my_vote'] === -1 ? 'Remove dislike' : 'Dislike' ?></button>
            </form>
        <?php endif; ?>
        <?php
        // Report button / "Reported" label (only admins and the reporter ever see "Reported").
        // Admins dismiss or hide reported reviews from the Admin Dashboard.
        report_control($user,
            canReport: $user && (int)$user['user_id'] !== (int)$r['user_id'],
            reportedByMe: isset($myReports[(int)$r['review_id']]),
            flagged: (bool)$r['flagged'],
            reportFields: ['action' => 'flag', 'review_id' => $r['review_id']]);
        ?>
        </div>
    </article>
<?php endforeach; ?>

<?php page_end(); ?>
