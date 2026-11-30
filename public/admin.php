
<?php
require __DIR__ . '/../app/bootstrap.php';

$admin = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $reviewId = filter_var(
        input($_POST, 'review_id'),
        FILTER_VALIDATE_INT
    );

    $action = input($_POST, 'action');

    if ($reviewId && in_array($action, ['hide', 'restore'], true)) {
        $active = $action === 'restore' ? 1 : 0;

        query(
            'UPDATE reviews SET active = ? WHERE review_id = ?',
            [$active, $reviewId]
        );
    }

    header('Location: admin.php');
    exit;
}

$reviews = query(
    'SELECT r.review_id, r.stars, r.review_text,
            r.active, c.username, m.movie_title
     FROM reviews r
     JOIN credentials c ON c.user_id = r.user_id
     JOIN movies m ON m.movie_id = r.movie_id
     ORDER BY r.created_at DESC'
)->fetchAll();

page_start('Admin Dashboard');
?>

<h2>Manage Reviews</h2>

<?php foreach ($reviews as $r): ?>
    <article>
        <h3><?= e($r['movie_title']) ?></h3>
        <p>By: <?= e($r['username']) ?></p>
        <p>Rating: <?= e($r['stars']) ?>/5</p>
        <p><?= e($r['review_text']) ?></p>

        <p>
            Status:
            <?= $r['active'] ? 'Visible' : 'Hidden' ?>
        </p>

        <form method="post">
            <input type="hidden" name="csrf"
                   value="<?= e(csrf()) ?>">

            <input type="hidden" name="review_id"
                   value="<?= e($r['review_id']) ?>">

            <input type="hidden" name="action"
                   value="<?= $r['active'] ? 'hide' : 'restore' ?>">

            <button>
                <?= $r['active'] ? 'Hide Review' : 'Restore Review' ?>
            </button>
        </form>
    </article>
    <hr>
<?php endforeach; ?>

<?php page_end(); ?>
