-- 001_initial_schema
-- Users, sessions, abuse protection, lists with members, invites and list settings
-- (wiki: Architektur, Anmeldung und Benutzer, Listen und Mitglieder).
-- Titles, items and streaming providers follow with their work packages.
-- Conventions: snake_case, calendar dates as DATE, timestamps in UTC (the
-- connection runs with time_zone '+00:00').
-- All tables and constraint names start with flimmer_: the database is shared
-- with Paul (one database on the hosting plan), whose names have no prefix.
-- Foreign key and check constraint names are unique per database in MySQL.

ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

-- Names compare case- and accent-insensitively (collation of the column).
CREATE TABLE flimmer_users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    display_name VARCHAR(50) NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_admin TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- One row per logged-in device. The cookie holds a random token; only its
-- SHA-256 hash is stored, so a leaked database does not leak sessions.
-- admin_until: admin rights of this session unlocked until then.
CREATE TABLE flimmer_sessions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_agent VARCHAR(255) NULL,
    last_seen_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    admin_until DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sessions_token (token_hash),
    KEY idx_sessions_user (user_id),
    KEY idx_sessions_expires (expires_at),
    CONSTRAINT flimmer_fk_sessions_user FOREIGN KEY (user_id) REFERENCES flimmer_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Attempts per action and subject ("user:<name>", "ip:<address or IPv6 /64>"):
-- failed logins, invalid invite links, searches. Rows older than a day are removed.
CREATE TABLE flimmer_rate_limits (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    action VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subject VARCHAR(150) NOT NULL,
    attempted_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rate_limits_subject (action, subject, attempted_at),
    KEY idx_rate_limits_attempted (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Security events (lockouts, foreign origins, access to other lists, invalid
-- invites, admin actions). Written only; read in the database for now.
CREATE TABLE flimmer_security_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ip VARCHAR(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id INT UNSIGNED NULL,
    detail VARCHAR(255) NULL,
    occurred_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_security_events_occurred (occurred_at),
    KEY idx_security_events_ip (ip, occurred_at),
    CONSTRAINT flimmer_fk_security_events_user FOREIGN KEY (user_id) REFERENCES flimmer_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- A list is the shared watchlist of a group; any user can be a member of any list.
CREATE TABLE flimmer_lists (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT flimmer_fk_lists_created_by FOREIGN KEY (created_by) REFERENCES flimmer_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Roles: owner (one per list) and member.
CREATE TABLE flimmer_list_members (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    list_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    role VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_list_members (list_id, user_id),
    KEY idx_list_members_user (user_id),
    CONSTRAINT flimmer_chk_list_members_role CHECK (role IN ('owner', 'member')),
    CONSTRAINT flimmer_fk_list_members_list FOREIGN KEY (list_id) REFERENCES flimmer_lists (id) ON DELETE CASCADE,
    CONSTRAINT flimmer_fk_list_members_user FOREIGN KEY (user_id) REFERENCES flimmer_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Invite links: into a list (by its owner) or, with list_id NULL, only a new
-- user (by the admin). The link carries a random token after "#"; only its
-- SHA-256 hash is stored.
CREATE TABLE flimmer_invites (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    list_id INT UNSIGNED NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_by INT UNSIGNED NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    used_by INT UNSIGNED NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invites_token (token_hash),
    KEY idx_invites_list (list_id, expires_at),
    CONSTRAINT flimmer_fk_invites_list FOREIGN KEY (list_id) REFERENCES flimmer_lists (id) ON DELETE CASCADE,
    CONSTRAINT flimmer_fk_invites_created_by FOREIGN KEY (created_by) REFERENCES flimmer_users (id) ON DELETE SET NULL,
    CONSTRAINT flimmer_fk_invites_used_by FOREIGN KEY (used_by) REFERENCES flimmer_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Settings per list ("key" is reserved in MySQL, hence name/value); defaults live in code.
CREATE TABLE flimmer_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    list_id INT UNSIGNED NOT NULL,
    name VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    value JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_settings (list_id, name),
    CONSTRAINT flimmer_fk_settings_list FOREIGN KEY (list_id) REFERENCES flimmer_lists (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
