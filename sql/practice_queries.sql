-- Select moviezzz in phpMyAdmin first. These queries are read-only.

-- 1. Confirm table creation and engine/version.
SELECT VERSION();
SHOW TABLES;

-- 2. One movie can have several genres.
SELECT m.movie_title, g.genre_name
FROM movies m
JOIN movie_genres mg ON mg.movie_id=m.movie_id
JOIN genres g ON g.genre_id=mg.genre_id
ORDER BY m.movie_id,g.genre_name;

-- 3. Averages include only visible reviews. NULL means no reviews, not zero stars.
SELECT m.movie_title, rs.average_rating, COALESCE(rs.review_count,0) AS review_count
FROM movies m
LEFT JOIN movie_rating_stats rs ON rs.movie_id=m.movie_id
WHERE m.active=1;

-- 4. Fits in 90 minutes. Seed returns Weekend on Mars + The Last Bus Home.
SELECT movie_title,runtime_minutes FROM movies
WHERE active=1 AND runtime_minutes<=90
ORDER BY runtime_minutes;

-- 5. Forum thread scores. One vote per user per thread is enforced by the PK.
--    Deleted threads are left out.
SELECT f.forum_id,f.forum_title,COALESCE(SUM(v.vote_value),0) AS score
FROM forums f LEFT JOIN forum_votes v ON v.forum_id=f.forum_id
WHERE f.active=1 AND f.deleted_at IS NULL
GROUP BY f.forum_id,f.forum_title
ORDER BY score DESC;

-- 6. Likes and dislikes on each visible review. One vote per user per review (PK).
SELECT m.movie_title, c.username AS reviewer, r.stars,
       COALESCE(SUM(v.vote_value=1),0) AS likes,
       COALESCE(SUM(v.vote_value=-1),0) AS dislikes
FROM reviews r
JOIN movies m ON m.movie_id=r.movie_id
JOIN credentials c ON c.user_id=r.user_id
LEFT JOIN review_votes v ON v.review_id=r.review_id
WHERE r.active=1
GROUP BY r.review_id, m.movie_title, c.username, r.stars
ORDER BY likes DESC, dislikes ASC;

-- 7. Open reports: everything waiting for an admin, with who wrote it and how
--    many people reported it. One report per person per item (unique key).
SELECT 'review' AS item_type, r.review_id AS item_id, c.username AS author,
       LEFT(r.review_text,60) AS preview,
       (SELECT COUNT(*) FROM reports rp WHERE rp.item_type='review' AND rp.item_id=r.review_id AND rp.resolved_at IS NULL) AS open_reports
FROM reviews r JOIN credentials c ON c.user_id=r.user_id WHERE r.flagged=1
UNION ALL
SELECT 'thread', f.forum_id, c.username, LEFT(f.forum_title,60),
       (SELECT COUNT(*) FROM reports rp WHERE rp.item_type='thread' AND rp.item_id=f.forum_id AND rp.resolved_at IS NULL)
FROM forums f JOIN credentials c ON c.user_id=f.user_id WHERE f.flagged=1
UNION ALL
SELECT 'reply', p.post_id, c.username, LEFT(p.post_text,60),
       (SELECT COUNT(*) FROM reports rp WHERE rp.item_type='post' AND rp.item_id=p.post_id AND rp.resolved_at IS NULL)
FROM forum_posts p JOIN credentials c ON c.user_id=p.user_id WHERE p.flagged=1
ORDER BY open_reports DESC;

-- 8. Movie suggestions by status (new, added, dismissed).
SELECT status, COUNT(*) AS suggestions
FROM movie_suggestions
GROUP BY status
ORDER BY FIELD(status,'new','added','dismissed');

-- 9. Reply threads: each forum reply and the post it answers (NULL = a comment
--    on the thread itself). parent_post_id points back into the same table (a self-join).
--    Opening posts are left out, since they start the thread rather than reply.
SELECT f.forum_title, child.post_id, cc.username AS replier,
       LEFT(child.post_text,40) AS reply,
       parent.post_id AS replying_to, pc.username AS replying_to_user
FROM forum_posts child
JOIN forums f ON f.forum_id=child.forum_id
JOIN credentials cc ON cc.user_id=child.user_id
LEFT JOIN forum_posts parent ON parent.post_id=child.parent_post_id
LEFT JOIN credentials pc ON pc.user_id=parent.user_id
WHERE child.deleted_at IS NULL
  AND child.post_id <> (SELECT MIN(op.post_id) FROM forum_posts op WHERE op.forum_id=child.forum_id AND op.parent_post_id IS NULL)
ORDER BY f.forum_id, child.post_id;

-- 10. Most active users: reviews + threads + replies (deleted posts not counted).
--     The opening post of a thread counts as the thread, not as a reply.
SELECT c.username,
       (SELECT COUNT(*) FROM reviews r WHERE r.user_id=u.user_id) AS reviews,
       (SELECT COUNT(*) FROM forums f WHERE f.user_id=u.user_id AND f.deleted_at IS NULL) AS threads,
       (SELECT COUNT(*) FROM forum_posts p WHERE p.user_id=u.user_id AND p.deleted_at IS NULL
          AND p.post_id <> (SELECT MIN(op.post_id) FROM forum_posts op WHERE op.forum_id=p.forum_id AND op.parent_post_id IS NULL)) AS replies
FROM users u JOIN credentials c ON c.user_id=u.user_id
ORDER BY reviews+threads+replies DESC, c.username;
