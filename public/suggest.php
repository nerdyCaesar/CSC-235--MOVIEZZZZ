<?php
require __DIR__ . '/../app/bootstrap.php';
$user = current_user();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_user();
    check_csrf();

    $title = input($_POST, 'suggested_title');
    $yearText = input($_POST, 'release_year');
    $year = $yearText === '' ? null : filter_var($yearText, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1880, 'max_range' => 2100]]);
    $note = input($_POST, 'note');

    if ($title === '' || strlen($title) > 255) {
        $error = 'Enter the movie title (up to 255 characters).';
    } elseif ($year === false) {
        $error = 'Enter a release year between 1880 and 2100, or leave it blank.';
    } elseif (strlen($note) > 2000) {
        $error = 'Keep the note under 2,000 characters.';
    } else {
        query('INSERT INTO movie_suggestions (user_id, suggested_title, release_year, note) VALUES (?, ?, ?, ?)',
              [$user['user_id'], $title, $year, $note ?: null]);
        header('Location: suggest.php?sent=1');
        exit;
    }
}

page_start('Suggest a movie');
?>
<?php if (input($_GET, 'sent') === '1'): ?>
<p class="notice">Thanks! Your suggestion was sent to the admins.</p>
<?php endif; ?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

<p>Can't find a movie in the catalog? Tell us and an admin will review it.</p>
<?php if ($user): ?>
<form method="post" class="stack">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <label>Movie title<input name="suggested_title" required maxlength="255" value="<?= e(input($_POST, 'suggested_title')) ?>"></label>
    <label>Release year (optional)<input type="number" name="release_year" min="1880" max="2100" value="<?= e(input($_POST, 'release_year')) ?>"></label>
    <label>Anything else? (optional)<textarea rows="3" name="note" maxlength="2000" placeholder="Director, actors, why it should be added..."><?= e(input($_POST, 'note')) ?></textarea></label>
    <button>Send suggestion</button>
</form>
<?php else: ?>
<p><a href="login.php">Log in</a> to suggest a movie.</p>
<?php endif; ?>
<p><a href="index.php">Back to movies</a></p>
<?php page_end(); ?>
