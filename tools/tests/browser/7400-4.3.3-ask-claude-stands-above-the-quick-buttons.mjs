// 4.3.3: "Ask Claude" is always the first block of the dashboard. 4.5.0: the quick buttons are written once and stand under the
// box at every width – also for the keyboard and a reader; without the box they lead.
export default async (t) => {
  const { page, step, visit, sql } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const seen = () => page.evaluate(() => {
    const rows = [...document.querySelectorAll('main .navigace-radek')].filter((el) => el.querySelector('[href*="module=pages"]'));
    const box = document.querySelector('section.ask-claude');
    // the order of the Tab key: the visible links, buttons and fields as they stand in the document
    const order = [...document.querySelectorAll('.prehled :is(a[href], button, textarea, input:not([type="hidden"]))')].filter((el) => el.checkVisibility());
    return {
      rows: rows.length, wide: document.documentElement.scrollWidth - innerWidth,
      columns: getComputedStyle(rows[0]).display === 'grid' ? getComputedStyle(rows[0]).gridTemplateColumns.split(' ').length : 0,
      low: [...rows[0].querySelectorAll('.navigace')].filter((el) => el.getBoundingClientRect().height < 44).length,
      below: box ? rows[0].getBoundingClientRect().top >= box.getBoundingClientRect().bottom : null,
      first: order[0] === (box ? box.querySelector('textarea') : rows[0].querySelector('a')), after: box ? order.indexOf(rows[0].querySelector('a')) > order.indexOf(box.querySelector('textarea')) : null,
    };
  });
  const admin = "(SELECT idu FROM (SELECT idu FROM ka_uzivatele WHERE user = 'admin') u)";
  const language = sql("SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'").trim();
  const firstUsed = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'claude_first_used'").trim();
  const connections = sql('SELECT COUNT(*) FROM ka_api_tokeny').trim();

  await step('4.3.3, 4.5.0 dashboard: one copy of the quick buttons, always below Ask Claude – in every language, for the keyboard too', async () => {
    try {
      sql(`INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren, pouzit) VALUES (${admin}, 'b7400', 'full', 'all', SHA2('b7400', 256), NOW(), NOW())`);
      for (const code of ['en', 'cs', 'de', 'es']) {
        sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE user = 'admin'`);
        for (const width of [390, 700, 1024, 1280, 1920]) {
          await page.setViewportSize({ width, height: 900 });
          await visit('/admin.php');
          const s = await seen();
          same(`${code} ${width}: one row of buttons, nothing scrolls sideways`, [s.rows, s.wide <= 0], [1, true]);
          same(`${code} ${width}: the box is first and the buttons follow it, the Tab key goes the same way`, [s.below, s.first, s.after], [true, true, true]);
          if (width === 390) { same(`${code} 390: two columns of buttons 44 px high`, [s.columns, s.low], [2, 0]); }
        }
      }
      if (connections === '0') {
        sql("DELETE FROM ka_api_tokeny WHERE nazev = 'b7400'");
        for (const width of [390, 1440]) {
          await page.setViewportSize({ width, height: 900 });
          await visit('/admin.php');
          const s = await seen();
          same(`${width}: without the box the buttons lead`, [s.rows, s.below, s.first], [1, null, true]);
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
