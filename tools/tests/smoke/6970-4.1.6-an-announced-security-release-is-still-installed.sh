echo "== 4.1.6: a security release that was only announced installs itself once the site or its console allows it"
# a signed source of its own (a throwaway key, put back at the end); the package address is dead, so a try shows as "failed … (try 1 of 3)"
background_jobs hold
cp "$WORK/web/system/aktualizace.pub" "$WORK/aktualizace6970.pub"
S6970_V=$(app_php '$v = Kaleta\Core\Updater::majorOf(KALETA_VERSION) . ".99.70"; $pair = sodium_crypto_sign_keypair();
  file_put_contents("system/aktualizace.pub", base64_encode(sodium_crypto_sign_publickey($pair)) . " test6970\n");
  file_put_contents("media/s6970.json", json_encode(Kaleta\Core\Signature::signManifest(["verze" => $v, "vydano" => date("Y-m-d"), "zmeny" => ["test"], "min_php" => "8.3", "bezpecnostni" => true,
    "url" => "http://127.0.0.1:1/s6970.zip", "sha256" => str_repeat("a", 64)], sodium_crypto_sign_secretkey($pair)))); echo $v;')
S6970_WAS=$(sq "SELECT CONCAT_WS('~', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'update_url'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'auto_updates'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_email'))")
s6970_run() { app_php 'echo Kaleta\Core\Updater::runInBackground($app);'; }
s6970_old() { setting update_cache ''; } # twelve hours later: the source is asked again
s6970_mails() { sq "SELECT COUNT(*) FROM ka_posta WHERE komu = 's6970@example.com'"; }
setting update_url "$B/media/s6970.json"; setting site_email s6970@example.com; setting auto_updates 0; setting update_attempt ''; s6970_old
expect "4.1.6: automatic updates off – the release is announced once, the next checks send no other e-mail" \
  "$(s6970_run)|$(s6970_old; s6970_run)|$(s6970_run)|$(s6970_mails)" "announced $S6970_V|version $S6970_V available|checked recently|1"
setting auto_updates 1; s6970_old
expect "4.1.6: automatic updates switched on later – the announced release is tried" "$(s6970_run)" "failed $S6970_V (try 1 of 3)"
setting auto_updates 0; setting update_attempt ''; s6970_old
s6970_run > /dev/null
S6970_LINK=$(sq "SELECT CONCAT_WS('~', (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'fleet_console_url'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'fleet_site_id'), (SELECT hodnota FROM ka_nastaveni WHERE promenna = 'fleet_updates'))")
setting fleet_console_url http://127.0.0.1:1; setting fleet_site_id 1; setting fleet_updates 1; setting fleet_update_allowed "$S6970_V"
expect "4.1.6: the fleet console allows the announced release – it is tried at once, then waits for its next try" "$(s6970_run)|$(s6970_run)" "failed $S6970_V (try 1 of 3)|checked recently"
setting update_attempt "$S6970_V"; s6970_old
expect "4.1.6: out of tries stays out of tries, for the console too" "$(s6970_run)|$(s6970_run)" "version $S6970_V available|checked recently"
IFS='~' read -r S6970_A S6970_N S6970_C <<< "$S6970_LINK"; setting fleet_console_url "$S6970_A"; setting fleet_site_id "${S6970_N:-0}"; setting fleet_updates "${S6970_C:-0}"; setting fleet_update_allowed ''
IFS='~' read -r S6970_A S6970_N S6970_C <<< "$S6970_WAS"; setting update_url "$S6970_A"; setting auto_updates "$S6970_N"; setting site_email "$S6970_C"; setting update_attempt ''; s6970_old
sq "DELETE FROM ka_posta WHERE komu = 's6970@example.com'" > /dev/null
mv "$WORK/aktualizace6970.pub" "$WORK/web/system/aktualizace.pub"; rm -f "$WORK/web/media/s6970.json"
background_jobs resume
