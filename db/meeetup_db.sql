

-- Table #1 users table
CREATE TABLE IF NOT EXISTS users (
    -- Primary Key for user table
    user_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Initial User Details
    user_email VARCHAR(255) NOT NULL UNIQUE,
    user_username VARCHAR(50) NOT NULL UNIQUE,
    user_password VARCHAR(255) NOT NULL,
    user_role ENUM('admin', 'manager', 'user') NOT NULL DEFAULT 'user',

    -- User created timestamp default not null
    user_created_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    -- User updated timestamp
    user_updated_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;

-- Table #2 activity logs
CREATE TABLE IF NOT EXISTS activity_logs(
    activity_log_id INT AUTO_INCREMENT PRIMARY KEY,

    -- NULL when the login attempt does not match any user
    user_id INT NULL,
    user_email VARCHAR(255),
    activity_log_action VARCHAR(50) NOT NULL,
    activity_log_status ENUM('success','failed') DEFAULT 'success',

    -- Client Parameters
    activity_log_ip_address VARCHAR(45),
    activity_log_user_agent VARCHAR(255),

    -- Timestamp
    activity_log_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;

-- Table #3 user sessions
CREATE TABLE IF NOT EXISTS user_sessions (
    session_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,

    session_start DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    session_end DATETIME DEFAULT NULL,
    session_duration INT DEFAULT NULL,

    CONSTRAINT fk_user_sessions_user_id
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;

-- Table #4 goats
CREATE TABLE IF NOT EXISTS goats (
    -- Primary key for the goats table
    goat_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Goat details
    goat_tag_number VARCHAR(20) NOT NULL UNIQUE,
    goat_breed VARCHAR(50) NOT NULL,
    goat_sex ENUM('Male', 'Female') NOT NULL,
    goat_birth_date DATE NOT NULL,

    -- Goat created at timestamp
    goat_created_at TIMESTAMP NOT NULL
    DEFAULT CURRENT_TIMESTAMP

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;

-- Table #5 meetup
CREATE TABLE IF NOT EXISTS meetup(
    meetup_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Foreign key references
    -- sire_id = the male goat, dam_id = the female goat
    sire_id INT NOT NULL,
    dam_id INT NOT NULL,
    -- user who recorded the meetup
    user_id INT NOT NULL,

    -- Meetup timestamp not null by default
    meetup_date TIMESTAMP NOT NULL
    DEFAULT CURRENT_TIMESTAMP,

    -- Kidding (birth) timestamp null by default
    meetup_kidding_date TIMESTAMP NULL
    DEFAULT NULL,

    -- Meetup table constraints and foreign keys
    CONSTRAINT fk_meetup_sire
        FOREIGN KEY (sire_id)
        REFERENCES goats(goat_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_meetup_dam
        FOREIGN KEY (dam_id)
        REFERENCES goats(goat_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_meetup_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;

-- Insert Statement:Users
INSERT INTO users
(
    user_email,
    user_username,
    user_password,
    user_role
)
VALUES
(
    'admin@example.com',
    'admin',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'admin'
),
(
    'manager@example.com',
    'manager',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'manager'
),
(
    'user@example.com',
    'user',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'user'
);

-- Insert Statement:Goats
INSERT INTO goats (
    goat_tag_number,
    goat_breed,
    goat_sex,
    goat_birth_date
) VALUES
    ('G-001', 'Boer', 'Male', '2023-03-10'),
    ('G-002', 'Boer', 'Female', '2023-06-15'),
    ('G-003', 'Anglo-Nubian', 'Female', '2022-11-02'),
    ('G-004', 'Saanen', 'Female', '2023-01-20'),
    ('G-005', 'Kiko', 'Male', '2022-09-05');

-- Insert Statement:Meetup
-- user_id 2 = manager
INSERT INTO meetup (
    sire_id,
    dam_id,
    user_id
) VALUES
    (1, 2, 2),
    (5, 3, 2),
    (1, 4, 2),
    (5, 2, 2),
    (1, 3, 2);




ALTER TABLE goats
    ADD COLUMN goat_photo VARCHAR(255) NULL DEFAULT NULL
    AFTER goat_birth_date;