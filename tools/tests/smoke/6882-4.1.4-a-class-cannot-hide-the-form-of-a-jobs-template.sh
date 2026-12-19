echo "== 4.1.4: publishing the look without Applications – a class restyled to hide the form of a jobs template (which has no Purpose) is refused, also in a component placed there"
T6882_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) SELECT 't6882_draft', hodnota FROM ka_nastaveni WHERE promenna = 'look_draft'" > /dev/null
features +applications
T6882_NOW=$(site_time)
sq "INSERT INTO ka_tridy (nazev, styl, css, zmeneno) VALUES ('wrap6882', '{}', '', '$T6882_NOW'), ('form6882', '{}', '', '$T6882_NOW'), ('free6882', '{}', '', '$T6882_NOW')" > /dev/null
T6882_COMP=$(sq "INSERT INTO ka_komponenty (nazev, vlastnosti, stavba) VALUES ('t6882', '[]', '{\"v\":1,\"deti\":[{\"id\":\"f6882\",\"typ\":\"formular\",\"tridy\":[\"form6882\"],\"obsah\":{\"nazev\":\"Apply\",\"pole\":[{\"typ\":\"email\",\"popisek\":\"E-mail\"}]}}]}'); SELECT LAST_INSERT_ID();")
T6882_JOBS=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, detail, pole, preset, stavba) VALUES ('T6882 jobs', 't6882-jobs', 1, '[]', 'jobs', '{\"v\":1,\"deti\":[{\"id\":\"s6882\",\"typ\":\"sekce\",\"tridy\":[\"wrap6882\"],\"deti\":[{\"id\":\"k6882\",\"typ\":\"komponenta\",\"obsah\":{\"komponenta\":\"$T6882_COMP\"}}]},{\"id\":\"t6882\",\"typ\":\"text\",\"tridy\":[\"free6882\"],\"obsah\":{\"text\":\"x\"}}]}'); SELECT LAST_INSERT_ID();")
cat > "$WORK/t6882.php" <<'PHP'
<?php
require getcwd() . '/system/bootstrap.php';
$app = new Kaleta\Core\App(require getcwd() . '/config.php');
$app->applyTimezone();
Kaleta\Builder\Build::$purposeAllowed = false; // a person without Applications
Kaleta\Core\Look::discard($app->settings());
Kaleta\Core\Look::setClass($app->settings(), $argv[1], ['styl' => ['mobil' => ['zobrazeni' => 'none']], 'css' => '']);
try {
    Kaleta\Builder\Publisher::guardClasses((array) (Kaleta\Core\Look::draft($app->settings())['classes'] ?? []), $app);
    echo 'published';
} catch (DomainException) {
    echo 'refused';
}
Kaleta\Core\Look::discard($app->settings());
PHP
t6882_hide() { (cd "$WORK/web" && php "$WORK/t6882.php" "$1"); }
expect "4.1.4: the class around the form and the class on the form inside the component are refused, a class beside it is published" "$(t6882_hide wrap6882)|$(t6882_hide form6882)|$(t6882_hide free6882)" "refused|refused|published"
features -applications
expect "4.1.4: with Job applications off the form takes enquiries and nothing is locked" "$(t6882_hide wrap6882)" "published"
sq "REPLACE INTO ka_nastaveni (promenna, hodnota) SELECT 'look_draft', hodnota FROM ka_nastaveni WHERE promenna = 't6882_draft'; DELETE FROM ka_nastaveni WHERE promenna = 't6882_draft'" > /dev/null
sq "DELETE FROM ka_kolekce WHERE idk = ${T6882_JOBS:-0}; DELETE FROM ka_komponenty WHERE idm = ${T6882_COMP:-0}; DELETE FROM ka_tridy WHERE nazev IN ('wrap6882', 'form6882', 'free6882')" > /dev/null
features --exact "$T6882_EXT"; rm -f "$WORK/t6882.php"
