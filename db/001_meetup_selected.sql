
CREATE TABLE IF NOT EXISTS breeding_requests (
    request_id INT AUTO_INCREMENT PRIMARY KEY,

    -- user who selected the goat
    user_id INT NOT NULL,
    -- goat selected for breeding
    goat_id INT NOT NULL,

    -- pending = waiting for the manager, done = manager marked it as done
    request_status ENUM('pending', 'done') NOT NULL DEFAULT 'pending',

    request_created_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,
    request_done_at TIMESTAMP NULL
        DEFAULT NULL,

    CONSTRAINT fk_breeding_requests_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    CONSTRAINT fk_breeding_requests_goat
        FOREIGN KEY (goat_id)
        REFERENCES goats(goat_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;