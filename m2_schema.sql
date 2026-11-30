-- ParcelTrack Lite - Module 2 database script (MySQL / MariaDB)
-- Import once in phpMyAdmin. Safe to import again: existing tables are never changed or dropped.

-- Shared tables. Column names match the queries already used in the project.
-- These two statements do nothing if the tables already exist.
CREATE TABLE IF NOT EXISTS parcels (
    parcel_id         INT          NOT NULL AUTO_INCREMENT,
    tracking_no       VARCHAR(32)  NOT NULL,
    recipient_name    VARCHAR(100) NOT NULL,
    recipient_phone   VARCHAR(20)  NOT NULL,
    recipient_address VARCHAR(255) NOT NULL,
    current_status    VARCHAR(20)  NOT NULL DEFAULT 'Registered',
    assigned_rider_id INT          NULL,
    PRIMARY KEY (parcel_id),
    UNIQUE KEY uq_parcels_tracking_no (tracking_no),
    KEY idx_parcels_rider (assigned_rider_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS status_history (
    history_id INT         NOT NULL AUTO_INCREMENT,
    parcel_id  INT         NOT NULL,
    status     VARCHAR(20) NOT NULL,
    changed_by INT         NOT NULL,
    changed_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    photo_file VARCHAR(64) NULL,
    PRIMARY KEY (history_id),
    KEY idx_history_parcel (parcel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Module 2 table: which seller owns each parcel, and its weight.
CREATE TABLE IF NOT EXISTS m2_parcel_details (
    parcel_id INT          NOT NULL,
    seller_id INT          NOT NULL,
    weight_kg DECIMAL(5,2) NOT NULL,
    PRIMARY KEY (parcel_id),
    KEY idx_m2_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Module 2 table: rate limit for public tracking lookups.
CREATE TABLE IF NOT EXISTS tracking_lookups (
    lookup_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address   VARCHAR(45)     NOT NULL,
    looked_up_at INT UNSIGNED    NOT NULL,
    PRIMARY KEY (lookup_id),
    KEY idx_lookup_ip_time (ip_address, looked_up_at),
    KEY idx_lookup_time (looked_up_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
