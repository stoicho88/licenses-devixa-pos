-- Devixa License Server. Times are UTC 'Y-m-d H:i:s'.

CREATE TABLE admins (
    id {ID},
    email VARCHAR(190) NOT NULL UNIQUE,
    name VARCHAR(190) NOT NULL DEFAULT '',
    password_hash VARCHAR(255) NOT NULL,
    last_login_at VARCHAR(32) NULL,
    created_at VARCHAR(32) NOT NULL
);

CREATE TABLE customers (
    id {ID},
    name VARCHAR(190) NOT NULL,
    company VARCHAR(190) NOT NULL DEFAULT '',
    eik VARCHAR(32) NOT NULL DEFAULT '',
    email VARCHAR(190) NOT NULL DEFAULT '',
    phone VARCHAR(64) NOT NULL DEFAULT '',
    notes {TEXT} NULL,
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NOT NULL
);

-- One subscription. The POS activates with activation_code; seats = how many installations may use it.
CREATE TABLE licenses (
    id {ID},
    customer_id BIGINT NOT NULL REFERENCES customers(id),
    product VARCHAR(32) NOT NULL DEFAULT 'pos',
    plan VARCHAR(32) NOT NULL,
    features {TEXT} NOT NULL,
    seats INTEGER NOT NULL DEFAULT 1,
    expires_at VARCHAR(32) NOT NULL,
    activation_code VARCHAR(32) NOT NULL UNIQUE,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    notes {TEXT} NULL,
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NOT NULL
);
CREATE INDEX licenses_customer ON licenses(customer_id);

-- A POS installation (its install_id from pos_settings) bound to a license.
CREATE TABLE installations (
    id {ID},
    license_id BIGINT NOT NULL REFERENCES licenses(id),
    install_id VARCHAR(64) NOT NULL,
    site_name VARCHAR(190) NOT NULL DEFAULT '',
    pos_version VARCHAR(32) NOT NULL DEFAULT '',
    ip VARCHAR(64) NOT NULL DEFAULT '',
    first_seen_at VARCHAR(32) NOT NULL,
    last_seen_at VARCHAR(32) NOT NULL,
    released_at VARCHAR(32) NULL
);
CREATE INDEX installations_install ON installations(install_id);
CREATE INDEX installations_license ON installations(license_id);

-- Every manual extension / payment (later: Stripe, Invoice Studio).
CREATE TABLE extensions (
    id {ID},
    license_id BIGINT NOT NULL REFERENCES licenses(id),
    previous_expires_at VARCHAR(32) NOT NULL,
    new_expires_at VARCHAR(32) NOT NULL,
    amount VARCHAR(32) NOT NULL DEFAULT '',
    currency VARCHAR(8) NOT NULL DEFAULT 'EUR',
    reference VARCHAR(190) NOT NULL DEFAULT '',
    note {TEXT} NULL,
    admin_id BIGINT NULL,
    created_at VARCHAR(32) NOT NULL
);
CREATE INDEX extensions_license ON extensions(license_id);

CREATE TABLE releases (
    id {ID},
    product VARCHAR(32) NOT NULL DEFAULT 'pos',
    version VARCHAR(32) NOT NULL,
    filename VARCHAR(190) NOT NULL,
    sha256 VARCHAR(64) NOT NULL,
    size BIGINT NOT NULL DEFAULT 0,
    notes {TEXT} NULL,
    published INTEGER NOT NULL DEFAULT 0,
    created_at VARCHAR(32) NOT NULL
);
CREATE UNIQUE INDEX releases_product_version ON releases(product, version);

-- Audit log: activations, refreshes, refusals, admin actions.
CREATE TABLE events (
    id {ID},
    license_id BIGINT NULL,
    installation_id BIGINT NULL,
    type VARCHAR(48) NOT NULL,
    detail {TEXT} NULL,
    ip VARCHAR(64) NOT NULL DEFAULT '',
    created_at VARCHAR(32) NOT NULL
);
CREATE INDEX events_license ON events(license_id);

CREATE TABLE rate_limits (
    bucket VARCHAR(190) PRIMARY KEY,
    window_start INTEGER NOT NULL,
    hits INTEGER NOT NULL
)
