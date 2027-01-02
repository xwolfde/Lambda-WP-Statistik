-- xwolf Lambda Statistik | MySQL 8.4 | Entwurf für eine leere Datenbank
-- Alle DATETIME-Werte in UTC, außer ausdrücklich mit local bezeichneten Feldern.
-- Mandantenlokale IDs werden vom Aufrufer vergeben. Keine echten Anlagendaten.
SET NAMES utf8mb4;

CREATE TABLE tenants (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    totp_ciphertext VARBINARY(512),
    email VARCHAR(254) NOT NULL CHECK (email <> ''),
    display_name VARCHAR(120) NOT NULL DEFAULT '',
    system_admin BOOLEAN NOT NULL DEFAULT FALSE,
    last_step BIGINT NOT NULL DEFAULT 0,
    created_utc DATETIME DEFAULT CURRENT_TIMESTAMP,
    password_changed_utc DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_login_utc DATETIME,
    enabled BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tenant_memberships (
    tenant_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    role_key ENUM('admin','editor','viewer') NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (tenant_id, user_id),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_preferences (
    user_id INT UNSIGNED PRIMARY KEY,
    language VARCHAR(10) NOT NULL DEFAULT 'de',
    timezone VARCHAR(64) NOT NULL DEFAULT 'Europe/Berlin',
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE user_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash BINARY(32) NOT NULL UNIQUE,
    trusted_only BOOLEAN NOT NULL,
    started DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    touched DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (touched),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE user_tokens (
    session_id BIGINT UNSIGNED PRIMARY KEY,
    token_hash BINARY(32) NOT NULL UNIQUE,
    expires DATETIME NOT NULL,
    INDEX (expires),
    FOREIGN KEY (session_id) REFERENCES user_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_recovery_codes (
    user_id INT UNSIGNED NOT NULL,
    code_hash BINARY(32) NOT NULL,
    PRIMARY KEY (user_id, code_hash),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    bucket BINARY(32) PRIMARY KEY,
    failures INT UNSIGNED NOT NULL DEFAULT 0,
    attempted DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (attempted)
) ENGINE=InnoDB;

CREATE TABLE login_ip_failures (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash BINARY(32) NOT NULL,
    attempted DATETIME(6) NOT NULL,
    blocked_until DATETIME(6),
    INDEX (ip_hash, blocked_until),
    INDEX (ip_hash, attempted),
    INDEX (attempted)
) ENGINE=InnoDB;

CREATE TABLE security_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id INT UNSIGNED,
    action_key VARCHAR(40) NOT NULL,
    target_id INT UNSIGNED,
    tenant_id INT UNSIGNED,
    occurred_utc DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (occurred_utc)
) ENGINE=InnoDB;

CREATE TABLE site_pages (
    slug ENUM('impressum','datenschutz','barrierefreiheit') PRIMARY KEY,
    content TEXT NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_utc DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE site_settings (
    id TINYINT UNSIGNED PRIMARY KEY CHECK (id = 1),
    title VARCHAR(120),
    logo MEDIUMBLOB,
    scop_max TINYINT UNSIGNED NOT NULL DEFAULT 8,
    season_days SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    default_period VARCHAR(12) NOT NULL DEFAULT 'month',
    revision INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- BEGIN HEAT PUMP SCHEMA
CREATE TABLE installations (
    tenant_id INT UNSIGNED NOT NULL,
    id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    tz_name VARCHAR(64) NOT NULL,
    PRIMARY KEY (tenant_id, id),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE installation_diagrams (
    tenant_id INT UNSIGNED NOT NULL,
    installation_id INT UNSIGNED NOT NULL,
    token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    mime_type ENUM('image/png','image/jpeg') NOT NULL,
    image_data MEDIUMBLOB NOT NULL,
    PRIMARY KEY (tenant_id, installation_id),
    FOREIGN KEY (tenant_id, installation_id) REFERENCES installations(tenant_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE devices (
    tenant_id INT UNSIGNED NOT NULL,
    id INT UNSIGNED NOT NULL,
    installation_id INT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    PRIMARY KEY (tenant_id, id),
    FOREIGN KEY (tenant_id, installation_id) REFERENCES installations(tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE installation_revisions (
    tenant_id INT UNSIGNED NOT NULL,
    installation_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    changed_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    origin VARCHAR(32) NOT NULL DEFAULT 'manual',
    snapshot JSON NOT NULL,
    PRIMARY KEY (tenant_id, installation_id, revision),
    INDEX ix_device_revision (tenant_id, device_id, revision),
    FOREIGN KEY (tenant_id, installation_id) REFERENCES installations(tenant_id, id),
    FOREIGN KEY (tenant_id, device_id) REFERENCES devices(tenant_id, id),
    FOREIGN KEY (tenant_id, actor_id) REFERENCES tenant_memberships(tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE data_sources (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    id SMALLINT UNSIGNED NOT NULL,
    source_kind VARCHAR(32) NOT NULL,
    PRIMARY KEY (tenant_id, device_id, id),
    FOREIGN KEY (tenant_id, device_id) REFERENCES devices(tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Eine Reihe fasst die fachlich zusammengehörenden Module zusammen.
CREATE TABLE measurement_series (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    id SMALLINT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    boundary_key VARCHAR(64) NOT NULL,
    PRIMARY KEY (tenant_id, device_id, id),
    FOREIGN KEY (tenant_id, device_id) REFERENCES devices(tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE configuration_history (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    series_id SMALLINT UNSIGNED NOT NULL,
    valid_from_utc DATETIME NOT NULL,
    mapping_json JSON NOT NULL,
    PRIMARY KEY (tenant_id, device_id, series_id, valid_from_utc),
    FOREIGN KEY (tenant_id, device_id, series_id) REFERENCES measurement_series(tenant_id, device_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE imports (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    id INT UNSIGNED NOT NULL,
    source_id SMALLINT UNSIGNED NOT NULL,
    sha256 BINARY(32) NOT NULL,
    archive_key VARCHAR(180) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    parser_version VARCHAR(32) NOT NULL,
    header_json JSON NOT NULL,
    tz_name VARCHAR(64) NOT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'pending',
    first_utc DATETIME,
    end_utc DATETIME,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    accepted_rows INT UNSIGNED NOT NULL DEFAULT 0,
    duplicate_rows INT UNSIGNED NOT NULL DEFAULT 0,
    rejected_rows INT UNSIGNED NOT NULL DEFAULT 0,
    created_utc DATETIME NOT NULL,
    PRIMARY KEY (tenant_id, device_id, id),
    UNIQUE (tenant_id, device_id, source_id, sha256),
    UNIQUE (tenant_id, archive_key),
    INDEX ix_import_time (tenant_id, device_id, first_utc),
    FOREIGN KEY (tenant_id, device_id, source_id) REFERENCES data_sources(tenant_id, device_id, id),
    CHECK (state IN ('pending','running','complete','failed','review')),
    CHECK (end_utc > first_utc),
    CHECK (accepted_rows + duplicate_rows + rejected_rows <= total_rows)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE import_issues (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    import_id INT UNSIGNED NOT NULL,
    issue_no INT UNSIGNED NOT NULL,
    line_from INT UNSIGNED NOT NULL,
    line_to INT UNSIGNED NOT NULL,
    issue_code VARCHAR(40) NOT NULL,
    field_key VARCHAR(80),
    module_no SMALLINT UNSIGNED,
    time_local DATETIME,
    related_import_id INT UNSIGNED,
    related_line INT UNSIGNED,
    resolution JSON,
    PRIMARY KEY (tenant_id, device_id, import_id, issue_no),
    FOREIGN KEY (tenant_id, device_id, import_id) REFERENCES imports(tenant_id, device_id, id),
    FOREIGN KEY (tenant_id, device_id, related_import_id) REFERENCES imports(tenant_id, device_id, id),
    CHECK (line_from > 0 AND line_to >= line_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Durchgehende Bereiche statt einer Zuordnung je Minute.
CREATE TABLE source_ranges (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    series_id SMALLINT UNSIGNED NOT NULL,
    first_utc DATETIME NOT NULL,
    end_utc DATETIME NOT NULL,
    import_id INT UNSIGNED NOT NULL,
    line_from INT UNSIGNED NOT NULL,
    line_to INT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_id, device_id, series_id, first_utc, import_id, line_from),
    FOREIGN KEY (tenant_id, device_id, series_id) REFERENCES measurement_series(tenant_id, device_id, id),
    FOREIGN KEY (tenant_id, device_id, import_id) REFERENCES imports(tenant_id, device_id, id),
    CHECK (line_from > 0 AND line_to >= line_from AND end_utc > first_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE aggregation_state (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    series_id SMALLINT UNSIGNED NOT NULL,
    dirty_from DATETIME,
    dirty_until DATETIME,
    calc_version SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_id, device_id, series_id),
    FOREIGN KEY (tenant_id, device_id, series_id) REFERENCES measurement_series(tenant_id, device_id, id),
    CHECK ((dirty_from IS NULL AND dirty_until IS NULL) OR
        (dirty_from IS NOT NULL AND dirty_until IS NOT NULL AND dirty_until > dirty_from))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE hourly_metrics (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    series_id SMALLINT UNSIGNED NOT NULL,
    hour_utc DATETIME NOT NULL,
    calc_version SMALLINT UNSIGNED NOT NULL,
    quality_flags INT UNSIGNED NOT NULL DEFAULT 0,
    observed_s SMALLINT UNSIGNED NOT NULL,
    heat_s SMALLINT UNSIGNED NOT NULL,
    electric_s SMALLINT UNSIGNED NOT NULL,
    paired_s SMALLINT UNSIGNED NOT NULL,
    heat_positive_ws BIGINT NOT NULL,
    heat_negative_ws BIGINT NOT NULL,
    electric_ws BIGINT NOT NULL,
    paired_heat_ws BIGINT NOT NULL,
    paired_electric_ws BIGINT NOT NULL,
    compressor_valid_s SMALLINT UNSIGNED NOT NULL,
    compressor_on_s SMALLINT UNSIGNED NOT NULL,
    compressor_starts SMALLINT UNSIGNED NOT NULL,
    state_valid_s SMALLINT UNSIGNED NOT NULL,
    defrost_s SMALLINT UNSIGNED NOT NULL,
    defrost_starts SMALLINT UNSIGNED NOT NULL,
    dhw_valid_s SMALLINT UNSIGNED NOT NULL,
    dhw_charge_s SMALLINT UNSIGNED NOT NULL,
    dhw_starts SMALLINT UNSIGNED NOT NULL,
    alarm_valid_s SMALLINT UNSIGNED NOT NULL,
    alarm_s SMALLINT UNSIGNED NOT NULL,
    alarm_starts SMALLINT UNSIGNED NOT NULL,
    ambient_s SMALLINT UNSIGNED NOT NULL,
    ambient_sum_x100s INT NOT NULL,
    ambient_min_x100 SMALLINT,
    ambient_max_x100 SMALLINT,
    flow_s SMALLINT UNSIGNED NOT NULL,
    flow_sum_x100s INT NOT NULL,
    flow_min_x100 SMALLINT,
    flow_max_x100 SMALLINT,
    return_s SMALLINT UNSIGNED NOT NULL,
    return_sum_x100s INT NOT NULL,
    return_min_x100 SMALLINT,
    return_max_x100 SMALLINT,
    spread_s SMALLINT UNSIGNED NOT NULL,
    spread_sum_x100s INT NOT NULL,
    spread_min_x100 SMALLINT,
    spread_max_x100 SMALLINT,
    circuit_flow_s SMALLINT UNSIGNED NOT NULL,
    circuit_flow_sum_x100s INT NOT NULL,
    circuit_flow_min_x100 SMALLINT,
    circuit_flow_max_x100 SMALLINT,
    circuit_target_s SMALLINT UNSIGNED NOT NULL,
    circuit_target_sum_x100s INT NOT NULL,
    circuit_target_min_x100 SMALLINT,
    circuit_target_max_x100 SMALLINT,
    circuit_error_s SMALLINT UNSIGNED NOT NULL,
    circuit_error_sum_x100s INT NOT NULL,
    circuit_error_min_x100 SMALLINT,
    circuit_error_max_x100 SMALLINT,
    dhw_top_s SMALLINT UNSIGNED NOT NULL,
    dhw_top_sum_x100s INT NOT NULL,
    dhw_top_min_x100 SMALLINT,
    dhw_top_max_x100 SMALLINT,
    dhw_bottom_s SMALLINT UNSIGNED NOT NULL,
    dhw_bottom_sum_x100s INT NOT NULL,
    dhw_bottom_min_x100 SMALLINT,
    dhw_bottom_max_x100 SMALLINT,
    buffer_top_s SMALLINT UNSIGNED NOT NULL,
    buffer_top_sum_x100s INT NOT NULL,
    buffer_top_min_x100 SMALLINT,
    buffer_top_max_x100 SMALLINT,
    buffer_bottom_s SMALLINT UNSIGNED NOT NULL,
    buffer_bottom_sum_x100s INT NOT NULL,
    buffer_bottom_min_x100 SMALLINT,
    buffer_bottom_max_x100 SMALLINT,
    cop_s SMALLINT UNSIGNED NOT NULL,
    cop_sum_x100s INT NOT NULL,
    cop_min_x100 SMALLINT,
    cop_max_x100 SMALLINT,
    modulation_s SMALLINT UNSIGNED NOT NULL,
    modulation_sum_x100s INT NOT NULL,
    modulation_min_x100 SMALLINT,
    modulation_max_x100 SMALLINT,
    PRIMARY KEY (tenant_id, device_id, series_id, hour_utc),
    FOREIGN KEY (tenant_id, device_id, series_id) REFERENCES measurement_series(tenant_id, device_id, id),
    CHECK (MINUTE(hour_utc) = 0 AND SECOND(hour_utc) = 0 AND observed_s <= 3600),
    CHECK (heat_s <= observed_s AND electric_s <= observed_s AND heat_negative_ws <= 0 AND heat_positive_ws >= 0 AND electric_ws >= 0 AND paired_electric_ws >= 0),
    CHECK (paired_s <= heat_s AND paired_s <= electric_s AND paired_electric_ws <= electric_ws),
    CHECK (heat_s > 0 OR (heat_positive_ws = 0 AND heat_negative_ws = 0)),
    CHECK (electric_s > 0 OR electric_ws = 0),
    CHECK (paired_s > 0 OR (paired_heat_ws = 0 AND paired_electric_ws = 0)),
    CHECK (compressor_on_s <= compressor_valid_s AND compressor_valid_s <= observed_s),
    CHECK (defrost_s <= state_valid_s AND state_valid_s <= observed_s),
    CHECK (dhw_charge_s <= dhw_valid_s AND dhw_valid_s <= observed_s),
    CHECK (alarm_s <= alarm_valid_s AND alarm_valid_s <= observed_s),
    CHECK ((ambient_s = 0 AND ambient_sum_x100s = 0 AND ambient_min_x100 IS NULL AND ambient_max_x100 IS NULL)
        OR (ambient_s BETWEEN 1 AND observed_s AND ambient_min_x100 IS NOT NULL AND ambient_max_x100 IS NOT NULL
            AND ambient_sum_x100s BETWEEN ambient_min_x100 * CAST(ambient_s AS SIGNED) AND ambient_max_x100 * CAST(ambient_s AS SIGNED))),
    CHECK ((flow_s = 0 AND flow_sum_x100s = 0 AND flow_min_x100 IS NULL AND flow_max_x100 IS NULL)
        OR (flow_s BETWEEN 1 AND observed_s AND flow_min_x100 IS NOT NULL AND flow_max_x100 IS NOT NULL
            AND flow_sum_x100s BETWEEN flow_min_x100 * CAST(flow_s AS SIGNED) AND flow_max_x100 * CAST(flow_s AS SIGNED))),
    CHECK ((return_s = 0 AND return_sum_x100s = 0 AND return_min_x100 IS NULL AND return_max_x100 IS NULL)
        OR (return_s BETWEEN 1 AND observed_s AND return_min_x100 IS NOT NULL AND return_max_x100 IS NOT NULL
            AND return_sum_x100s BETWEEN return_min_x100 * CAST(return_s AS SIGNED) AND return_max_x100 * CAST(return_s AS SIGNED))),
    CHECK ((spread_s = 0 AND spread_sum_x100s = 0 AND spread_min_x100 IS NULL AND spread_max_x100 IS NULL)
        OR (spread_s BETWEEN 1 AND observed_s AND spread_min_x100 IS NOT NULL AND spread_max_x100 IS NOT NULL
            AND spread_sum_x100s BETWEEN spread_min_x100 * CAST(spread_s AS SIGNED) AND spread_max_x100 * CAST(spread_s AS SIGNED))),
    CHECK ((circuit_flow_s = 0 AND circuit_flow_sum_x100s = 0 AND circuit_flow_min_x100 IS NULL AND circuit_flow_max_x100 IS NULL)
        OR (circuit_flow_s BETWEEN 1 AND observed_s AND circuit_flow_min_x100 IS NOT NULL AND circuit_flow_max_x100 IS NOT NULL
            AND circuit_flow_sum_x100s BETWEEN circuit_flow_min_x100 * CAST(circuit_flow_s AS SIGNED) AND circuit_flow_max_x100 * CAST(circuit_flow_s AS SIGNED))),
    CHECK ((circuit_target_s = 0 AND circuit_target_sum_x100s = 0 AND circuit_target_min_x100 IS NULL AND circuit_target_max_x100 IS NULL)
        OR (circuit_target_s BETWEEN 1 AND observed_s AND circuit_target_min_x100 IS NOT NULL AND circuit_target_max_x100 IS NOT NULL
            AND circuit_target_sum_x100s BETWEEN circuit_target_min_x100 * CAST(circuit_target_s AS SIGNED) AND circuit_target_max_x100 * CAST(circuit_target_s AS SIGNED))),
    CHECK ((circuit_error_s = 0 AND circuit_error_sum_x100s = 0 AND circuit_error_min_x100 IS NULL AND circuit_error_max_x100 IS NULL)
        OR (circuit_error_s BETWEEN 1 AND observed_s AND circuit_error_min_x100 IS NOT NULL AND circuit_error_max_x100 IS NOT NULL
            AND circuit_error_sum_x100s BETWEEN circuit_error_min_x100 * CAST(circuit_error_s AS SIGNED) AND circuit_error_max_x100 * CAST(circuit_error_s AS SIGNED))),
    CHECK ((dhw_top_s = 0 AND dhw_top_sum_x100s = 0 AND dhw_top_min_x100 IS NULL AND dhw_top_max_x100 IS NULL)
        OR (dhw_top_s BETWEEN 1 AND observed_s AND dhw_top_min_x100 IS NOT NULL AND dhw_top_max_x100 IS NOT NULL
            AND dhw_top_sum_x100s BETWEEN dhw_top_min_x100 * CAST(dhw_top_s AS SIGNED) AND dhw_top_max_x100 * CAST(dhw_top_s AS SIGNED))),
    CHECK ((dhw_bottom_s = 0 AND dhw_bottom_sum_x100s = 0 AND dhw_bottom_min_x100 IS NULL AND dhw_bottom_max_x100 IS NULL)
        OR (dhw_bottom_s BETWEEN 1 AND observed_s AND dhw_bottom_min_x100 IS NOT NULL AND dhw_bottom_max_x100 IS NOT NULL
            AND dhw_bottom_sum_x100s BETWEEN dhw_bottom_min_x100 * CAST(dhw_bottom_s AS SIGNED) AND dhw_bottom_max_x100 * CAST(dhw_bottom_s AS SIGNED))),
    CHECK ((buffer_top_s = 0 AND buffer_top_sum_x100s = 0 AND buffer_top_min_x100 IS NULL AND buffer_top_max_x100 IS NULL)
        OR (buffer_top_s BETWEEN 1 AND observed_s AND buffer_top_min_x100 IS NOT NULL AND buffer_top_max_x100 IS NOT NULL
            AND buffer_top_sum_x100s BETWEEN buffer_top_min_x100 * CAST(buffer_top_s AS SIGNED) AND buffer_top_max_x100 * CAST(buffer_top_s AS SIGNED))),
    CHECK ((buffer_bottom_s = 0 AND buffer_bottom_sum_x100s = 0 AND buffer_bottom_min_x100 IS NULL AND buffer_bottom_max_x100 IS NULL)
        OR (buffer_bottom_s BETWEEN 1 AND observed_s AND buffer_bottom_min_x100 IS NOT NULL AND buffer_bottom_max_x100 IS NOT NULL
            AND buffer_bottom_sum_x100s BETWEEN buffer_bottom_min_x100 * CAST(buffer_bottom_s AS SIGNED) AND buffer_bottom_max_x100 * CAST(buffer_bottom_s AS SIGNED))),
    CHECK ((cop_s = 0 AND cop_sum_x100s = 0 AND cop_min_x100 IS NULL AND cop_max_x100 IS NULL)
        OR (cop_s BETWEEN 1 AND observed_s AND cop_min_x100 IS NOT NULL AND cop_max_x100 IS NOT NULL
            AND cop_sum_x100s BETWEEN cop_min_x100 * CAST(cop_s AS SIGNED) AND cop_max_x100 * CAST(cop_s AS SIGNED))),
    CHECK ((modulation_s = 0 AND modulation_sum_x100s = 0 AND modulation_min_x100 IS NULL AND modulation_max_x100 IS NULL)
        OR (modulation_s BETWEEN 1 AND observed_s AND modulation_min_x100 IS NOT NULL AND modulation_max_x100 IS NOT NULL
            AND modulation_sum_x100s BETWEEN modulation_min_x100 * CAST(modulation_s AS SIGNED) AND modulation_max_x100 * CAST(modulation_s AS SIGNED)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE operating_events (
    tenant_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    series_id SMALLINT UNSIGNED NOT NULL,
    start_utc DATETIME NOT NULL,
    event_type VARCHAR(24) CHARACTER SET ascii NOT NULL,
    event_code INT NOT NULL DEFAULT 0,
    end_utc DATETIME,
    quality_flags INT UNSIGNED NOT NULL DEFAULT 0,
    calc_version SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_id, device_id, series_id, start_utc, event_type, event_code),
    FOREIGN KEY (tenant_id, device_id, series_id) REFERENCES measurement_series(tenant_id, device_id, id),
    CHECK (end_utc IS NULL OR end_utc > start_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE dashboards (
    tenant_id INT UNSIGNED NOT NULL,
    id INT UNSIGNED NOT NULL,
    owner_id INT UNSIGNED NOT NULL,
    title VARCHAR(120) NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    time_filter JSON NOT NULL,
    PRIMARY KEY (tenant_id, id),
    FOREIGN KEY (tenant_id, owner_id) REFERENCES tenant_memberships(tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE dashboard_widgets (
    tenant_id INT UNSIGNED NOT NULL,
    dashboard_id INT UNSIGNED NOT NULL,
    id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    series_id SMALLINT UNSIGNED NOT NULL,
    widget_type VARCHAR(40) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    grid_span TINYINT UNSIGNED NOT NULL,
    settings JSON NOT NULL,
    PRIMARY KEY (tenant_id, dashboard_id, id),
    UNIQUE (tenant_id, dashboard_id, sort_order),
    FOREIGN KEY (tenant_id, dashboard_id) REFERENCES dashboards(tenant_id, id),
    FOREIGN KEY (tenant_id, device_id, series_id) REFERENCES measurement_series(tenant_id, device_id, id),
    CHECK (grid_span IN (3,4,6,12))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE guest_access (
    invitation CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    owner_id INT UNSIGNED NOT NULL,
    dashboard_id INT UNSIGNED NOT NULL,
    device_id INT UNSIGNED NOT NULL,
    series_id SMALLINT UNSIGNED NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    generation INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (tenant_id, owner_id) REFERENCES tenant_memberships(tenant_id, user_id),
    FOREIGN KEY (tenant_id, dashboard_id) REFERENCES dashboards(tenant_id, id) ON DELETE CASCADE,
    FOREIGN KEY (tenant_id, device_id, series_id) REFERENCES measurement_series(tenant_id, device_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE publications (
    tenant_id INT UNSIGNED NOT NULL,
    id INT UNSIGNED NOT NULL,
    dashboard_id INT UNSIGNED NOT NULL,
    slug VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    public_snapshot JSON NOT NULL,
    published_utc DATETIME NOT NULL,
    revoked_utc DATETIME,
    PRIMARY KEY (tenant_id, id),
    FOREIGN KEY (tenant_id, dashboard_id) REFERENCES dashboards(tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_log (
    tenant_id INT UNSIGNED NOT NULL,
    id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED,
    action_key VARCHAR(64) NOT NULL,
    occurred_utc DATETIME NOT NULL,
    object_ref VARCHAR(120) NOT NULL,
    PRIMARY KEY (tenant_id, id),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id),
    FOREIGN KEY (tenant_id, actor_id) REFERENCES tenant_memberships(tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Eine Zeile je Messreihe und UTC-Stunde. Perioden aus Summen neu berechnen.
CREATE VIEW hourly_kpis AS
SELECT tenant_id, device_id, series_id, hour_utc, calc_version, quality_flags,
    observed_s / 3600.0 AS coverage,
    paired_s / 3600.0 AS paired_coverage,
    CASE WHEN heat_s > 0 THEN (heat_positive_ws + heat_negative_ws) / 3600000.0 END AS net_heat_kwh,
    CASE WHEN heat_s > 0 THEN heat_positive_ws / 3600000.0 END AS gross_heat_kwh,
    CASE WHEN heat_s > 0 THEN heat_negative_ws / 3600000.0 END AS negative_heat_kwh,
    CASE WHEN electric_s > 0 THEN electric_ws / 3600000.0 END AS electric_kwh,
    CASE WHEN paired_s > 0 THEN 1.0 * paired_heat_ws / NULLIF(paired_electric_ws, 0) END AS work_ratio,
    CASE WHEN compressor_valid_s > 0 THEN compressor_on_s / 3600.0 END AS compressor_hours,
    CASE WHEN compressor_valid_s > 0 THEN compressor_starts END AS compressor_starts,
    CASE WHEN state_valid_s > 0 THEN defrost_s / 60.0 END AS defrost_minutes,
    CASE WHEN state_valid_s > 0 THEN defrost_starts END AS defrost_starts,
    CASE WHEN dhw_valid_s > 0 THEN dhw_charge_s / 60.0 END AS dhw_minutes,
    CASE WHEN dhw_valid_s > 0 THEN dhw_starts END AS dhw_starts,
    CASE WHEN alarm_valid_s > 0 THEN alarm_s / 60.0 END AS alarm_minutes,
    CASE WHEN alarm_valid_s > 0 THEN alarm_starts END AS alarm_starts,
    ambient_sum_x100s / NULLIF(100.0 * ambient_s, 0) AS ambient_avg,
    flow_sum_x100s / NULLIF(100.0 * flow_s, 0) AS flow_avg,
    return_sum_x100s / NULLIF(100.0 * return_s, 0) AS return_avg,
    spread_sum_x100s / NULLIF(100.0 * spread_s, 0) AS spread_avg,
    circuit_flow_sum_x100s / NULLIF(100.0 * circuit_flow_s, 0) AS circuit_flow_avg,
    circuit_target_sum_x100s / NULLIF(100.0 * circuit_target_s, 0) AS circuit_target_avg,
    circuit_error_sum_x100s / NULLIF(100.0 * circuit_error_s, 0) AS circuit_error_avg,
    dhw_top_sum_x100s / NULLIF(100.0 * dhw_top_s, 0) AS dhw_top_avg,
    dhw_bottom_sum_x100s / NULLIF(100.0 * dhw_bottom_s, 0) AS dhw_bottom_avg,
    buffer_top_sum_x100s / NULLIF(100.0 * buffer_top_s, 0) AS buffer_top_avg,
    buffer_bottom_sum_x100s / NULLIF(100.0 * buffer_bottom_s, 0) AS buffer_bottom_avg,
    cop_sum_x100s / NULLIF(100.0 * cop_s, 0) AS cop_avg,
    modulation_sum_x100s / NULLIF(100.0 * modulation_s, 0) AS modulation_avg
FROM hourly_metrics;
