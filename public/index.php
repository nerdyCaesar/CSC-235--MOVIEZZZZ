<?php
require __DIR__ . '/../app/bootstrap.php';
$user = current_user();
$search = input($_GET, 'q');
$genre = filter_var(input($_GET, 'genre'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
$minutes = filter_var(input($_GET, 'minutes'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>1000]]) ?: null;
$minRating = filter_var(input($_GET, 'rating'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>5]]) ?: null;
$favorites = input($_GET, 'favorites') === '1';
// Sort options: column to sort on, plus a direction. Built from a fixed list,
// never from the raw URL, so the ORDER BY can't be used for SQL injection.
$sorts = [
    'stars_desc'   => ['Stars: high to low',     'rs.average_rating DESC'],
    'stars_asc'    => ['Stars: low to high',     'rs.average_rating ASC'],
    'time_asc'     => ['Runtime: short to long', 'm.runtime_minutes ASC'],
    'time_desc'    => ['Runtime: long to short', 'm.runtime_minutes DESC'],
    'ratings_desc' => ['Most ratings',           'review_count DESC'],
    'ratings_asc'  => ['Fewest ratings',         'review_count ASC'],
];
$sort = array_key_exists(input($_GET, 'sort'), $sorts) ? input($_GET, 'sort') : 'stars_desc';
// Movies with no rating or unknown runtime always go last, whichever direction is picked.
$sortColumn = explode(' ', $sorts[$sort][1])[0];
$nullsLast = in_array($sortColumn, ['rs.average_rating', 'm.runtime_minutes'], true) ? $sortColumn . ' IS NULL, ' : '';
if ($favorites && !$user) { header('Location: login.php'); exit; }
$where = ['m.active=1']; $params = [];
if ($search !== '') { $where[]='m.movie_title LIKE ?'; $params[]='%'.$search.'%'; }
if ($genre) { $where[]='EXISTS (SELECT 1 FROM movie_genres mg WHERE mg.movie_id=m.movie_id AND mg.genre_id=?)'; $params[]=$genre; }
if ($minutes) { $where[]='m.runtime_minutes <= ?'; $params[]=$minutes; }
if ($minRating) { $where[]='rs.average_rating >= ?'; $params[]=$minRating; }
if ($favorites) { $where[]='EXISTS (SELECT 1 FROM favorites f WHERE f.movie_id=m.movie_id AND f.user_id=?)'; $params[]=$user['user_id']; }
$sql='SELECT m.*, rs.average_rating, COALESCE(rs.review_count,0) AS review_count FROM movies m LEFT JOIN movie_rating_stats rs ON rs.movie_id=m.movie_id WHERE '.implode(' AND ', $where).' ORDER BY '.$nullsLast.$sorts[$sort][1].', rs.average_rating DESC, review_count DESC, m.movie_title ASC LIMIT 100';
$movies = query($sql,$params)->fetchAll();
$genres = query('SELECT * FROM genres ORDER BY genre_name')->fetchAll();
page_start($favorites ? 'Your favorites' : 'Find your next movie');
?>
<?php if ($favorites): ?>
<p>Movies you've saved. Use the filters to narrow them down.</p>
<?php else: ?>
<p>Have 90 minutes? Find a movie that fits. Combine time, genre and community rating.</p>
<?php endif; ?>
<form class="filters" method="get">
  <?php if ($favorites): ?><input type="hidden" name="favorites" value="1"><?php endif; ?>
  <label>Movie title<input name="q" value="<?= e($search) ?>" maxlength="255"></label>
  <label>Genre<select name="genre"><option value="">Any genre</option><?php foreach($genres as $g): ?><option value="<?= e($g['genre_id']) ?>" <?= $genre == $g['genre_id'] ? 'selected' : '' ?>><?= e($g['genre_name']) ?></option><?php endforeach; ?></select></label>
  <label>Time available (minutes)<input type="number" name="minutes" min="1" max="1000" value="<?= e($minutes) ?>" placeholder="--"></label>
  <label>Minimum stars<select name="rating"><option value="">Any rating</option><?php for($i=1;$i<=5;$i++): ?><option value="<?= $i ?>" <?= $minRating === $i ? 'selected' : '' ?>><?= $i ?>+</option><?php endfor; ?></select></label>
  <label>Sort by<select name="sort"><?php foreach($sorts as $key => [$label]): ?><option value="<?= e($key) ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
  <button>Find movies</button>
</form>
<p class="muted">Unrated movies appear when “Any rating” is selected. Unknown runtimes are excluded when a time limit is set. Showing up to 100 results.</p>
<section class="grid">
<?php foreach($movies as $m): ?>
<article class="movie-card"><?= movie_menu($user, (int)$m['movie_id']) ?><p class="tag"><?= e($m['runtime_minutes'] ? $m['runtime_minutes'].' min' : 'Runtime unknown') ?></p><h2><a href="movie.php?id=<?= e($m['movie_id']) ?>"><?= e($m['movie_title']) ?></a></h2><p class="synopsis" title="<?= e($m['synopsis']) ?>"><?= e($m['synopsis']) ?></p><p><strong><?= e($m['average_rating'] ?? 'Unrated') ?></strong> <?= $m['average_rating'] !== null ? '/ 5' : '' ?> · <?= e(plural((int)$m['review_count'], 'review', 'reviews')) ?></p></article>
<?php endforeach; ?>
</section>
<?php
// Empty favorites (no filters used) gets its own message instead of "no movies match".
$filtered = $search !== '' || $genre || $minutes || $minRating;
if (!$movies && $favorites && !$filtered): ?><p>You haven't saved any favorites yet. Open a movie and click "Save to favorites".</p>
<?php elseif (!$movies): ?><p>No movies match. Try a longer time limit or fewer filters.</p><?php endif; ?>
<?php if (!$favorites): ?>
<p class="suggest-link"><a class="button small" href="suggest.php">Don't see a movie? Suggest it!</a>
<?php if ($user && $user['role_type'] === 'admin'): ?> <a class="button small" href="add_movie.php">Add a movie</a><?php endif; ?></p>
<?php endif; ?>
<?php page_end(); ?>
