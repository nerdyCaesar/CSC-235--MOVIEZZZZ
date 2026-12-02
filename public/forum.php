<?php
require __DIR__ . '/../app/bootstrap.php';
$id = filter_var(input($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit('Invalid thread ID.'); }

$user = current_user();
$isAdmin = $user && $user['role_type'] === 'admin';

// Admins can still open a hidden thread so they can restore it.
// live_comments = replies that are neither hidden nor deleted (used for deleted threads below).
$thread = query(
    'SELECT f.*, c.username, m.movie_title,
            TIMESTAMPDIFF(SECOND, f.created_at, NOW()) AS age_seconds,
            (SELECT COUNT(*) FROM forum_posts p
              WHERE p.forum_id = f.forum_id AND p.active = 1 AND p.deleted_at IS NULL
                AND p.post_id <> (SELECT MIN(p2.post_id) FROM forum_posts p2 WHERE p2.forum_id = f.forum_id AND p2.parent_post_id IS NULL)
            ) AS live_comments
     FROM forums f
     JOIN credentials c ON c.user_id = f.user_id
     LEFT JOIN movies m ON m.movie_id = f.movie_id
     WHERE f.forum_id = ?' . ($isAdmin ? '' : ' AND f.active = 1'),
    [$id]
)->fetch();
// Like Reddit: a deleted thread stays up only while it has replies worth keeping.
if (!$thread || ($thread['deleted_at'] && !$thread['live_comments'] && !$isAdmin)) {
    http_response_code(404); exit('Thread not found.');
}
$threadDeleted = (bool)$thread['deleted_at'];

// The opening post is the first top-level post in the thread.
$openingId = (int)query('SELECT MIN(post_id) FROM forum_posts WHERE forum_id = ? AND parent_post_id IS NULL', [$id])->fetchColumn();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_user();
    $isAdmin = $user['role_type'] === 'admin';
    check_csrf();
    $action = input($_POST, 'action');
    $anchor = '';
    $me = (int)$user['user_id'];
    $ownThread = (int)$thread['user_id'] === $me;

    // Loads a post in this thread that the form refers to, or false.
    $loadPost = function () use ($id) {
        $postId = filter_var(input($_POST, 'post_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $postId ? query('SELECT * FROM forum_posts WHERE post_id = ? AND forum_id = ?', [$postId, $id])->fetch() : false;
    };

    try {
        if ($action === 'reply') {
            $text = input($_POST, 'post_text');
            // Blank parent = a top-level comment; otherwise it's a reply to that post.
            $parentId = filter_var(input($_POST, 'parent_post_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

            if (!$thread['active']) {
                $error = 'This thread is hidden.';
            } elseif ($text === '' || strlen($text) > 10000) {
                $error = 'Write a reply of up to 10,000 characters.';
            } elseif ($parentId && !query('SELECT 1 FROM forum_posts WHERE post_id = ? AND forum_id = ? AND active = 1 AND deleted_at IS NULL', [$parentId, $id])->fetchColumn()) {
                // The parent must be a visible, undeleted post in THIS thread.
                $error = 'You cannot reply to that post.';
            } else {
                query('INSERT INTO forum_posts (forum_id, parent_post_id, user_id, post_text) VALUES (?, ?, ?, ?)',
                      [$id, $parentId, $me, $text]);
                $anchor = '#post-' . db()->lastInsertId();
            }

        } elseif ($action === 'vote') {
            $vote = filter_var(input($_POST, 'vote'), FILTER_VALIDATE_INT);
            if (!in_array($vote, [1, -1], true) || $ownThread || $threadDeleted) {
                $error = 'You cannot vote on this thread.';
            } else {
                $existing = query('SELECT vote_value FROM forum_votes WHERE forum_id = ? AND user_id = ?', [$id, $me])->fetchColumn();
                if ((int)$existing === $vote) {
                    // Clicking the same vote again removes it, like review votes.
                    query('DELETE FROM forum_votes WHERE forum_id = ? AND user_id = ?', [$id, $me]);
                } else {
                    query('INSERT INTO forum_votes (forum_id, user_id, vote_value) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE vote_value = VALUES(vote_value)', [$id, $me, $vote]);
                }
            }

        // ---------- Reporting (anyone logged in, on someone else's visible content) ----------
        } elseif ($action === 'flag_thread') {
            if (!$thread['active'] || $threadDeleted || $ownThread) {
                $error = 'You cannot report this thread.';
            } else {
                add_report('thread', $id, $me);
            }
        } elseif ($action === 'flag_post') {
            $post = $loadPost();
            if (!$post || !$post['active'] || $post['deleted_at'] || (int)$post['user_id'] === $me) {
                $error = 'You cannot report this reply.';
            } else {
                add_report('post', (int)$post['post_id'], $me);
                $anchor = '#post-' . $post['post_id'];
            }

        // ---------- Editing and deleting your own thread ----------
        } elseif ($action === 'edit_thread') {
            $title = input($_POST, 'forum_title');
            $text = input($_POST, 'post_text');
            if (!$ownThread || !$thread['active'] || $threadDeleted) {
                $error = 'You cannot edit this thread.';
            } elseif ($title === '' || strlen($title) > 200 || $text === '' || strlen($text) > 10000) {
                $error = 'Enter a title (up to 200 characters) and a post (up to 10,000 characters).';
            } else {
                query('UPDATE forums SET forum_title = ? WHERE forum_id = ?', [$title, $id]);
                query('UPDATE forum_posts SET post_text = ?, edited_at = NOW() WHERE post_id = ?', [$text, $openingId]);
            }
        } elseif ($action === 'delete_thread') {
            if (!$ownThread || $threadDeleted) {
                $error = 'You cannot delete this thread.';
            } else {
                // Like Reddit: the title stays, but the author and opening post become "[deleted]".
                // Other people's replies are kept. Nothing left to moderate, so open reports close.
                query('UPDATE forums SET deleted_at = NOW() WHERE forum_id = ?', [$id]);
                query("UPDATE forum_posts SET post_text = '', deleted_at = NOW() WHERE post_id = ?", [$openingId]);
                resolve_reports('thread', $id);
                resolve_reports('post', $openingId);
                if (!$thread['live_comments']) {
                    // No replies: the thread disappears entirely.
                    header('Location: forums.php?msg=thread_deleted');
                    exit;
                }
            }

        // ---------- Editing and deleting your own reply ----------
        } elseif ($action === 'edit_post') {
            $post = $loadPost();
            $text = input($_POST, 'post_text');
            if (!$post || (int)$post['user_id'] !== $me || !$post['active'] || $post['deleted_at'] || (int)$post['post_id'] === $openingId) {
                $error = 'You cannot edit this reply.';
            } elseif ($text === '' || strlen($text) > 10000) {
                $error = 'Write a reply of up to 10,000 characters.';
            } else {
                query('UPDATE forum_posts SET post_text = ?, edited_at = NOW() WHERE post_id = ?', [$text, $post['post_id']]);
                $anchor = '#post-' . $post['post_id'];
            }
        } elseif ($action === 'delete_post') {
            $post = $loadPost();
            if (!$post || (int)$post['user_id'] !== $me || $post['deleted_at'] || (int)$post['post_id'] === $openingId) {
                $error = 'You cannot delete this reply.';
            } else {
                // The text is wiped. If someone replied to it, it shows as "[deleted]" so their replies stay readable.
                query("UPDATE forum_posts SET post_text = '', deleted_at = NOW() WHERE post_id = ?", [$post['post_id']]);
                resolve_reports('post', (int)$post['post_id']);
                $anchor = '#post-' . $post['post_id'];
            }

        // ---------- Admin moderation ----------
        } elseif ($isAdmin && in_array($action, ['hide_thread', 'restore_thread'], true)) {
            // Hiding or restoring also resolves any report on it.
            query('UPDATE forums SET active = ? WHERE forum_id = ?', [$action === 'restore_thread' ? 1 : 0, $id]);
            resolve_reports('thread', $id);
        } elseif ($isAdmin && $action === 'clear_thread_flag') {
            // Admin looked at the report and decided the thread is fine.
            resolve_reports('thread', $id);
        } elseif ($isAdmin && in_array($action, ['hide_post', 'restore_post', 'clear_post_flag'], true)) {
            $post = $loadPost();
            if ($post) {
                if ($action !== 'clear_post_flag') {
                    query('UPDATE forum_posts SET active = ? WHERE post_id = ?', [$action === 'restore_post' ? 1 : 0, $post['post_id']]);
                }
                resolve_reports('post', (int)$post['post_id']);
                $anchor = '#post-' . $post['post_id'];
            }

        } else {
            http_response_code(400);
            $error = 'Unknown action.';
        }
        if (!$error) { header('Location: forum.php?id=' . $id . $anchor); exit; }
    } catch (PDOException $ex) {
        error_log('Moviezzz forum save failed. SQLSTATE: ' . $ex->getCode());
        $error = 'Unable to save. Please try again.';
    }
}

$score = (int)query('SELECT COALESCE(SUM(vote_value), 0) FROM forum_votes WHERE forum_id = ?', [$id])->fetchColumn();
$myVote = $user ? query('SELECT vote_value FROM forum_votes WHERE forum_id = ? AND user_id = ?', [$id, $user['user_id']])->fetchColumn() : false;

// Load every post in the thread once, then build the reply tree in PHP.
$rows = query(
    'SELECT p.post_id, p.parent_post_id, p.user_id, p.post_text, p.active, p.flagged,
            p.created_at, p.edited_at, p.deleted_at, c.username,
            TIMESTAMPDIFF(SECOND, p.created_at, NOW()) AS age_seconds
     FROM forum_posts p
     JOIN credentials c ON c.user_id = p.user_id
     WHERE p.forum_id = ?
     ORDER BY p.created_at ASC, p.post_id ASC',
    [$id]
)->fetchAll();

// $children[parent id] = list of replies, oldest first. Top-level posts are under key 0.
$children = [];
$opening = null;
foreach ($rows as $row) {
    if ((int)$row['post_id'] === $openingId) { $opening = $row; continue; }
    $children[(int)($row['parent_post_id'] ?? 0)][] = $row;
}
// Top-level comments, plus anything replying directly to the opening post.
$topComments = array_merge($children[0] ?? [], $children[$openingId] ?? []);
usort($topComments, fn($a, $b) => (int)$a['post_id'] <=> (int)$b['post_id']);

// Which posts get drawn:
//  - normal posts always; hidden posts only for admins
//  - a hidden or deleted post that has visible replies under it is drawn as a
//    "[removed]" / "[deleted]" placeholder so the conversation below it isn't lost (like Reddit)
$shown = [];
function is_shown(array $post, array $children, bool $isAdmin, array &$shown): bool {
    $pid = (int)$post['post_id'];
    if (isset($shown[$pid])) return $shown[$pid];
    $result = !$post['deleted_at'] && ($isAdmin || $post['active']);
    foreach ($children[$pid] ?? [] as $child) {
        // Check every child so each one's result is remembered for rendering.
        if (is_shown($child, $children, $isAdmin, $shown)) $result = true;
    }
    return $shown[$pid] = $result;
}
foreach ($rows as $row) is_shown($row, $children, $isAdmin, $shown);

$commentCount = 0;
foreach ($rows as $row) {
    if ((int)$row['post_id'] !== $openingId && !$row['deleted_at'] && ($row['active'] || $isAdmin)) $commentCount++;
}

// Draws one comment and, inside it, all of its replies (recursively).
// Each level sits inside the previous one's .children box, whose left border
// is the Reddit-style thread line. Clicking the name/time line collapses it.
function render_comment(array $p, array $children, int $depth, array $ctx, array $shown): void {
    $pid = (int)$p['post_id'];
    if (empty($shown[$pid])) return;
    $user = $ctx['user'];
    $deleted = (bool)$p['deleted_at'];
    $removed = !$deleted && !$p['active'] && !$ctx['isAdmin'];
    $isOwn = $user && (int)$user['user_id'] === (int)$p['user_id'];
    $live = $p['active'] && !$deleted;
    ?>
    <div class="comment" id="post-<?= e($pid) ?>">
      <details open>
        <summary class="thread-meta">
          <?php if ($deleted): ?>
            [deleted] · <?= time_tag((int)$p['age_seconds'], $p['created_at']) ?>
          <?php elseif ($removed): ?>
            [removed] · <?= time_tag((int)$p['age_seconds'], $p['created_at']) ?>
          <?php else: ?>
            <strong><?= e($p['username']) ?></strong> · <?= time_tag((int)$p['age_seconds'], $p['created_at']) ?><?= edited_tag($p['edited_at']) ?>
            <?php if (!$p['active']): ?> · <strong class="error-text">Hidden</strong><?php endif; ?>
          <?php endif; ?>
        </summary>

        <p class="review-text"><?php
            if ($deleted) echo '<span class="muted">[deleted]</span>';
            elseif ($removed) echo '<span class="muted">[removed by a moderator]</span>';
            else echo e($p['post_text']);
        ?></p>

        <?php if (!$deleted && !$removed): ?>
        <div class="actions">
          <?php if ($user && $ctx['threadActive'] && $live) inline_form('Reply', 'reply', ['parent_post_id' => $pid],
                '<label>Reply to ' . e($p['username']) . '<textarea rows="3" name="post_text" required maxlength="10000"></textarea></label><button>Post reply</button>'); ?>
          <?php if ($isOwn && $live) {
                inline_form('Edit', 'edit_post', ['post_id' => $pid],
                    '<label>Edit your reply<textarea rows="3" name="post_text" required maxlength="10000">' . e($p['post_text']) . '</textarea></label><button>Save changes</button>');
                inline_form('Delete', 'delete_post', ['post_id' => $pid],
                    '<p class="muted">Delete this reply? Replies to it will stay.</p><button class="small danger">Yes, delete</button>', 'delete-box');
          } ?>
          <?php report_control($user,
                canReport: $live && !$isOwn,
                reportedByMe: isset($ctx['myPostReports'][$pid]),
                flagged: (bool)$p['flagged'],
                reportFields: ['action' => 'flag_post', 'post_id' => $pid],
                dismissFields: ['action' => 'clear_post_flag', 'post_id' => $pid]); ?>
          <?php if ($ctx['isAdmin']): ?>
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="action" value="<?= $p['active'] ? 'hide_post' : 'restore_post' ?>">
            <input type="hidden" name="post_id" value="<?= e($pid) ?>">
            <button class="small"><?= $p['active'] ? 'Hide' : 'Restore' ?></button>
          </form>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($children[$pid])): ?>
        <!-- Past 8 levels deep, stop indenting so replies don't get squeezed off the screen. -->
        <div class="children<?= $depth >= 8 ? ' deep' : '' ?>">
          <?php foreach ($children[$pid] as $child) render_comment($child, $children, $depth + 1, $ctx, $shown); ?>
        </div>
        <?php endif; ?>
      </details>
    </div>
    <?php
}

$ctx = [
    'user' => $user,
    'isAdmin' => $isAdmin,
    'threadActive' => (bool)$thread['active'],
    'myPostReports' => my_reported_ids($user, 'post'),
];
$ownThread = $user && (int)$thread['user_id'] === (int)$user['user_id'];
$threadLive = $thread['active'] && !$threadDeleted;

page_start($thread['forum_title']);
?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<p class="thread-meta">
    Started by <?= $threadDeleted ? '[deleted]' : e($thread['username']) ?> · <?= time_tag((int)$thread['age_seconds'], $thread['created_at']) ?><?= !$threadDeleted && $opening ? edited_tag($opening['edited_at']) : '' ?>
    <?php if ($thread['movie_title']): ?> · About <a href="movie.php?id=<?= e($thread['movie_id']) ?>"><?= e($thread['movie_title']) ?></a><?php endif; ?>
    · Score <?= e($score) ?>
    <?php if (!$thread['active']): ?> · <strong class="error-text">Hidden by moderation</strong><?php endif; ?>
</p>
<p><a href="forums.php">Back to all threads</a></p>

<div class="actions">
<?php if ($user && !$ownThread && !$threadDeleted): ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="vote">
    <input type="hidden" name="vote" value="1">
    <button><?= (int)$myVote === 1 ? 'Remove upvote' : 'Upvote' ?></button>
</form>
<form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="vote">
    <input type="hidden" name="vote" value="-1">
    <button><?= (int)$myVote === -1 ? 'Remove downvote' : 'Downvote' ?></button>
</form>
<?php endif; ?>
<?php if ($isAdmin): ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="<?= $thread['active'] ? 'hide_thread' : 'restore_thread' ?>">
    <button><?= $thread['active'] ? 'Hide thread' : 'Restore thread' ?></button>
</form>
<?php endif; ?>
<?php report_control($user,
    canReport: $threadLive && !$ownThread,
    reportedByMe: isset(my_reported_ids($user, 'thread')[$id]),
    flagged: (bool)$thread['flagged'],
    reportFields: ['action' => 'flag_thread'],
    dismissFields: ['action' => 'clear_thread_flag']); ?>
</div>

<!-- The opening post, shown as the body of the thread. -->
<article class="opening-post">
<?php if ($threadDeleted): ?>
    <p class="muted">[deleted]</p>
<?php elseif (!$opening || (!$opening['active'] && !$isAdmin)): ?>
    <p class="muted">[removed by a moderator]</p>
<?php else: ?>
    <p class="review-text"><?= e($opening['post_text']) ?></p>
    <?php if (!$opening['active']): ?><p><strong class="error-text">Hidden</strong></p><?php endif; ?>
    <div class="actions">
    <?php if ($ownThread && $threadLive) {
        inline_form('Edit thread', 'edit_thread', [],
            '<label>Title<input name="forum_title" required maxlength="200" value="' . e($thread['forum_title']) . '"></label>'
          . '<label>Post<textarea rows="5" name="post_text" required maxlength="10000">' . e($opening['post_text']) . '</textarea></label>'
          . '<button>Save changes</button>');
        inline_form('Delete thread', 'delete_thread', [],
            '<p class="muted">Delete this thread? The title stays, but your name and post are removed. Other people\'s replies stay.</p>'
          . '<button class="small danger">Yes, delete</button>', 'delete-box');
    } ?>
    <?php if ($isAdmin): ?>
    <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action" value="<?= $opening['active'] ? 'hide_post' : 'restore_post' ?>">
        <input type="hidden" name="post_id" value="<?= e($opening['post_id']) ?>">
        <button class="small"><?= $opening['active'] ? 'Hide' : 'Restore' ?></button>
    </form>
    <?php endif; ?>
    </div>
<?php endif; ?>
</article>

<?php if ($user && $thread['active']): ?>
<form method="post" class="stack comment-form">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <input type="hidden" name="action" value="reply">
    <label>Add a comment<textarea rows="3" name="post_text" required maxlength="10000"></textarea></label>
    <button>Comment</button>
</form>
<?php elseif (!$user): ?>
<p><a href="login.php">Log in</a> to comment or vote.</p>
<?php endif; ?>

<h2><?= e($commentCount) ?> comment<?= $commentCount === 1 ? '' : 's' ?></h2>
<?php if ($topComments): ?>
<section class="comments">
    <?php foreach ($topComments as $c) render_comment($c, $children, 1, $ctx, $shown); ?>
</section>
<?php endif; ?>
<?php page_end(); ?>
