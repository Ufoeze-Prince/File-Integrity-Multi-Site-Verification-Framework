-- File Integrity Multi-Site Verification Framework
-- Import once into an empty database:  mysql -u USER -p DB_NAME < database/schema.sql

CREATE TABLE IF NOT EXISTS admin (
    id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email    VARCHAR(190) NOT NULL,
    password VARCHAR(255) NOT NULL,          -- password_hash() output, never plain text
    PRIMARY KEY (id),
    UNIQUE KEY admin_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Websites being monitored
CREATE TABLE IF NOT EXISTS websites (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    site_name      VARCHAR(100) NOT NULL,
    url            VARCHAR(255) NOT NULL,
    regenerate_url VARCHAR(255) NOT NULL,    -- public URL of the site's generate_hash.php
    date           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status         VARCHAR(20)  NOT NULL DEFAULT 'active',   -- 'active' or 'paused'
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Baseline (expected) hash for each watched file or table on each website
CREATE TABLE IF NOT EXISTS file_hashes (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    website_id   INT UNSIGNED NOT NULL,
    filename     VARCHAR(255) NOT NULL,
    hash         VARCHAR(64)  NOT NULL,      -- SHA-256, hex
    last_checked DATETIME     NULL,          -- last time the hash was verified as matching
    PRIMARY KEY (id),
    UNIQUE KEY file_hashes_site_file_unique (website_id, filename),
    CONSTRAINT file_hashes_website_fk
        FOREIGN KEY (website_id) REFERENCES websites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
