echo "== 4.1.2 I57: a backup is never readable by the other accounts of the server; one made by cron under another user of the group stays usable on the web"
I6784_DIR="$WORK/web/storage/zalohy"; mkdir -p "$I6784_DIR"; I6784_MODE=$(php -r 'printf("%04o", fileperms($argv[1]) & 0777);' -- "$I6784_DIR")
cat > "$WORK/i6784.php" <<'PHP'
<?php
umask(0); // a server that closes nothing by itself
require getcwd() . '/system/bootstrap.php';
$app = new Kaleta\Core\App(require getcwd() . '/config.php');
$app->applyTimezone();
$name = Kaleta\Core\Backup::create($app->db(), 'i6784', false);
echo $name, ' ', sprintf('%04o', fileperms(Kaleta\Core\Backup::path($name)) & 0777), ' ', Kaleta\Core\Backup::header((string) Kaleta\Core\Backup::path($name))['made'] !== null ? 'readable' : 'broken';
PHP
chmod 0755 "$I6784_DIR"; I6784_OWN=$(cd "$WORK/web" && php "$WORK/i6784.php")
chmod 0775 "$I6784_DIR"; I6784_GROUP=$(cd "$WORK/web" && php "$WORK/i6784.php")
chmod "$I6784_MODE" "$I6784_DIR"
expect "4.1.2 I57: the dump is 0600 in a folder only its owner writes and 0640 in one its group writes too" "${I6784_OWN#* }|${I6784_GROUP#* }" "0600 readable|0640 readable"
check "4.1.2 I57: the Backups tab lists the closed backup" 200 "/admin.php?module=settings&tab=backups" "${I6784_GROUP%% *}"
rm -f "$I6784_DIR"/kaleta-*-i6784-* "$WORK/i6784.php"
