-- 4.0: a backup never holds ka_restore_ledger (Core\RestoreLedger), so a site whose database was made by loading a Kaleta
-- backup with another tool (phpMyAdmin, the mysql client) has no such table. 3.x skipped the record then; 4.0 writes it on
-- every unsubscription and erasure. The same table as in schema.sql; a site that has it keeps it and its rows.
CREATE TABLE IF NOT EXISTS ka_restore_ledger (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind       VARCHAR(20) CHARACTER SET ascii NOT NULL,
    hash       CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_restore_ledger (kind, hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
