-- 4.0.14: pre-orders for pickup (Core\Preorders). A visitor orders dishes of a collection (the menu) for a pickup time
-- on a later day and pays at the counter. Times are the clock on the wall of the site, like ka_bookings.
CREATE TABLE IF NOT EXISTS ka_preorders (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pickup_day    DATE NOT NULL,                                       -- site time zone
    pickup_time   CHAR(5) CHARACTER SET ascii NOT NULL,                -- HH:MM, the start of the slot
    status        VARCHAR(12) CHARACTER SET ascii NOT NULL DEFAULT 'new',  -- new | preparing | ready | handed | no_show | cancelled
    name          VARCHAR(150) NOT NULL,
    email         VARCHAR(190) NOT NULL DEFAULT '',
    phone         VARCHAR(40) NOT NULL DEFAULT '',
    note          VARCHAR(1000) NOT NULL DEFAULT '',
    payment       VARCHAR(5) CHARACTER SET ascii NOT NULL DEFAULT 'card', -- what the customer chose: card | qr | cash
    food_total    DECIMAL(10,2) NOT NULL DEFAULT 0,                    -- the dishes at the prices of the moment of ordering
    packaging     DECIMAL(10,2) NULL,                                  -- boxes and bags, counted by the counter at pickup; NULL = not yet
    paid_total    DECIMAL(10,2) NULL,                                  -- what was paid at pickup (food + packaging)
    paid_by       VARCHAR(5) CHARACTER SET ascii NULL,                 -- how it was paid at pickup: card | qr | cash
    token_hash    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, -- sha256 of the customer's cancel link token
    language      VARCHAR(35) CHARACTER SET ascii NOT NULL DEFAULT '',
    source        VARCHAR(255) NOT NULL DEFAULT '',                    -- the page it was sent from
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NOT NULL,
    handed_at     DATETIME NULL,
    cancelled_at  DATETIME NULL,
    cancelled_by  VARCHAR(10) CHARACTER SET ascii NULL,                -- customer | admin
    cancel_reason VARCHAR(300) NOT NULL DEFAULT '',
    anonymised_at DATETIME NULL,                                       -- the retention removed the name, e-mail, phone and note
    PRIMARY KEY (id),
    UNIQUE KEY ux_preorders_token (token_hash),
    KEY ix_preorders_pickup (pickup_day, pickup_time, status),
    KEY ix_preorders_status (status, pickup_day),
    KEY ix_preorders_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The dishes of a pre-order, copied at the moment of ordering: a later change of the menu never changes an order.
CREATE TABLE IF NOT EXISTS ka_preorder_items (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    preorder_id INT UNSIGNED NOT NULL,
    item_id     INT UNSIGNED NULL,                                     -- ka_kolekce_polozky.idp, no foreign key: a removed dish stays on the order
    name        VARCHAR(200) NOT NULL,
    price       DECIMAL(10,2) NOT NULL,
    quantity    SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY ix_preorder_items_order (preorder_id),
    KEY ix_preorder_items_item (item_id),
    CONSTRAINT fk_preorder_items_order FOREIGN KEY (preorder_id) REFERENCES ka_preorders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- One row per slot that ever had an order: placing an order locks its row (INSERT … ON DUPLICATE KEY UPDATE, one statement), so two visitors never
-- both get the last place of a slot. Holds no data of its own.
CREATE TABLE IF NOT EXISTS ka_preorder_slots (
    pickup_day  DATE NOT NULL,
    pickup_time CHAR(5) CHARACTER SET ascii NOT NULL,
    PRIMARY KEY (pickup_day, pickup_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- What happened to a pre-order, with who did it: shown in the detail.
CREATE TABLE IF NOT EXISTS ka_preorder_log (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    preorder_id INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL,
    user_id     INT UNSIGNED NULL,                                     -- ka_uzivatele.idu; NULL = the customer or the site
    action      VARCHAR(20) CHARACTER SET ascii NOT NULL,              -- created | status | handed | cancelled | edited
    detail      VARCHAR(200) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY ix_preorder_log_order (preorder_id, created_at),
    CONSTRAINT fk_preorder_log_order FOREIGN KEY (preorder_id) REFERENCES ka_preorders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
