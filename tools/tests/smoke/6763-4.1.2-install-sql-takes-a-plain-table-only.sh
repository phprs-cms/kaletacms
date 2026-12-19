echo "== 4.1.2 (N180): an add-on's install.sql cannot copy another table; an ordinary one with keys and options installs"
r6763_addon() { # <slug> <install.sql>
  mkdir -p "$WORK/web/extensions/$1"
  printf '{"name":"R6763","class":"%s\\\\Ext","requires":{"api":1}}' "$1" > "$WORK/web/extensions/$1/extension.json"
  printf '<?php namespace %s; final class Ext implements \\Kaleta\\Extension\\ExtensionInterface { public function register(\\Kaleta\\Extension\\Api $api): void {} }\n' "$1" > "$WORK/web/extensions/$1/Extension.php"
  printf '%s\n' "$2" > "$WORK/web/extensions/$1/install.sql"
  (cd "$WORK/web" && php -r 'require "system/bootstrap.php"; $app = Kaleta\Core\App::boot(); try { Kaleta\Extension\Registry::enable($app, $argv[1]); echo "on"; } catch (DomainException $e) { echo str_contains($e->getMessage(), "install.sql may only") ? "refused" : $e->getMessage(); }' -- "$1")
}
r6763_tables() { sq "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'ka\\_ext\\_r6763%'"; }
R6763_COPY=$(r6763_addon r6763copy 'CREATE TABLE IF NOT EXISTS ka_ext_r6763copy_a (idu INT) TABLE ka_uzivatele;')
R6763_LIKE=$(r6763_addon r6763like 'CREATE TABLE IF NOT EXISTS ka_ext_r6763like_a (LIKE ka_uzivatele);')
expect "4.1.2 N180: TABLE and LIKE are refused, nothing is created and the add-on stays off" "$R6763_COPY|$R6763_LIKE|$(r6763_tables)|$(setting_stored addons_enabled | grep -c r6763 || true)" "refused|refused|0|0"
R6763_PLAIN=$(r6763_addon r6763plain "CREATE TABLE IF NOT EXISTS ka_ext_r6763plain_a (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT, -- a comment; with TABLE in it
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00, note VARCHAR(40) NOT NULL DEFAULT 'TABLE (x)', PRIMARY KEY (id), KEY p (price)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='SELECT nothing';")
expect "4.1.2 N180: an ordinary table installs" "$R6763_PLAIN|$(r6763_tables)" "on|1"
(cd "$WORK/web" && php -r 'require "system/bootstrap.php"; Kaleta\Extension\Registry::disable(Kaleta\Core\App::boot(), "r6763plain");')
sq "DROP TABLE IF EXISTS ka_ext_r6763plain_a, ka_ext_r6763copy_a, ka_ext_r6763like_a; DELETE FROM ka_nastaveni WHERE promenna LIKE 'addons\\_error.r6763%'" > /dev/null
rm -rf "$WORK/web/extensions/r6763copy" "$WORK/web/extensions/r6763like" "$WORK/web/extensions/r6763plain"
