echo "== 4.7.0: an interview is in person or online; the time of day is 24-hour everywhere in the administration"
S7800_EXT=$(sq "SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'extensions'"); features +applications +novinky +customers +bookings +preorders +newsletter +claude
S7800_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PASSWORD"); S7800_NOW=$(site_time); S7800_DAY=$(site_time '+9 days' 'Y-m-d')
sq "DROP TABLE IF EXISTS ka_s7800_set; CREATE TABLE ka_s7800_set AS SELECT * FROM ka_nastaveni WHERE promenna LIKE 'company_%' OR promenna LIKE 'preorder_%' OR promenna IN ('mail_mode', 'smtp_host', 'tasks_last_run');
  REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_street', 'Mill Lane 4'), ('company_city', 'Brno'), ('company_postcode', '602 00'), ('preorder_cutoff_time', '18:00'), ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('tasks_last_run', UNIX_TIMESTAMP());
  INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno, blokovat, notify_email) VALUES ('s7800-admin', '$S7800_HASH', 'S7800', '', 'en', 2, '$S7800_NOW', '$S7800_NOW', 0, 'off')" > /dev/null
S7800_ME=$(sq "SELECT idu FROM ka_uzivatele WHERE user = 's7800-admin'"); S7800_JAR="$WORK/s7800.jar"; login_to s7800-admin "$S7800_JAR"
S7800_A=$(sq "INSERT INTO ka_applications (received_at, job_title, name, email, data, status, status_at, last_activity_at) VALUES ('$S7800_NOW', 'Welder S7800', 'Dana Example', 'dana-s7800@example.com', '[]', 'reviewed', '$S7800_NOW', '$S7800_NOW'); SELECT LAST_INSERT_ID()")
s7800_get() { curl -s -b "$S7800_JAR" -c "$S7800_JAR" -o "$WORK/response" -w '%{http_code}' "$B/admin.php?$1"; }
# s7800_post <query> <fields…>: the token of the page last fetched, the redirect followed; the page it leads to is in $WORK/response
s7800_post() { local query="$1"; shift; jar_post "$S7800_JAR" "$query" -d "_csrf=$(csrf)" "$@"; }
# s7800_value <name>…: the values of the page's fields as a browser would send them
s7800_value() { php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . file_get_contents($argv[1])); $x = new DOMXPath($d); $out = [];
    foreach (array_slice($argv, 2) as $name) { $v = "-";
      foreach ($x->query("//*[@name=\"" . $name . "\"]") as $e) { if (in_array($e->getAttribute("type"), ["checkbox", "radio"], true) && !$e->hasAttribute("checked")) { continue; }
        $v = $e->nodeName === "select" ? (string) $x->evaluate("string((.//option[@selected]/@value)[last()])", $e) : ($e->nodeName === "textarea" ? $e->textContent : $e->getAttribute("value")); break; }
      $out[] = $v; }
    echo implode(";", $out);' -- "$WORK/response" "$@"; }
s7800_stored() { sq "SELECT CONCAT_WS('|', DATE_FORMAT(starts_at, '%H:%i'), place, video_url) FROM ka_interviews WHERE application_id = $S7800_A ORDER BY id DESC LIMIT 1"; }
S7800_FORM="module=applications&action=interview&application=$S7800_A"; S7800_SAVE="module=applications&action=interview_save"

# ---------- the type ----------
s7800_get "$S7800_FORM" > /dev/null
expect "4.7.0 type: a new interview is in person at the address from Business details; two types, no third one; no native time picker" \
  "$(s7800_value where place video_url)|$(grep -c 'type="radio" name="where"' "$WORK/response")|$(grep -c 'type="time"\|datetime-local' "$WORK/response" || true)" "in_person;Mill Lane 4, 602 00 Brno;|2|0"
s7800_post "$S7800_SAVE" -d "application=$S7800_A" -d "date=$S7800_DAY" -d time=14.30 -d minutes=45 -d where=online --data-urlencode 'place=Mill Lane 4' -d video_url= -d "people[]=$S7800_ME"
expect "4.7.0 type: online without a link is refused with the reason, the form as it was written, nothing stored" \
  "$(response_has_text 'Fill in the link of the call.')|$(s7800_value where place video_url date time minutes)|$(s7800_stored)" "1|online;Mill Lane 4;;$S7800_DAY;14.30;45|"
s7800_post "$S7800_SAVE" -d "application=$S7800_A" -d "date=$S7800_DAY" -d time=14:30 -d minutes=60 -d where=in_person -d 'place= ' -d video_url=https://meet.example.com/typed -d "people[]=$S7800_ME"
expect "4.7.0 type: in person without an address is refused; the link typed before is still there" "$(response_has_text 'Fill in the address where you will meet.')|$(s7800_value where video_url)|$(s7800_stored)" "1|in_person;https://meet.example.com/typed|"
s7800_post "$S7800_SAVE" -d "application=$S7800_A" -d "date=$S7800_DAY" -d time=1430 -d minutes=60 -d where=online --data-urlencode 'place=Mill Lane 4' -d video_url=https://meet.example.com/s7800 -d "people[]=$S7800_ME"
S7800_I=$(sq "SELECT MAX(id) FROM ka_interviews WHERE application_id = $S7800_A")
expect "4.7.0 type: online – only the link is stored, 1430 is 14:30; the e-mail screen says Online with the link to open and no address" \
  "$(s7800_stored)|$(grep -c '>Online meeting</span> · <a href="https://meet.example.com/s7800"' "$WORK/response")|$(grep -c 'Mill Lane\|Place:' "$WORK/response" || true)|$(grep -c ': https://meet.example.com/s7800' "$WORK/response")" "14:30||https://meet.example.com/s7800|1|0|1"
s7800_get "module=applications&action=interview_ics&id=$S7800_I" > /dev/null
expect "4.7.0 type: the calendar file has the link as the place" "$(tr -d '\r' < "$WORK/response" | grep -c '^LOCATION:https://meet.example.com/s7800$')" "1"
for S7800_WHERE in "module=applications&action=detail&id=$S7800_A" "module=applications&action=interviews&date=$S7800_DAY" "module=my_work"; do
  s7800_get "$S7800_WHERE" > /dev/null
  expect "4.7.0 type: said in words with the link – ${S7800_WHERE%%&date*}" "$(grep -c 'data-interview-type="online">Online meeting</span> · <a href="https://meet.example.com/s7800"' "$WORK/response")" "1"
done
s7800_seq() { sq "SELECT sequence FROM ka_interviews WHERE id = $S7800_I"; }
s7800_get "module=applications&action=interview&id=$S7800_I" > /dev/null
expect "4.7.0 type: the change form knows it is online and has the company's address ready" "$(s7800_value where place video_url time)" "online;Mill Lane 4, 602 00 Brno;https://meet.example.com/s7800;14:30"
s7800_post "$S7800_SAVE" -d "id=$S7800_I" -d "sequence=$(s7800_seq)" -d "application=$S7800_A" -d "date=$S7800_DAY" -d time=9 -d minutes=60 -d where=in_person --data-urlencode 'place=Mill Lane 4' -d video_url=https://meet.example.com/s7800 -d "people[]=$S7800_ME"
expect "4.7.0 type: … changed to in person: the link is gone, 9 is 09:00" "$(s7800_stored)|$(response_has_text '>In person</span> · <bdi>Mill Lane 4</bdi>')" "09:00|Mill Lane 4||1"
# a place and a link: stored before 4.7.0 or by Claude – nothing is lost silently
s7800_get "module=applications&action=interview&id=$S7800_I" > /dev/null
s7800_post "$S7800_SAVE" -d "id=$S7800_I" -d "sequence=$(s7800_seq)" -d "application=$S7800_A" -d "date=$S7800_DAY" -d time=09:10 -d minutes=60 --data-urlencode 'place=Mill Lane 4' -d video_url=https://meet.example.com/both -d "people[]=$S7800_ME"
expect "4.7.0 type: a request without the type stores both, as before" "$(s7800_stored)" "09:10|Mill Lane 4|https://meet.example.com/both"
s7800_get "module=applications&action=interview&id=$S7800_I" > /dev/null
expect "4.7.0 type: only such an interview offers the third type, chosen; its time 09:10 stays exactly" "$(s7800_value where place video_url time)|$(grep -c 'type="radio" name="where"' "$WORK/response")" "both;Mill Lane 4;https://meet.example.com/both;09:10|3"
s7800_post "$S7800_SAVE" -d "id=$S7800_I" -d "sequence=$(s7800_seq)" -d "application=$S7800_A" -d "date=$S7800_DAY" -d time=09:10 -d minutes=45 -d where=both --data-urlencode 'place=Mill Lane 4' -d video_url=https://meet.example.com/both -d "people[]=$S7800_ME"
expect "4.7.0 type: … saved, it keeps both and shows both" "$(s7800_stored)|$(grep -c '>In person</span> · <bdi>Mill Lane 4</bdi> · <a href="https://meet.example.com/both"' "$WORK/response")" "09:10|Mill Lane 4|https://meet.example.com/both|1"
for S7800_BAD in 25:00 abc '2 pm'; do
  s7800_get "module=applications&action=interview&id=$S7800_I" > /dev/null
  s7800_post "$S7800_SAVE" -d "id=$S7800_I" -d "sequence=$(s7800_seq)" -d "application=$S7800_A" -d "date=$S7800_DAY" --data-urlencode "time=$S7800_BAD" -d minutes=60 -d where=in_person -d place=Typed-S7800 -d video_url= -d "people[]=$S7800_ME"
  expect "4.7.0 time: “$S7800_BAD” is refused at the form, what was typed stays, the interview does not change" "$(response_has_text "The time “$S7800_BAD” is not understood – write it like 14:30.")|$(s7800_value time place)|$(s7800_stored)" "1|$S7800_BAD;Typed-S7800|09:10|Mill Lane 4|https://meet.example.com/both"
done

# ---------- the time in the other forms ----------
s7800_get "module=my_work" > /dev/null; s7800_post "module=my_work&action=task" -d title=Task-S7800 -d "due_date=$S7800_DAY" -d due_time=8.15 -d "assignee_id=$S7800_ME" -d remind=1h
expect "4.7.0 time: a task due at 8.15" "$(sq "SELECT due_at FROM ka_tasks WHERE title = 'Task-S7800'")" "$S7800_DAY 08:15:00"
s7800_post "module=my_work&action=task" -d title=Bad-S7800 -d "due_date=$S7800_DAY" -d due_time=99 -d "assignee_id=$S7800_ME" -d remind=1d
expect "4.7.0 time: a task with a time that is none – refused, the whole form comes back" "$(sq "SELECT COUNT(*) FROM ka_tasks WHERE title = 'Bad-S7800'")|$(response_has_text 'The time “99” is not understood')|$(php -r '$d = new DOMDocument(); @$d->loadHTML("<?xml encoding=\"utf-8\"?>" . file_get_contents($argv[1])); $x = new DOMXPath($d); $f = "//form[@data-task-add]";
  echo $x->evaluate("string($f//input[@name=\"title\"]/@value)"), ";", $x->evaluate("string($f//input[@name=\"due_date\"]/@value)"), ";", $x->evaluate("string($f//input[@name=\"due_time\"]/@value)"), ";", $x->evaluate("string($f//select[@name=\"remind\"]/option[@selected]/@value)");' -- "$WORK/response")" "0|1|Bad-S7800;$S7800_DAY;99;1d"
s7800_get "module=schedules&action=edit" > /dev/null; s7800_post "module=schedules&action=save" -d id=0 -d name=Run-S7800 -d task=custom -d text=Text-S7800 -d cadence=monthly -d weekday=1 -d monthday=14 -d time=24:30 -d active=0
expect "4.7.0 time: a scheduled run with a wrong time comes back as it was written" "$(sq "SELECT COUNT(*) FROM ka_agent_schedules WHERE name = 'Run-S7800'")|$(s7800_value name task text cadence monthday time active)" "0|Run-S7800;custom;Text-S7800;monthly;14;24:30;-"
s7800_post "module=schedules&action=save" -d id=0 -d name=Run-S7800 -d task=custom -d text=Text-S7800 -d cadence=daily -d weekday=1 -d monthday=1 -d time=645 -d active=0
expect "4.7.0 time: … and 645 is 06:45" "$(sq "SELECT time FROM ka_agent_schedules WHERE name = 'Run-S7800'")" "06:45"
s7800_get "module=preorders" > /dev/null; s7800_post "module=preorders&action=settings" -d preorder_cutoff_time=31:00 -d preorder_capacity=77 -d 'preorder_payments[]=cash'
expect "4.7.0 time: the pre-order deadline 31:00 changes nothing (it used to become 23:59)" "$(setting_stored preorder_cutoff_time)|$(response_has_text 'The time “31:00” is not understood')|$(s7800_value preorder_cutoff_time preorder_capacity)" "18:00|1|31:00;77"
s7800_get "module=bookings&action=new" > /dev/null; s7800_post "module=bookings&action=create" -d sluzba=0 -d osoba=0 -d "den=$S7800_DAY" -d cas=1x -d jmeno=Booked-S7800
expect "4.7.0 time: a refused booking keeps the typed time" "$(s7800_value den cas jmeno)" "$S7800_DAY;1x;Booked-S7800"

# ---------- a date with a time: two fields, and the single field of before ----------
S7800_CAT=$(sq "SELECT MIN(idt) FROM ka_kategorie")
s7800_news() { s7800_get "module=news&action=new" > /dev/null; s7800_post "module=news&action=save" -d idc=0 --data-urlencode "titulek=$1" -d "tema=$S7800_CAT" -d "autor=$S7800_ME" -d stav=koncept -d 'uvod=<p>x</p>' -d 'text=<p>x</p>' "${@:2}"; }
s7800_news News-S7800-a -d "datum=$S7800_DAY" -d datum_time=9.05; s7800_news News-S7800-b -d "datum=${S7800_DAY}T16:20"
expect "4.7.0 date and time: a news item from the two fields, and from the single field of a request before 4.7.0" "$(sq "SELECT GROUP_CONCAT(datum ORDER BY titulek) FROM ka_novinky WHERE titulek LIKE 'News-S7800-%'")" "$S7800_DAY 09:05:00,$S7800_DAY 16:20:00"
s7800_news News-S7800-c -d "datum=$S7800_DAY" -d datum_time=7:7
expect "4.7.0 date and time: a wrong time refuses the news item – never published now instead; both fields as typed" "$(sq "SELECT COUNT(*) FROM ka_novinky WHERE titulek = 'News-S7800-c'")|$(grep -c 'chyba-pole" role="alert">The time “7:7” is not understood' "$WORK/response")|$(s7800_value titulek datum datum_time)" "0|1|News-S7800-c;$S7800_DAY;7:7"
s7800_news News-S7800-c -d "datum=$S7800_DAY" -d datum_time=
expect "4.7.0 date and time: a date without a time asks for it" "$(sq "SELECT COUNT(*) FROM ka_novinky WHERE titulek = 'News-S7800-c'")|$(response_has_text 'Fill in the time as well, not only the date.')" "0|1"
s7800_page() { s7800_get "module=pages&action=new" > /dev/null; s7800_post "module=pages&action=save" -d ids=0 --data-urlencode "titulek=$1" -d 'text=<p>x</p>' "${@:2}"; }
s7800_page Page-S7800 -d "zverejnit_od=$S7800_DAY" -d zverejnit_od_time=0730
expect "4.7.0 date and time: a hidden page published at 0730" "$(sq "SELECT CONCAT(zobrazit, '|', zverejnit_od) FROM ka_stranky WHERE titulek = 'Page-S7800'")" "0|$S7800_DAY 07:30:00"
s7800_page Page-S7800-bad -d zverejnit_od= -d zverejnit_od_time=8:00
expect "4.7.0 date and time: a time without a date is refused, both fields as typed" "$(sq "SELECT COUNT(*) FROM ka_stranky WHERE titulek = 'Page-S7800-bad'")|$(grep -c 'chyba-pole" role="alert">Fill in the date as well, not only the time.' "$WORK/response")|$(s7800_value zverejnit_od zverejnit_od_time)" "0|1|;08:00"
S7800_K=$(sq "INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('S7800', 's7800', '[{\"klic\":\"at\",\"popisek\":\"Starts\",\"typ\":\"termin\"},{\"klic\":\"end\",\"popisek\":\"Ends\",\"typ\":\"termin\"}]', 0); SELECT LAST_INSERT_ID()")
s7800_item() { s7800_get "module=collections&action=item&id=$S7800_K" > /dev/null; s7800_post "module=collections&action=save_item" -d "idk=$S7800_K" -d idp=0 -d "nazev=$1" "${@:2}"; }
s7800_item Item-a -d "data[at]=$S7800_DAY" -d 'data_time[at]=1745' -d "data[end]=$S7800_DAY" -d 'data_time[end]=' -d "zverejnit_od=$S7800_DAY" -d zverejnit_od_time=6
s7800_item Item-b -d "data[at]=${S7800_DAY}T11:10" -d "data[end]=${S7800_DAY}T00:00"
expect "4.7.0 date and time: a collection item – with a time, without one (the whole day), scheduled; and the single field of before" \
  "$(sq "SELECT GROUP_CONCAT(CONCAT_WS('|', data->>'\$.at', data->>'\$.end', COALESCE(zverejnit_od, '-')) ORDER BY nazev) FROM ka_kolekce_polozky WHERE idk = $S7800_K")" "$S7800_DAY 17:45|$S7800_DAY|$S7800_DAY 06:00:00,$S7800_DAY 11:10|$S7800_DAY|-"
s7800_item Item-c -d "data[at]=$S7800_DAY" -d 'data_time[at]=99:99' -d 'data[end]=' -d 'data_time[end]='
expect "4.7.0 date and time: a wrong time refuses the item, names the field and keeps what was typed" "$(sq "SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = $S7800_K")|$(grep -c 'chyba-pole" role="alert">Starts: The time “99:99” is not understood' "$WORK/response")|$(s7800_value nazev 'data[at]' 'data_time[at]' 'data[end]' 'data_time[end]')" "2|1|Item-c;$S7800_DAY;99:99;;"
S7800_N=$(sq "INSERT INTO ka_newsletters (subject, intro, status, created) VALUES ('Letter-S7800', '', 'draft', '$S7800_NOW'); SELECT LAST_INSERT_ID()")
s7800_get "module=newsletters&action=edit&id=$S7800_N" > /dev/null; s7800_post "module=newsletters&action=send" -d "id=$S7800_N" -d when=later -d "at=$S7800_DAY" -d at_time=noon
expect "4.7.0 date and time: a newsletter is not sent at a wrong time; the choice “at” and both fields come back" "$(sq "SELECT status FROM ka_newsletters WHERE id = $S7800_N")|$(response_has_text 'The time “noon” is not understood')|$(s7800_value when at at_time)" "draft|1|later;$S7800_DAY;noon"

sq "DELETE FROM ka_newsletters WHERE id = $S7800_N; DELETE FROM ka_interview_people WHERE interview_id IN (SELECT id FROM ka_interviews WHERE application_id = $S7800_A); DELETE FROM ka_interviews WHERE application_id = $S7800_A; DELETE FROM ka_applications WHERE id = $S7800_A;
  DELETE FROM ka_tasks WHERE title LIKE '%-S7800'; DELETE FROM ka_agent_schedules WHERE name = 'Run-S7800'; DELETE FROM ka_novinky WHERE titulek LIKE 'News-S7800%'; DELETE FROM ka_stranky WHERE titulek LIKE 'Page-S7800%';
  DELETE FROM ka_kolekce_polozky WHERE idk = $S7800_K; DELETE FROM ka_kolekce WHERE idk = $S7800_K; DELETE FROM ka_nastaveni WHERE promenna LIKE 'company_%' OR promenna LIKE 'preorder_%' OR promenna IN ('mail_mode', 'smtp_host', 'tasks_last_run'); INSERT INTO ka_nastaveni SELECT * FROM ka_s7800_set; DROP TABLE ka_s7800_set;
  DELETE FROM ka_uzivatele WHERE idu = $S7800_ME" > /dev/null
features --exact "$S7800_EXT"
