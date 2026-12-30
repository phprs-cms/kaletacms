// 4.7.0: the change log in words – the row of Claude's tool opens in the row of what it changed, a link leads to the record
// and to its versions (a text history is opened, the builder shows its Versions), nothing scrolls sideways and axe finds
// nothing, light and dark, from 1440 to 320 px. Names, links and counts for sure are in smoke 7790.
export default async (t) => {
  const { BASE, SHOTS, browser, context, watch, sql, step, axeViolations } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const add = (query) => Number(sql(`SET NAMES utf8mb4; ${query}; SELECT LAST_INSERT_ID()`).trim());
  const admin = Number(sql("SELECT idu FROM ka_uzivatele WHERE user = 'admin'").trim()), language = sql("SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'").trim();
  const speak = (code) => sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE idu = ${admin}`);
  const shoot = (p, name) => (SHOTS ? p.screenshot({ path: `${SHOTS}/d-${name}.png` }) : null);
  const build = JSON.stringify({ v: 1, deti: [{ id: 's7790', typ: 'sekce', znacka: 'section', deti: [{ id: 'n7790', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Kitchens 7790' } }] }] });
  let page, news, ctx, p;
  const log = (seconds, via, area, action, detail, reason = '', who = 'Eva Horova') => sql(`SET NAMES utf8mb4; INSERT INTO ka_protokol (cas, kdo, jmeno, via, modul, akce, popis, duvod) VALUES (NOW() + INTERVAL ${seconds} SECOND, ${admin}, '${who}', '${via}', '${area}', '${action}', '${detail}', '${reason}')`);

  await step('4.7.0: a log with changes of people and of Claude', async () => {
    speak('en');
    page = add(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno, zmenil, stavba) VALUES ('d7790-kitchens', 'Kitchens made to measure', '', 1, 0, NOW(), ${admin}, '${build}')`);
    news = add(`INSERT INTO ka_novinky (seo_link, titulek, uvod, text, datum, visible, autor, tema) SELECT 'd7790-news', 'Open day in the workshop', '', '<p>x</p>', NOW(), 1, ${admin}, MIN(idt) FROM ka_kategorie`);
    sql(`INSERT INTO ka_stavba_revize (ids, datum, kdo, stavba) VALUES (${page}, NOW() - INTERVAL 1 DAY, ${admin}, '${build}')`);
    sql(`INSERT INTO ka_novinky_revize (idc, datum, kdo, titulek, uvod, text) VALUES (${news}, NOW() - INTERVAL 1 DAY, ${admin}, 'Open day', '', '<p>y</p>')`);
    log(0, '', 'prihlaseni', 'login', 'admin');
    log(5, '', 'collections', 'bulk shown', '3 – References');
    log(10, '', 'news', 'save', `#${news} Open day in the workshop`);
    log(20, 'Claude on the web', 'claude', 'save_hours_exception', '');
    log(21, 'Claude on the web', 'settings', 'hours_exception', '2026-12-24–2026-12-26');
    log(30, 'Claude on the web', 'claude', 'edit_build', String(page), 'The owner asked for a shorter text and the new photographs from the workshop');
    log(31, 'Claude on the web', 'pages', 'draft edited', `#${page} Kitchens made to measure`);
    log(40, 'Claude on the web', 'claude', 'publish_build', String(page));
    sql(`INSERT INTO ka_agent_sessions (connection, started_at, last_at) VALUES ('Claude on the web', NOW() - INTERVAL 1 HOUR, NOW())`);
    for (const tool of ['edit_build', 'save_hours_exception', 'update_request', 'save_collection_items']) { sql(`INSERT INTO ka_agent_journal (session_id, tool, tbl, created_at) SELECT MAX(id), '${tool}', 'stranky', NOW() FROM ka_agent_sessions`); }
    ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 900 }, locale: 'en-GB', bypassCSP: true }); // only so axe can be injected
    p = await ctx.newPage(); watch(p);
  });

  try {
    const list = (query = '') => p.goto(`${BASE}/admin.php?module=changelog${query}`, { waitUntil: 'networkidle' });
    await step('4.7.0: one change by Claude is one row; its technical entry opens with the keyboard', async () => {
      await list();
      const row = p.locator('table.vypis tbody tr', { hasText: 'draft edited' }).filter({ hasText: 'Kitchens made to measure' });
      same('rows of the change', await row.count(), 1);
      same('no code on the screen', await p.locator('table.vypis tbody td:nth-child(3), table.vypis tbody td:nth-child(4)').evaluateAll((c) => c.map((x) => x.textContent).filter((x) => x.includes('_'))), []);
      same('the reason stands in the row', (await row.innerText()).includes('The owner asked'), true);
      same('a bare number of a tool has the name of its record', await p.locator('tbody tr', { hasText: 'layout published' }).filter({ hasText: 'Kitchens made to measure' }).locator('td.zaznam-detail bdi a').innerText(), `#${page} Kitchens made to measure`);
      const code = row.locator('.zaznam-dvojce code');
      same('closed at first', await code.isVisible(), false);
      await row.locator('.zaznam-dvojce summary').focus();
      await p.keyboard.press('Enter');
      same('opened', [await code.isVisible(), await code.innerText()], [true, 'edit_build']);
    });
    await step('4.7.0: a row leads to the news item, its versions are open there; those of a page open in the builder', async () => {
      await list();
      await p.locator('tbody tr', { hasText: 'Open day in the workshop' }).locator('a.zaznam-verze').click();
      await p.waitForSelector('#versions', { state: 'visible' });
      same('the news item', new URL(p.url()).searchParams.get('id'), String(news));
      await list();
      await p.locator('tbody tr', { hasText: 'draft edited' }).filter({ hasText: 'Kitchens made to measure' }).locator('td.zaznam-detail bdi a').first().click();
      await p.waitForSelector('input[name="titulek"]');
      same('the page', new URL(p.url()).searchParams.get('id'), String(page));
      await list();
      await p.locator('tbody tr', { hasText: 'draft edited' }).filter({ hasText: 'Kitchens made to measure' }).locator('a.zaznam-verze').click();
      await p.waitForSelector('dialog.st-verze[open] .st-verze-publikovane li');
      same('the address is clean again', new URL(p.url()).hash, '');
    });
    await step('4.7.0: the log and the sessions, light and dark, 1440 to 320 px', async () => {
      const wrong = [];
      for (const [lang, query, name] of [['en', '', 'log'], ['en', '&action=sessions', 'sessions'], ['cs', '', 'log-cs'], ['de', '', 'log-de']]) {
        speak(lang);
        for (const colorScheme of ['light', 'dark']) {
          await p.emulateMedia({ colorScheme });
          for (const width of [1440, 1024, 800, 390, 320]) {
            await p.setViewportSize({ width, height: width < 700 ? 844 : 900 });
            await list(query);
            for (const s of await p.locator('.zaznam-dvojce').all()) { await s.evaluate((d) => { d.open = true; }); }
            const over = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            if (over > 0) { wrong.push(`${name} ${width}: ${over} px sideways`); }
            const cut = await p.locator('.tab-obal').evaluateAll((all) => Math.max(0, ...all.map((x) => x.scrollWidth - x.clientWidth)));
            if (cut > 0 && query === '') { wrong.push(`${name} ${width}: the table is ${cut} px wider than its place`); }
            const low = await p.locator('.zaznam-detail a, .zaznam-dvojce > summary').evaluateAll((all, least) => all.filter((x) => x.getBoundingClientRect().height < least).length, width < 640 ? 44 : 24);
            if (low) { wrong.push(`${name} ${width}: ${low} low targets`); }
            const found = await axeViolations(p, `${name} ${width} ${colorScheme}`);
            if (found?.length) { wrong.push(...found); }
            await shoot(p, `${name}-${width}-${colorScheme}`);
          }
        }
      }
      same('the screens', wrong, []);
    });
  } finally {
    speak(language);
    sql(`DELETE FROM ka_protokol WHERE jmeno = 'Eva Horova'; DELETE FROM ka_stavba_revize WHERE ids = ${page}; DELETE FROM ka_novinky_revize WHERE idc = ${news}; DELETE FROM ka_stranky WHERE ids = ${page}; DELETE FROM ka_novinky WHERE idc = ${news}; DELETE FROM ka_agent_sessions WHERE connection = 'Claude on the web'`);
    await ctx?.close();
  }
};
