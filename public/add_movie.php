<?php
require __DIR__ . '/../app/bootstrap.php';
$admin = require_admin();
$error = '';

// Editing an existing movie: add_movie.php?id=3 opens the same form filled in with that movie.
$editId = filter_var(input($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$editing = $editId ? query('SELECT * FROM movies WHERE movie_id = ?', [$editId])->fetch() : false;
if ($editId && !$editing) { http_response_code(404); exit('Movie not found.'); }
$editGenres = $editing ? array_map('strval', query('SELECT genre_id FROM movie_genres WHERE movie_id = ?', [$editId])->fetchAll(PDO::FETCH_COLUMN)) : [];

// Opened from a movie suggestion: add_movie.php?suggestion=5 fills in its title and year,
// and marks that suggestion as added once the movie is saved.
$suggestionId = filter_var(input($_GET, 'suggestion') ?: input($_POST, 'suggestion_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$suggestion = ($suggestionId && !$editing) ? query('SELECT * FROM movie_suggestions WHERE suggestion_id = ?', [$suggestionId])->fetch() : false;

$ratings = query('SELECT rating_id, rating_name FROM age_ratings ORDER BY rating_id')->fetchAll();
$genres = query('SELECT genre_id, genre_name FROM genres ORDER BY genre_name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $title = input($_POST, 'movie_title');
    $synopsis = input($_POST, 'synopsis');
    $runtimeText = input($_POST, 'runtime_minutes');
    $runtime = $runtimeText === '' ? null : filter_var($runtimeText, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
    $date = input($_POST, 'release_date');
    $ratingId = filter_var(input($_POST, 'rating_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    // Only genre IDs that really exist are kept.
    $validGenres = array_column($genres, 'genre_id');
    $picked = array_values(array_intersect($validGenres, array_map('strval', (array)($_POST['genres'] ?? []))));

    if ($title === '' || strlen($title) > 255) {
        $error = 'Enter a title (up to 255 characters).';
    } elseif ($runtime === false) {
        $error = 'Runtime must be a number of minutes between 1 and 1000, or blank.';
    } elseif ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $d) || !checkdate((int)$d[2], (int)$d[3], (int)$d[1]))) {
        // checkdate() rejects impossible dates like 2024-13-45 or Feb 30.
        $error = 'Enter a valid release date, or leave it blank.';
    } elseif ($ratingId && !in_array((string)$ratingId, array_map('strval', array_column($ratings, 'rating_id')), true)) {
        $error = 'Choose a valid age rating.';
    } elseif (strlen($synopsis) > 5000) {
        $error = 'Keep the synopsis under 5,000 characters.';
    } else {
        // The movie and its genres are saved together, or not at all.
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($editing) {
                // Update the movie and replace its genres with the boxes now checked.
                query('UPDATE movies SET movie_title = ?, synopsis = ?, release_date = ?, runtime_minutes = ?, rating_id = ? WHERE movie_id = ?',
                      [$title, $synopsis ?: null, $date ?: null, $runtime, $ratingId, $editId]);
                query('DELETE FROM movie_genres WHERE movie_id = ?', [$editId]);
                $movieId = $editId;
            } else {
                query('INSERT INTO movies (movie_title, synopsis, release_date, runtime_minutes, rating_id) VALUES (?, ?, ?, ?, ?)',
                      [$title, $synopsis ?: null, $date ?: null, $runtime, $ratingId]);
                $movieId = $pdo->lastInsertId();
            }
            foreach ($picked as $genreId) {
                query('INSERT INTO movie_genres (movie_id, genre_id) VALUES (?, ?)', [$movieId, $genreId]);
            }
            if ($suggestion) {
                query("UPDATE movie_suggestions SET status = 'added' WHERE suggestion_id = ?", [$suggestion['suggestion_id']]);
            }
            $pdo->commit();
            header('Location: movie.php?id=' . $movieId . '&msg=' . ($editing ? 'movie_updated' : 'movie_added'));
            exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Moviezzz add movie failed. SQLSTATE: ' . $ex->getCode());
            $error = 'Unable to save the movie. Please try again.';
        }
    }
}

// Values to show in the form: what was just typed, otherwise the movie being edited
// (or the suggestion's title), otherwise blank.
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$val = fn(string $key, $fallback = '') => $isPost ? input($_POST, $key) : (string)($editing[$key] ?? $fallback);
$checked = $isPost ? array_map('strval', (array)($_POST['genres'] ?? [])) : $editGenres;

page_start($editing ? 'Edit movie' : 'Add a movie');
?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<?php if ($suggestion): ?>
<p class="notice">Adding the suggested movie <?= e($suggestion['suggested_title']) ?><?= $suggestion['release_year'] ? ' (' . e($suggestion['release_year']) . ')' : '' ?>. Saving it marks the suggestion as added.
<?php if ($suggestion['note']): ?><br><span class="muted">Their note: <?= e($suggestion['note']) ?></span><?php endif; ?></p>
<?php endif; ?>
<form method="post" class="stack" action="add_movie.php<?= $editing ? '?id=' . e($editId) : '' ?>">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <?php if ($suggestion): ?><input type="hidden" name="suggestion_id" value="<?= e($suggestion['suggestion_id']) ?>"><?php endif; ?>
    <label>Title<input name="movie_title" required maxlength="255" value="<?= e($val('movie_title', $suggestion['suggested_title'] ?? '')) ?>"></label>
    <label>Synopsis (optional)<textarea rows="4" name="synopsis" maxlength="5000"><?= e($val('synopsis')) ?></textarea></label>
    <label>Runtime in minutes (optional)<input type="number" name="runtime_minutes" min="1" max="1000" value="<?= e($val('runtime_minutes')) ?>"></label>
    <label>Release date (optional)<input type="date" name="release_date" value="<?= e($val('release_date')) ?>"></label>
    <label>Age rating (optional)
        <select name="rating_id">
            <option value="">Unknown</option>
            <?php foreach ($ratings as $r): ?>
            <option value="<?= e($r['rating_id']) ?>" <?= $val('rating_id') === (string)$r['rating_id'] ? 'selected' : '' ?>><?= e($r['rating_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <fieldset class="genre-picks">
        <legend>Genres</legend>
        <?php foreach ($genres as $g): ?>
        <label><input type="checkbox" name="genres[]" value="<?= e($g['genre_id']) ?>" <?= in_array((string)$g['genre_id'], $checked, true) ? 'checked' : '' ?>> <?= e($g['genre_name']) ?></label>
        <?php endforeach; ?>
    </fieldset>
    <button><?= $editing ? 'Save changes' : 'Add movie' ?></button>
</form>
<p><a href="<?= $editing ? 'movie.php?id=' . e($editId) : 'index.php' ?>"><?= $editing ? 'Back to the movie' : 'Back to movies' ?></a></p>
<?php page_end(); ?>
