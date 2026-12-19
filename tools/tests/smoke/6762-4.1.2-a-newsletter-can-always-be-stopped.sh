echo "== 4.1.2 (N175): stopping a newsletter through Claude passes the guardrails – the hourly limit and the destructive switch hold for everything else"
R6762_EXT=$(sq "SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'")
features +newsletter
R6762_TOKEN="kaleta_$(openssl rand -hex 24)"; R6762_NOW=$(site_time); R6762_LIMIT=$(setting_stored claude_change_limit); R6762_DESTRUCTIVE=$(setting_stored claude_destructive)
R6762_LAST=$(sq "SELECT COALESCE(MAX(idp), 0) FROM ka_protokol")
# a user of its own: the limit counts per user, the administrator's earlier Claude changes do not matter
sq "INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('r6762-admin', 'x', 'Admin R6762', 'admin-r6762@example.com', 'en', 2, '$R6762_NOW', '$R6762_NOW', 0, 'off')" > /dev/null
R6762_USER=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 'r6762-admin'")
sq "INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) VALUES ($R6762_USER, 'r6762', 'full', 'all', SHA2('$R6762_TOKEN', 256), '$R6762_NOW')" > /dev/null
r6762_newsletter() { sq "INSERT INTO ka_newsletters (subject, intro, news_mode, status, author, created, changed, scheduled_at, started_at, recipients) VALUES ('R6762 $1', 'x', 'none', '$1', $R6762_USER, '$R6762_NOW', '$R6762_NOW', $2, $3, 1); SELECT LAST_INSERT_ID();"; }
R6762_SENDING=$(r6762_newsletter sending NULL "'$R6762_NOW'"); R6762_PLANNED=$(r6762_newsletter scheduled "'2099-01-01 08:00:00'" NULL); R6762_SECOND=$(r6762_newsletter sending NULL "'$R6762_NOW'"); R6762_DRAFT=$(r6762_newsletter draft NULL NULL)
r6762_status() { sq "SELECT status FROM ka_newsletters WHERE id = $1"; }
r6762_call() { mcp_result "$R6762_TOKEN" "$1" "$2"; }
background_jobs hold
setting claude_destructive 0; setting claude_change_limit 1
R6762_DELETE=$(r6762_call delete_newsletter "{\"id\":$R6762_DRAFT}" | grep -c 'switched off deleting' || true)
r6762_call send_newsletter "{\"id\":$R6762_SENDING,\"pause\":true}" > /dev/null
expect "4.1.2 N175: with deleting switched off for Claude a delete is refused, a running newsletter is still paused" "$R6762_DELETE|$(r6762_status "$R6762_SENDING")" "1|paused"
setting claude_destructive 1
R6762_FIRST=$(r6762_call save_redirect '{"from":"/r6762-a","to":"/"}' | grep -c 'reached the limit' || true)
R6762_OVER=$(r6762_call save_redirect '{"from":"/r6762-b","to":"/"}' | grep -c 'reached the limit' || true)
expect "4.1.2 N175: the pause did not use up the limit of one change; the next change is over it" "$R6762_FIRST|$R6762_OVER" "0|1"
r6762_call send_newsletter "{\"id\":$R6762_PLANNED,\"unschedule\":true}" > /dev/null
r6762_call send_newsletter "{\"id\":$R6762_SECOND,\"pause\":true}" > /dev/null
expect "4.1.2 N175: over the limit a newsletter is still taken off the schedule and another one paused" "$(r6762_status "$R6762_PLANNED")|$(r6762_status "$R6762_SECOND")" "draft|paused"
# a real send (mcp_call repeats it with its code), even one that calls itself a stop, is refused over the limit
R6762_SEND=$(r6762_call send_newsletter "{\"id\":$R6762_DRAFT,\"titulek\":\"stop_newsletter\",\"at\":\"2099-01-01 08:00\"}" | grep -c 'reached the limit' || true)
expect "4.1.2 N175: scheduling a send is refused over the limit as before" "$R6762_SEND|$(r6762_status "$R6762_DRAFT")" "1|draft"
expect "4.1.2 N175: each stop has its change-log row" \
  "$(sq "SELECT GROUP_CONCAT(popis ORDER BY idp) FROM ka_protokol WHERE idp > $R6762_LAST AND modul = 'claude' AND akce = 'stop_newsletter' AND kdo = $R6762_USER")" "$R6762_SENDING,$R6762_PLANNED,$R6762_SECOND"
background_jobs resume
setting claude_change_limit "${R6762_LIMIT:-0}"; setting claude_destructive "${R6762_DESTRUCTIVE:-1}"
sq "DELETE FROM ka_newsletters WHERE subject LIKE 'R6762 %'; DELETE FROM ka_presmerovani WHERE z_adresy LIKE '%r6762-%'; DELETE FROM ka_api_tokeny WHERE nazev = 'r6762'; DELETE FROM ka_uzivatele WHERE user = 'r6762-admin'" > /dev/null
features --exact "$R6762_EXT"
