-- =====================================================================
-- Moviezzz database: everything in one file.
--
-- HOW TO USE: create a database named moviezzz (collation utf8mb4_unicode_ci),
-- select it in phpMyAdmin, and import this file.
--
-- Safe on a NEW database and on an EXISTING one. Anything that already exists
-- is skipped, so your accounts, reviews and posts are never touched, and you
-- can import it again later to pick up new tables.
--
-- Needs MariaDB 10.2+ (what XAMPP uses) for the "IF NOT EXISTS" checks.
-- Sections: tables, upgrades for older databases, rating view, sample data, admin
-- =====================================================================
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- TABLES
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
  role_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_type VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contacts (
  contact_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  email VARCHAR(254) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  street_1 VARCHAR(255) NULL,
  street_2 VARCHAR(255) NULL,
  city VARCHAR(100) NULL,
  state_code VARCHAR(100) NULL,
  post_code VARCHAR(20) NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  contact_id INT UNSIGNED NOT NULL UNIQUE,
  role_id INT UNSIGNED NOT NULL,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_contact FOREIGN KEY (contact_id) REFERENCES contacts(contact_id) ON DELETE RESTRICT,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE RESTRICT,
  CONSTRAINT ck_users_active CHECK (active IN (0,1))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS credentials (
  user_id INT UNSIGNED PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Planned: password reset links. The table is ready, but there are no reset pages yet
-- (XAMPP can't send email).
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  reset_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS age_ratings (
  rating_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rating_name VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS genres (
  genre_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  genre_name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS actors (
  actor_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_name VARCHAR(200) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS directors (
  director_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  director_name VARCHAR(200) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movies (
  movie_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  movie_title VARCHAR(255) NOT NULL,
  synopsis TEXT NULL,
  release_date DATE NULL,
  runtime_minutes SMALLINT UNSIGNED NULL,
  rating_id INT UNSIGNED NULL,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_movies_title (movie_title),
  INDEX idx_movies_active_runtime (active, runtime_minutes),
  FOREIGN KEY (rating_id) REFERENCES age_ratings(rating_id) ON DELETE RESTRICT,
  CONSTRAINT ck_movies_runtime CHECK (runtime_minutes IS NULL OR runtime_minutes > 0),
  CONSTRAINT ck_movies_active CHECK (active IN (0,1))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movie_genres (
  movie_id INT UNSIGNED NOT NULL,
  genre_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (movie_id, genre_id),
  FOREIGN KEY (movie_id) REFERENCES movies(movie_id) ON DELETE CASCADE,
  FOREIGN KEY (genre_id) REFERENCES genres(genre_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movie_actors (
  movie_id INT UNSIGNED NOT NULL,
  actor_id INT UNSIGNED NOT NULL,
  billing_order SMALLINT UNSIGNED NULL,
  PRIMARY KEY (movie_id, actor_id),
  FOREIGN KEY (movie_id) REFERENCES movies(movie_id) ON DELETE CASCADE,
  FOREIGN KEY (actor_id) REFERENCES actors(actor_id) ON DELETE RESTRICT,
  CONSTRAINT ck_cast_billing CHECK (billing_order IS NULL OR billing_order > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movie_directors (
  movie_id INT UNSIGNED NOT NULL,
  director_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (movie_id, director_id),
  FOREIGN KEY (movie_id) REFERENCES movies(movie_id) ON DELETE CASCADE,
  FOREIGN KEY (director_id) REFERENCES directors(director_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
  review_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  movie_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  stars TINYINT UNSIGNED NOT NULL,
  review_text TEXT NULL,
  flagged BOOLEAN NOT NULL DEFAULT FALSE,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- Set when the author edits the review (shown as "edited")
  edited_at DATETIME NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reviews_user_movie (user_id, movie_id),
  INDEX idx_reviews_movie_active (movie_id, active),
  FOREIGN KEY (movie_id) REFERENCES movies(movie_id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
  CONSTRAINT ck_review_stars CHECK (stars BETWEEN 1 AND 5),
  CONSTRAINT ck_review_flagged CHECK (flagged IN (0,1)),
  CONSTRAINT ck_review_active CHECK (active IN (0,1))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS favorites (
  user_id INT UNSIGNED NOT NULL,
  movie_id INT UNSIGNED NOT NULL,
  saved_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, movie_id),
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
  FOREIGN KEY (movie_id) REFERENCES movies(movie_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Likes (1) and dislikes (-1) on reviews. One vote per user per review.
CREATE TABLE IF NOT EXISTS review_votes (
    review_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    vote_value TINYINT NOT NULL,

    PRIMARY KEY (review_id, user_id),

    FOREIGN KEY (review_id)
        REFERENCES reviews(review_id)
        ON DELETE CASCADE,

    FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE,

    CHECK (vote_value IN (-1, 1))
) ENGINE=InnoDB;

-- Each forums row is ONE thread, matching the original diagram's use.
CREATE TABLE IF NOT EXISTS forums (
  forum_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  movie_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  forum_title VARCHAR(200) NOT NULL,
  -- 1 = a user reported this thread and an admin hasn't dealt with it yet
  flagged BOOLEAN NOT NULL DEFAULT FALSE,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- Set when the author deletes the thread. Like Reddit, the thread stays
  -- (as "[deleted]") if other people replied, so their replies aren't lost.
  deleted_at DATETIME NULL,
  FOREIGN KEY (movie_id) REFERENCES movies(movie_id) ON DELETE SET NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
  CONSTRAINT ck_forum_active CHECK (active IN (0,1))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_posts (
  post_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  forum_id INT UNSIGNED NOT NULL,
  parent_post_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  post_text TEXT NOT NULL,
  -- 1 = a user reported this reply and an admin hasn't dealt with it yet
  flagged BOOLEAN NOT NULL DEFAULT FALSE,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  -- Set when the author edits the post (shown as "edited")
  edited_at DATETIME NULL,
  -- Set when the author deletes the post. Shown as "[deleted]" if it has replies.
  deleted_at DATETIME NULL,
  FOREIGN KEY (forum_id) REFERENCES forums(forum_id) ON DELETE CASCADE,
  -- NULL = a comment on the thread itself; otherwise the post being replied to.
  CONSTRAINT fk_post_parent FOREIGN KEY (parent_post_id) REFERENCES forum_posts(post_id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
  CONSTRAINT ck_post_active CHECK (active IN (0,1))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_votes (
  forum_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  vote_value TINYINT NOT NULL,
  PRIMARY KEY (forum_id, user_id),
  FOREIGN KEY (forum_id) REFERENCES forums(forum_id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
  CONSTRAINT ck_forum_vote CHECK (vote_value IN (-1,1))
) ENGINE=InnoDB;

-- Movies users have asked admins to add to the catalog.
CREATE TABLE IF NOT EXISTS movie_suggestions (
  suggestion_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  suggested_title VARCHAR(255) NOT NULL,
  release_year SMALLINT UNSIGNED NULL,
  note TEXT NULL,
  -- new = waiting for an admin, added = admin added it to the catalog, dismissed = won't be added
  status VARCHAR(10) NOT NULL DEFAULT 'new',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_suggestions_status (status, created_at),
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
  CONSTRAINT ck_suggestion_status CHECK (status IN ('new','added','dismissed')),
  CONSTRAINT ck_suggestion_year CHECK (release_year IS NULL OR release_year BETWEEN 1880 AND 2100)
) ENGINE=InnoDB;

-- Who reported what. One row per person per item, so each person can report
-- a review, thread or reply only once. The item's own "flagged" column says
-- whether it has a report an admin hasn't dealt with yet; resolved_at is set
-- when an admin hides the item or dismisses the report. Rows are kept after
-- that, so the Users tab can count how often someone's posts were reported.
CREATE TABLE IF NOT EXISTS reports (
  report_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id INT UNSIGNED NOT NULL,
  item_type VARCHAR(10) NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  UNIQUE KEY uq_one_report_per_person (reporter_id, item_type, item_id),
  INDEX idx_reports_item (item_type, item_id),
  FOREIGN KEY (reporter_id) REFERENCES users(user_id) ON DELETE CASCADE,
  CONSTRAINT ck_report_type CHECK (item_type IN ('review','thread','post'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- UPGRADES FOR OLDER DATABASES
-- On a new database the tables above already have these columns, so each
-- line is skipped. On an older database they add what's missing.
-- ---------------------------------------------------------------------
-- "edited" label on reviews
ALTER TABLE reviews
  ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL;

-- Forum replies to replies, and editing/deleting your own posts
ALTER TABLE forum_posts
  ADD COLUMN IF NOT EXISTS parent_post_id INT UNSIGNED NULL AFTER forum_id,
  ADD CONSTRAINT fk_post_parent FOREIGN KEY IF NOT EXISTS (parent_post_id)
      REFERENCES forum_posts(post_id) ON DELETE CASCADE,
  ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL;
ALTER TABLE forums
  ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL;

-- Reporting forum threads and replies
ALTER TABLE forum_posts
  ADD COLUMN IF NOT EXISTS flagged BOOLEAN NOT NULL DEFAULT FALSE AFTER post_text;
ALTER TABLE forums
  ADD COLUMN IF NOT EXISTS flagged BOOLEAN NOT NULL DEFAULT FALSE AFTER forum_title;

-- ---------------------------------------------------------------------
-- RATING VIEW
-- Average stars and review count per movie. Only visible reviews count;
-- a reported (flagged) review still counts until an admin hides it.
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW movie_rating_stats AS
SELECT movie_id, ROUND(AVG(stars), 1) AS average_rating, COUNT(*) AS review_count
FROM reviews WHERE active = TRUE GROUP BY movie_id;

-- ---------------------------------------------------------------------
-- SAMPLE DATA
-- Roles and lookup values the site needs, plus FICTIONAL sample movies.
-- INSERT IGNORE skips any row whose ID already exists.
-- ---------------------------------------------------------------------
INSERT IGNORE INTO roles (role_id, role_type) VALUES (1,'member'),(2,'admin');
INSERT IGNORE INTO age_ratings (rating_id, rating_name) VALUES (1,'G'),(2,'PG'),(3,'PG-13'),(4,'R'),(5,'Unrated');
INSERT IGNORE INTO genres (genre_id, genre_name) VALUES (1,'Adventure'),(2,'Comedy'),(3,'Drama'),(4,'Mystery'),(5,'Science Fiction');
INSERT IGNORE INTO actors (actor_id, actor_name) VALUES (1,'Avery Vale'),(2,'Mira Stone'),(3,'Theo Reed');
INSERT IGNORE INTO directors (director_id, director_name) VALUES (1,'Sam Rowan'),(2,'Alex Lane');
INSERT IGNORE INTO movies (movie_id,movie_title,synopsis,release_date,runtime_minutes,rating_id) VALUES
 (1,'Orbit at Dawn','A fictional crew follows a mysterious signal.','2024-03-15',95,3),
 (2,'The Last Bus Home','Two strangers share an unexpected journey.','2023-06-02',88,2),
 (3,'Paper Lanterns','A fictional family reunites for a festival.','2022-09-10',120,2),
 (4,'The Quiet Platform','A detective investigates an abandoned station.','2025-01-17',105,3),
 (5,'Weekend on Mars','A comedy about a disastrous space vacation.','2024-07-12',82,2),
 (6,'An Unfinished Map','An upcoming fictional adventure with an unknown runtime.',NULL,NULL,NULL);
INSERT IGNORE INTO movie_genres VALUES (1,1),(1,5),(2,2),(2,3),(3,3),(4,4),(5,2),(5,5),(6,1);
INSERT IGNORE INTO movie_actors VALUES (1,1,1),(1,2,2),(2,3,1),(3,2,1),(4,1,1),(5,3,1),(6,2,1);
INSERT IGNORE INTO movie_directors VALUES (1,1),(1,2),(2,2),(3,1),(4,2),(5,1),(6,2);

-- ---------------------------------------------------------------------
-- ADMIN
-- The first account to register automatically becomes the admin
-- (handled in public/register.php). This line covers databases where
-- accounts already exist but no admin does: it promotes the earliest one.
-- Does nothing if there are no accounts yet or an admin already exists.
-- ---------------------------------------------------------------------
UPDATE users
SET role_id = (SELECT role_id FROM roles WHERE role_type = 'admin')
WHERE user_id = (SELECT first_id FROM (SELECT MIN(user_id) AS first_id FROM users) AS t)
  AND NOT EXISTS (
      SELECT 1 FROM (SELECT u.user_id FROM users u JOIN roles r ON r.role_id = u.role_id
                     WHERE r.role_type = 'admin') AS existing_admins
  );
