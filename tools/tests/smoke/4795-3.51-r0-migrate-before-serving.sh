echo "== 3.51 R0 (D10): a site one database version behind migrates before new code serves – the public site, cron and MCP"
# 4.0: the baseline (Migration::BASELINE, 145) is the lowest version 4.0 runs on – one behind is the baseline, and the
# migration that brings it up is 0146 (it deletes settings rows of the 3.x data migrations); the version every migration
# ends at follows KALETA_DB_VERSION, not a number written here
R795_DB=$(sed -n 's/^const KALETA_DB_VERSION = \([0-9]*\);/\1/p' "$ROOT/system/bootstrap.php")
R795_BASE=$(sed -n 's/.*const int BASELINE = \([0-9]*\);.*/\1/p' "$ROOT/system/src/Core/Migration.php")
R795_TOKEN="kaleta_$(openssl rand -hex 24)"
sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) SELECT idu, 'r795 admin', 'full', 'all', SHA2('$R795_TOKEN', 256), '$(site_time)' FROM ka_uzivatele WHERE user = 'admin'" > /dev/null
r795_behind() { sq "REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('update_probe_at', 'r795'); UPDATE ka_nastaveni SET hodnota = '$R795_BASE' WHERE promenna = 'db_version'" > /dev/null; }
r795_state() { echo "$(sq "SELECT COUNT(*) FROM ka_nastaveni WHERE promenna = 'update_probe_at'")|$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'db_version'")"; }
r795_behind
R795_BEHIND=$(r795_state)
R795_SITE=$(curl -s -o /dev/null -w '%{http_code}' "$B/")
R795_AFTER_SITE=$(r795_state)
r795_behind
R795_CRON=$(curl -s "$B/ulohy?token=$(setting_plain tasks_token)" | cut -c1-2)
R795_AFTER_CRON=$(r795_state)
r795_behind
R795_MCP=$(mcp_call "$R795_TOKEN" site_info '{}' | grep -c '"kaleta_version' || true)
R795_AFTER_MCP=$(r795_state)
expect "3.51 R0 (D10): one behind (the baseline $R795_BASE, a row 0146 deletes) → the home page, cron (/ulohy) and an MCP call each run 0146 before they answer" \
  "$R795_BEHIND|$R795_SITE $R795_AFTER_SITE|$R795_CRON $R795_AFTER_CRON|$R795_MCP $R795_AFTER_MCP" "1|$R795_BASE|200 0|$R795_DB|OK 0|$R795_DB|1 0|$R795_DB"
sq "DELETE FROM ka_api_tokeny WHERE nazev = 'r795 admin'" > /dev/null
