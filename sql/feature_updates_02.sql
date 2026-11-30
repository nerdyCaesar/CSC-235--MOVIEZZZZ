CREATE TABLE review_votes (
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
