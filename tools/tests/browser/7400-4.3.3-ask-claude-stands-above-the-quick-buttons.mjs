// 4.3.3: "Ask Claude" is always the first block of the dashboard. Where the quick buttons have room beside the title they
// stay there; where they would stand on a line of their own they come after the box – also for the keyboard and a reader.
export default async (t) => {
  const { page, step, visit, sql, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const seen = () => page.evaluate(() => {
    const shown = (el) => el.checkVisibility();
    const rows = [...document.querySelectorAll('main .navigace-radek')].filter((el) => el.querySelector('[href*="module=pages"]') && shown(el));
    const title = document.querySelector('main h1').getBoundingClientRect();
    const box = document.querySelector('section.ask-claude');
    const top = rows[0].getBoundingClientRect().top;
    // the order of the Tab key: the visible links, buttons and fields as they stand in the document
    const order = [...document.querySelectorAll('main :is(a[href], button, textarea, input:not([type="hidden"]))')].filter(shown);
    return {
      rows: rows.length, beside: top < title.bottom, wide: document.documentElement.scrollWidth - innerWidth,
      oneLine: new Set([...rows[0].querySelectorAll('.navigace')].map((el) => Math.round(el.getBoundingClientRect().top))).size === 1,
      columns: getComputedStyle(rows[0]).display === 'grid' ? getComputedStyle(rows[0]).gridTemplateColumns.split(' ').length : 0,
      low: [...rows[0].querySelectorAll('.navigace')].filter((el) => el.getBoundingClientRect().height < 44).length,
      above: box ? top < box.getBoundingClientRect().top : null, before: box ? order.indexOf(rows[0].querySelector('a')) < order.indexOf(box.querySelector('textarea')) : null,
    };
  });
  const admin = "(SELECT idu FROM (SELECT idu FROM ka_uzivatele WHERE user = 'admin') u)";
  const language = sql("SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'").trim();
  const firstUsed = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'claude_first_used'").trim();
  const connections = sql('SELECT COUNT(*) FROM ka_api_tokeny').trim();

  await step('4.3.3 dashboard: the quick buttons stand beside the title or below Ask Claude, never above it – in every language, for the keyboard too', async () => {
    try {
      sql(`INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren, pouzit) VALUES (${admin}, 'b7400', 'full', 'all', SHA2('b7400', 256), NOW(), NOW())`);
      const beside = {};
      for (const code of ['en', 'cs', 'de', 'es']) {
        sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE user = 'admin'`);
        beside[code] = [];
        for (const width of [390, 700, 1024, 1180, 1280, 1366, 1440, 1920]) {
          await page.setViewportSize({ width, height: 900 });
          await visit('/admin.php');
          const s = await seen();
          same(`${code} ${width}: one row of buttons, nothing scrolls sideways`, [s.rows, s.wide <= 0], [1, true]);
          same(`${code} ${width}: above the box only beside the title, and the Tab key goes the same way`, [s.above, s.before], [s.beside, s.beside]);
          if (width === 390) { same(`${code} 390: two columns of buttons 44 px high`, [s.columns, s.low], [2, 0]); }
          if (s.beside) { same(`${code} ${width}: in one line`, s.oneLine, true); beside[code].push(width); }
          if (SHOTS && code === 'cs' && [390, 1440].includes(width)) {
            for (const colorScheme of ['light', 'dark']) { await page.emulateMedia({ colorScheme }); await page.screenshot({ path: `${SHOTS}/7400-dashboard-${width}-${colorScheme}.png` }); }
            await page.emulateMedia({ colorScheme: 'light' });
          }
        }
        same(`${code}: on a wide screen beside the title`, [beside[code].includes(1440), beside[code].includes(1920), beside[code].includes(390)], [true, true, false]);
      }
      if (connections === '0') {
        sql("DELETE FROM ka_api_tokeny WHERE nazev = 'b7400'");
        for (const width of [390, 1440]) {
          await page.setViewportSize({ width, height: 900 });
          await visit('/admin.php');
          const s = await seen();
          same(`${width}: without the box the buttons follow the title`, [s.rows, s.above, await page.evaluate(() => !!document.querySelector('.prehled-hlavicka .navigace-radek')?.checkVisibility())], [1, null, true]);
        }
      }
    } finally {
      sql(`DELETE FROM ka_api_tokeny WHERE nazev = 'b7400'; UPDATE ka_uzivatele SET jazyk = '${language}' WHERE user = 'admin'`);
      if (firstUsed === '') { sql("DELETE FROM ka_nastaveni WHERE promenna = 'claude_first_used'"); }
      await page.setViewportSize({ width: 1440, height: 900 });
      await visit('/admin.php');
    }
  });
};
