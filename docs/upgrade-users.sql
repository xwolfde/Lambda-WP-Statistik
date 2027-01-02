-- Nur für den leeren Schemaentwurf vor D15
ALTER TABLE users
    ADD email VARCHAR(254) NOT NULL CHECK (email <> ''),
    ADD display_name VARCHAR(120) NOT NULL DEFAULT '',
    ADD system_admin BOOLEAN NOT NULL DEFAULT FALSE,
    ADD last_step BIGINT NOT NULL DEFAULT 0,
    ADD created_utc DATETIME DEFAULT CURRENT_TIMESTAMP,
    ADD password_changed_utc DATETIME DEFAULT CURRENT_TIMESTAMP,
    ADD last_login_utc DATETIME,
    ALTER enabled SET DEFAULT TRUE;
