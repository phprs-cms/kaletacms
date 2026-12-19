<?php

declare(strict_types=1);

/* ---------- 4.1.2 (N180): install.sql – only a column list and plain table options; no statement that fills or copies the table from another one ---------- */
$n6763 = 'CREATE TABLE IF NOT EXISTS ka_ext_x_a ';
$accepts6763 = fn (array $statements): array => array_map(fn (string $rest): bool => Kaleta\Extension\Registry::isPlainCreateTable($n6763 . $rest), $statements);
check('4.1.2 N180: a TABLE, VALUES or LIKE in place of the query, in parentheses, after options or behind comments is refused, as is an option that reads elsewhere', $accepts6763([
    '(id INT, pw VARCHAR(20)) TABLE ka_secret', '(id INT) (TABLE ka_secret)', '(id INT) ENGINE=InnoDB TABLE ka_secret', '(id INT) AS TABLE ka_secret', '(id INT) IGNORE table `ka_secret`',
    "(id INT) /* a */ TABLE -- b\n ka_secret", '(TABLE ka_secret)', '((TABLE ka_secret))', '(id INT) VALUES ROW(1)', '(id INT) AS (VALUES ROW(1))', '(LIKE ka_secret)', '( /* a */ like `ka_secret`)',
    '(id INT) WITH t AS (TABLE ka_secret) TABLE t', '(id INT) SELECT * FROM ka_secret', '(id INT) ENGINE=MERGE UNION=(ka_secret)', "(id INT) ENGINE=FEDERATED CONNECTION='mysql://x'", "(id INT) DATA DIRECTORY='/tmp'",
    '(id INT', '(id INT))', '(id INT) x']), array_fill(0, 20, false));
check('4.1.2 N180: ordinary tables still install', $accepts6763([
    '(id INT)', "(id INT);\n", '(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, price DECIMAL(10,2) NOT NULL DEFAULT 0.00, KEY p (price)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    "(`table` INT, `values` TEXT COMMENT 'TABLE (x) LIKE', table_name VARCHAR(20)) ENGINE = InnoDB, COMMENT = 'TABLE ka_secret' ROW_FORMAT=DYNAMIC AUTO_INCREMENT=10",
    "(a VARCHAR(9) CHECK (a LIKE 'x%'), b INT AS (id + (1 * 2)) STORED, FOREIGN KEY (b) REFERENCES ka_stranky (ids) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 -- the end"]), [true, true, true, true, true]);
