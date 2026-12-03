-- Table #2 goats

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

-- Table #3 meetup
CREATE TABLE IF NOT EXISTS meetup(
    breeding_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Foreign key references
    -- sire_id = the male goat, dam_id = the female goat
    sire_id INT NOT NULL,
    dam_id INT NOT NULL,
    -- user who recorded the breeding
    user_id INT NOT NULL,

    -- Breeding timestamp not null by default
    breeding_date TIMESTAMP NOT NULL
    DEFAULT CURRENT_TIMESTAMP,

    -- Kidding (birth) timestamp null by default
    breeding_kidding_date TIMESTAMP NULL
    DEFAULT NULL,

    -- Breeding table constraints and foreign keys
    CONSTRAINT fk_breeding_sire
        FOREIGN KEY (sire_id)
        REFERENCES goats(goat_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_breeding_dam
        FOREIGN KEY (dam_id)
        REFERENCES goats(goat_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_breeding_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;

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

-- Insert Statement:Breeding
INSERT INTO breeding (
    sire_id,
    dam_id,
    user_id
) VALUES
    (1, 2, 2),
    (5, 3, 2),
    (1, 4, 2),
    (5, 2, 2),
    (1, 3, 2);