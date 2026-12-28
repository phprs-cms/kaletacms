// Kaleta browser steps 7630: 4.5.0 – the dashboard as one column: Ask Claude, the quick buttons, one list of what waits, a line
// about visits, short links. Five windows, light and dark, three languages, three accounts, long names, a new and a calm site.
export default async (t) => {
  const { browser, sql, step, watch, axeViolations, execFileSync, BASE, PASSWORD, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const SIZES = [[1440, 900], [1100, 800], [390, 844], [320, 640], [720, 450]]; // 720×450 = 1440×900 at 200 % zoom
  const NAME = 'Maximiliana Oberhauser-Schwarzenbergerova';
  const LONG = 'Replace the photographs of the workshop on the About us page and shorten the paragraph about our history, Donaudampfschifffahrtsgesellschaft';
  const settings = "'site_name', 'claude_first_used', 'claude_connect_hidden', 'first_steps_hidden', 'office_steps_hidden', 'stats_confirmed_since'";
  let admin; let p;
  const signIn = async (user) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-GB', bypassCSP: true }); // only so axe can be injected
    const tab = await context.newPage(); watch(tab);
    await tab.goto(BASE + '/admin.php', { waitUntil: 'networkidle' });
    await tab.fill('#user', user); await tab.fill('#password', PASSWORD);
    await Promise.all([tab.waitForNavigation({ waitUntil: 'networkidle' }), tab.locator('#password').press('Enter')]);
    return tab;
  };
  const open = (tab) => tab.goto(BASE + '/admin.php', { waitUntil: 'networkidle' });
  // the blocks of the column in their order, and what is wrong with the layout
  const blocks = (tab) => tab.evaluate(() => [...document.querySelectorAll('.prehled > *')].map((el) => el.id === 'pripojit-claude' ? 'connect' : el.classList[0] === 'navigace-radek' ? 'quick' : el.classList[0] || 'calm').join(' '));
  const faults = (tab) => tab.evaluate(() => {
    const out = [], column = document.querySelector('.prehled').getBoundingClientRect();
    if (document.documentElement.scrollWidth > innerWidth) { out.push(`scrolls ${document.documentElement.scrollWidth - innerWidth} px sideways`); }
    if (column.width > 700) { out.push(`the column is ${column.width} px wide`); }
    if (document.querySelectorAll('h1').length !== 1) { out.push(`${document.querySelectorAll('h1').length} h1`); }
    for (const el of document.querySelectorAll('.prehled *')) {
      const r = el.getBoundingClientRect();
      if (el.checkVisibility() && r.width > 1 && !el.closest('.navod-skryte, .prehled-odkazy li') && (r.right > column.right + 1 || r.left < column.left - 1)) { out.push(`${el.tagName}.${el.className} “${el.textContent.trim().slice(0, 60)}” runs out of the column`); break; }
    }
    for (const el of document.querySelectorAll('.prehled-odkazy li')) { if (el.querySelector('a').getClientRects().length !== 1 || el.scrollWidth > el.clientWidth) { out.push('a short link takes more than one line'); break; } }
    return out;
  });
  const shot = async (tab, name) => { if (SHOTS) { await tab.screenshot({ path: `${SHOTS}/b-${name}.png`, fullPage: true }); } };

  await step('4.5.0 dashboard: preparing a busy site', async () => {
    admin = sql("SELECT idu FROM ka_uzivatele WHERE user = 'admin'").trim();
    const hash = execFileSync('php', ['-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', '--', PASSWORD], { encoding: 'utf8' });
    const person = (user, name, level, sections) => sql(`INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, potvrzeno) VALUES ('${user}', '${hash}', '${name}', '${user}@example.com', 'en', ${level}, NOW());
      INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT LAST_INSERT_ID(), m.i FROM (${sections.map((s) => `SELECT '${s}' AS i`).join(' UNION ')}) m`);
    sql(`DROP TABLE IF EXISTS ka_b7630_s, ka_b7630_e, ka_b7630_r, ka_b7630_p, ka_b7630_t, ka_b7630_v, ka_b7630_n, ka_b7630_i, ka_b7630_404, ka_b7630_b;
      CREATE TABLE ka_b7630_s AS SELECT * FROM ka_nastaveni WHERE promenna IN (${settings}); CREATE TABLE ka_b7630_t AS SELECT * FROM ka_api_tokeny; CREATE TABLE ka_b7630_v AS SELECT * FROM ka_stat_dny;
      CREATE TABLE ka_b7630_e AS SELECT idp, kategorie FROM ka_poptavky; CREATE TABLE ka_b7630_r AS SELECT id, status, author_id FROM ka_requests; CREATE TABLE ka_b7630_p AS SELECT ids, stavba_koncept, zobrazit FROM ka_stranky;
      CREATE TABLE ka_b7630_n AS SELECT idc, smazano FROM ka_novinky; CREATE TABLE ka_b7630_i AS SELECT idp, smazano FROM ka_kolekce_polozky; CREATE TABLE ka_b7630_404 AS SELECT * FROM ka_nenalezeno;
      CREATE TABLE ka_b7630_b AS SELECT id, status FROM ka_bookings;
      DELETE FROM ka_nastaveni WHERE promenna IN (${settings}); INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('site_name', 'Harbour Bakery');
      DELETE FROM ka_api_tokeny; DELETE FROM ka_stat_dny; UPDATE ka_poptavky SET kategorie = 'spam'; UPDATE ka_requests SET status = 'declined', author_id = 0; UPDATE ka_stranky SET stavba_koncept = NULL;
      UPDATE ka_novinky SET smazano = NOW() WHERE visible = 0; UPDATE ka_kolekce_polozky SET smazano = NOW() WHERE zobrazit = 0; DELETE FROM ka_nenalezeno; UPDATE ka_bookings SET status = 'cancelled' WHERE status = 'pending'`);
    person('b7630-editor', NAME, 1, ['pages', 'news', 'enquiries', 'requests', 'business']);
    person('b7630-author', 'Tom Writer', 0, ['news']);
    p = await signIn('admin');
  });

  await step('4.5.0 dashboard: a new site – without Claude the quick buttons and First steps lead, Connect Claude is below; with it Ask Claude is first', async () => {
    await open(p);
    if (!/^quick pruvodce (pozornost|calm) .*connect/.test(await blocks(p))) { throw new Error(`a new site shows: ${await blocks(p)}`); }
    same('new site without Claude', await faults(p), []);
    await shot(p, 'new-site-without-claude-1440-light');
    sql(`INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren, pouzit) VALUES (${admin}, 'b7630', 'full', 'all', SHA2('b7630', 256), NOW(), NOW())`);
    await open(p);
    if (!/^ask-claude quick pruvodce /.test(await blocks(p))) { throw new Error(`a new site with Claude shows: ${await blocks(p)}`); }
  });

  await step('4.5.0 dashboard: a busy site fits five windows in light and dark, passes axe, and keeps eight rows open', async () => {
    const pages = sql('SELECT ids FROM ka_stranky WHERE smazano IS NULL ORDER BY ids LIMIT 2').trim().split('\n');
    const author = sql("SELECT idu FROM ka_uzivatele WHERE user = 'b7630-author'").trim(), topic = sql('SELECT COALESCE(MIN(idt), 0) FROM ka_kategorie').trim();
    const request = (title, status, sender, ago) => sql(`INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) VALUES (NOW() - INTERVAL ${ago + 60} MINUTE, NOW() - INTERVAL ${ago} MINUTE, ${admin}, '${title}', 'B7630', '${status}', ${status === 'done' ? 'NOW()' : 'NULL'});
      INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) SELECT LAST_INSERT_ID(), s.s, 'Claude', 'Done as drafts.', NOW() FROM (SELECT 'claude' AS s${sender === 'finished' ? " UNION ALL SELECT 'finished'" : ''}) s`);
    request(LONG, 'done', 'finished', 40); request('Write a news item about the Christmas opening hours', 'in_progress', 'claude', 90); request('Update the price list from the attached PDF', 'done', 'finished', 200);
    sql(`INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES
        (NOW() - INTERVAL 74 HOUR, 'B7630', 'james@example.com', '[["Name","James Whitfield"],["Message","Do you deliver to Penzance on a Saturday? We need thirty loaves and two trays of pastries."]]', 0),
        (NOW() - INTERVAL 5 HOUR, 'B7630', 'priya@example.com', '[["Name","Priya Raman"],["Message","A birthday cake for twelve, no nuts please."]]', 0),
        (NOW() - INTERVAL 50 HOUR, 'B7630', 'office@example.com', '[["Name","${NAME}"],["Message","Can we book the upstairs room for a meeting in January?"]]', 1);
      UPDATE ka_stranky SET stavba_koncept = '{"v":1,"deti":[]}', zmeneno = NOW() - INTERVAL 20 MINUTE WHERE ids IN (${pages.join(',')});
      INSERT INTO ka_novinky (titulek, seo_link, uvod, text, tema, autor, datum, visible, zmeneno) VALUES ('Sourdough course in February', 'b7630-1', '', '', ${topic}, ${author}, NOW(), 0, NOW() - INTERVAL 30 MINUTE), ('We are looking for a baker', 'b7630-2', '', '', ${topic}, ${admin}, NOW(), 0, NOW() - INTERVAL 1 DAY);
      INSERT INTO ka_nenalezeno (cesta, pocet, naposledy) VALUES ('menu-2024.pdf', 9, NOW());
      INSERT INTO ka_tasks (title, assignee_id, created_by, due_at, created_at, updated_at) VALUES ('B7630 Call the flour supplier', ${admin}, ${admin}, NOW() - INTERVAL 1 DAY, NOW(), NOW());
      INSERT INTO ka_stat_dny (den, navstevy, zobrazeni) VALUES (CURDATE() - INTERVAL 40 DAY, 50, 90), (CURDATE(), 3, 4), (CURDATE() - INTERVAL 9 DAY, 374, 900), (CURDATE() - INTERVAL 2 DAY, 412, 990)`);
    for (const [width, height] of SIZES) {
      await p.setViewportSize({ width, height });
      for (const colorScheme of ['light', 'dark']) {
        await p.emulateMedia({ colorScheme, reducedMotion: colorScheme === 'dark' ? 'reduce' : 'no-preference' });
        await open(p);
        same(`${width} ${colorScheme}`, await faults(p), []);
        if (width === 1440 || width === 390) { same(`axe ${width} ${colorScheme}`, await axeViolations(p, `dashboard ${width}`), []); await open(p); }
        if (width === 1440 || width === 390) { await shot(p, `busy-${width}-${colorScheme}`); }
      }
    }
    await p.setViewportSize({ width: 1440, height: 900 }); await p.emulateMedia({ colorScheme: 'light', reducedMotion: 'no-preference' });
    await open(p);
    if (!/^ask-claude quick pozornost prehled-navstevy prehled-odkazy/.test(await blocks(p))) { throw new Error(`the busy site shows: ${await blocks(p)}`); }
    const text = async (selector) => ((await p.locator(selector).textContent()) || '').replace(/\s+/g, ' ').trim();
    same('the visits', await text('.prehled-navstevy'), '412 visits in the last 7 days, 38 more than the 7 days before Statistics');
    const kinds = await p.locator('.pozornost [data-kind]').evaluateAll((rows) => rows.map((r) => r.dataset.kind));
    const requests = kinds.indexOf('request');
    if (kinds.filter((k) => k === 'request').length !== 3 || requests > kinds.indexOf('enquiries') || kinds.indexOf('not_found') > requests || !kinds.includes('my_work')) { throw new Error(`the rows are: ${kinds.join(' ')}`); }
    // 4.5.0: one quiet line and one fold between the box and the quick buttons
    const between = () => p.evaluate(() => Math.round(document.querySelector('.prehled-rychle').getBoundingClientRect().top - document.querySelector('.ask-claude form').getBoundingClientRect().bottom));
    if ((await between()) > 100) { throw new Error(`${await between()} px between the box and the quick buttons`); }
    same('the line says when Claude starts, without a frame', [await text('.ask-claude-kdy'), await p.locator('.ask-claude .hlaska').count()], ['Claude prepares drafts for you to check. It starts when someone asks it in the Claude app. Set up a scheduled run', 0]);
    same('the examples and the copy are one click away', [await p.locator('[data-ask-claude-copy]').isVisible(), await p.locator('.ask-claude-priklady-obal summary').click().then(() => p.locator('[data-ask-claude-copy]').isVisible())], [false, true]);
    // the button for files speaks the language of the administration, works from the keyboard and says what was chosen
    const files = p.locator('.ask-claude input[type="file"]');
    await p.locator('#ask-claude-text').focus(); await p.keyboard.press('Tab');
    same('the file button', [await text('.ask-claude-soubory'), await files.evaluate((e) => e.getBoundingClientRect().width), await p.locator('.ask-claude-soubory').evaluate((e) => getComputedStyle(e).outlineStyle)], ['Attach files', 1, 'solid']);
    await files.setInputFiles([{ name: 'price-list.pdf', mimeType: 'application/pdf', buffer: Buffer.from('x') }, { name: 'photo.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('x') }]);
    same('the chosen files', await text('.ask-claude-vybrane'), 'price-list.pdf, photo.jpg');
    await p.fill('#ask-claude-text', 'B7630 sent from the box');
    await files.setInputFiles([]);
    // 4.6.0: signed out in another tab – the text stays in the box until the person signs in again
    const cookies = await p.context().cookies(), gone = p.locator('dialog[data-signed-out-dialog][open]');
    await p.context().clearCookies();
    await p.locator('.ask-claude button[type="submit"]').click();
    await gone.waitFor(); await gone.locator('button').click();
    same('signed out: the text stays in the box', await p.inputValue('#ask-claude-text'), 'B7630 sent from the box');
    await p.context().addCookies(cookies);
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('.ask-claude button[type="submit"]').click()]);
    same('the message stands in the column, apart from the heading', await p.evaluate(() => { const m = document.querySelector('.obsah > .hlaska').getBoundingClientRect(), c = document.querySelector('.prehled').getBoundingClientRect(); return [Math.round(m.left - c.left), Math.round(m.width - c.width), c.top - m.bottom >= 24]; }), [0, 0, true]);
    await shot(p, 'sent-1440-light');
    sql("DELETE FROM ka_requests WHERE text = 'B7630 sent from the box'");
    await open(p);
    same('eight rows open', await p.locator('.pozornost > ul > li').count(), 8);
    const badge = await p.locator('.menu a[href$="module=enquiries"] .menu-pocet').textContent(); // the menu and the list say the same number
    same('new enquiries in the menu and in the list', [badge.trim(), await text('[data-kind="enquiries"] strong')], ['2', '2']);
  });

  await step('4.5.0 dashboard: the keyboard – the box first, a request opens with Enter, Show more opens the rest', async () => {
    const first = await p.evaluate(() => [...document.querySelectorAll('.prehled :is(a[href], button, textarea, summary, input:not([type="hidden"]))')].find((el) => el.checkVisibility()).id);
    same('the first control of the column', first, 'ask-claude-text');
    const more = p.locator('.pozornost summary');
    same('Show more', (await more.textContent()).trim(), `Show ${await p.locator('.pozornost details li').count()} more`);
    await more.focus(); await p.keyboard.press('Enter');
    if (!(await p.locator('.pozornost details li').last().isVisible())) { throw new Error('Enter on Show more opens nothing'); }
    await shot(p, 'busy-more-1440-light');
    await p.locator('.pozornost [data-kind="request"] a').first().focus();
    const ring = await p.evaluate(() => getComputedStyle(document.activeElement).outlineStyle);
    if (ring === 'none') { throw new Error('a focused row shows no focus'); }
    await Promise.all([p.waitForNavigation(), p.keyboard.press('Enter')]);
    if (!/module=requests&action=detail/.test(p.url())) { throw new Error(`the row leads to ${p.url()}`); }
  });

  await step('4.5.0 dashboard: Czech and German, a long name of the site, an editor with a long name and a news author', async () => {
    sql("UPDATE ka_nastaveni SET hodnota = 'Bäckerei und Konditorei Oberhauser-Schwarzenberger & Söhne, Niederösterreich' WHERE promenna = 'site_name'");
    for (const code of ['cs', 'de']) {
      sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE idu = ${admin}`);
      for (const [width, height] of SIZES) { await p.setViewportSize({ width, height }); await open(p); same(`${code} ${width}`, await faults(p), []); if (width === 390) { await shot(p, `busy-${code}-390-light`); } }
    }
    sql(`UPDATE ka_uzivatele SET jazyk = 'en' WHERE idu = ${admin}`);
    for (const [user, order, kinds] of [['b7630-editor', /^ask-claude quick pozornost prehled-odkazy$/, /^samples request request request enquiries unanswered page_drafts( draft_comments)? news_drafts$/], ['b7630-author', /^quick pozornost prehled-odkazy$/, /^news_drafts$/]]) {
      const tab = await signIn(user);
      try {
        for (const [width, height] of SIZES) { await tab.setViewportSize({ width, height }); await open(tab); same(`${user} ${width}`, await faults(tab), []); }
        const shown = await tab.locator('.pozornost [data-kind]').evaluateAll((rows) => rows.map((r) => r.dataset.kind).join(' '));
        if (!order.test(await blocks(tab)) || !kinds.test(shown)) { throw new Error(`${user} sees: ${await blocks(tab)} – ${shown}`); }
        await tab.setViewportSize({ width: 1440, height: 900 }); await open(tab); await shot(tab, `${user.slice(6)}-1440-light`);
      } finally { await tab.context().close(); }
    }
  });

  await step('4.5.0 dashboard: a calm site has the calm sentence instead of the list', async () => {
    try {
      sql(`UPDATE ka_nastaveni SET hodnota = 'Harbour Bakery' WHERE promenna = 'site_name'; DELETE FROM ka_requests WHERE text = 'B7630'; UPDATE ka_poptavky SET stav = 2 WHERE formular = 'B7630'; UPDATE ka_stranky SET stavba_koncept = NULL, zobrazit = 0 /* 4.7.0: the starter pages have sample texts, a row of their own */; DELETE FROM ka_novinky WHERE seo_link LIKE 'b7630-%';
        DELETE FROM ka_tasks WHERE title LIKE 'B7630%'; DELETE FROM ka_nenalezeno`);
      const tab = await signIn('b7630-editor');
      try {
        for (const [width, colorScheme] of [[1440, 'light'], [390, 'dark']]) {
          await tab.setViewportSize({ width, height: 900 }); await tab.emulateMedia({ colorScheme }); await open(tab);
          same(`calm ${width}`, [await blocks(tab), await faults(tab), (await tab.locator('.pozornost-klid strong').textContent()).trim()], ['ask-claude quick calm prehled-odkazy', [], 'Everything is all right.']);
          await shot(tab, `calm-${width}-${colorScheme}`);
        }
      } finally { await tab.context().close(); }
    } finally {
      await p.context().close();
      sql(`DELETE FROM ka_poptavky WHERE formular = 'B7630'; UPDATE ka_poptavky a JOIN ka_b7630_e b ON a.idp = b.idp SET a.kategorie = b.kategorie; UPDATE ka_requests a JOIN ka_b7630_r b ON a.id = b.id SET a.status = b.status, a.author_id = b.author_id; UPDATE ka_stranky a JOIN ka_b7630_p b ON a.ids = b.ids SET a.stavba_koncept = b.stavba_koncept, a.zobrazit = b.zobrazit;
        UPDATE ka_novinky a JOIN ka_b7630_n b ON a.idc = b.idc SET a.smazano = b.smazano; UPDATE ka_kolekce_polozky a JOIN ka_b7630_i b ON a.idp = b.idp SET a.smazano = b.smazano; INSERT INTO ka_nenalezeno SELECT * FROM ka_b7630_404; UPDATE ka_bookings a JOIN ka_b7630_b b ON a.id = b.id SET a.status = b.status;
        DELETE FROM ka_nastaveni WHERE promenna IN (${settings}); INSERT INTO ka_nastaveni SELECT * FROM ka_b7630_s; DELETE FROM ka_api_tokeny; INSERT INTO ka_api_tokeny SELECT * FROM ka_b7630_t; DELETE FROM ka_stat_dny; INSERT INTO ka_stat_dny SELECT * FROM ka_b7630_v;
        DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 'b7630-%'); DELETE FROM ka_uzivatele WHERE user LIKE 'b7630-%'; DROP TABLE ka_b7630_s, ka_b7630_e, ka_b7630_r, ka_b7630_p, ka_b7630_t, ka_b7630_v, ka_b7630_n, ka_b7630_i, ka_b7630_404, ka_b7630_b`);
    }
  });
};
