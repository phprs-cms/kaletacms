// Kaleta browser steps 7200: 4.2 – the dashboard of a weekly visit on a phone and with the keyboard.
export default async (t) => {
  const { page, step, visit, sql } = t;

  await step('4.2 dashboard: at 390 px the rows of the list, the quick buttons and the short links are 44 px high, nothing scrolls sideways; Tab goes through the list to the enquiries', async () => {
    sql(`INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES (NOW() - INTERVAL 73 HOUR, 'T7200', 't7200@example.com', '[["Name","Maximilian Oberhauser-Schwarzenberger T7200"],["Message","${'A long message that needs more than two lines on a phone. '.repeat(6)}"]]', 0);
      INSERT INTO ka_nenalezeno (cesta, pocet, naposledy) VALUES ('t7200-old', 9, NOW()) ON DUPLICATE KEY UPDATE pocet = 9, ignorovano = NULL, naposledy = NOW()`);
    try {
      for (const colorScheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme });
        await page.setViewportSize({ width: 390, height: 844 });
        await visit('/admin.php');
        const seen = await page.evaluate(() => ({
          wide: document.documentElement.scrollWidth - innerWidth,
          low: [...document.querySelectorAll('.pozornost-radek, .prehled-rychle .navigace, .prehled-odkazy li')].filter((el) => el.getBoundingClientRect().height < 44).length,
          rows: document.querySelectorAll('.pozornost-radek').length,
          message: (() => { const el = document.querySelector('.prehled-odkazy li a'); return el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight); })(), // 4.5.0: one line
        }));
        if (seen.wide > 0 || seen.low > 0 || seen.rows < 2 || seen.message > 1.2) { throw new Error(`${colorScheme}: ${JSON.stringify(seen)}`); }
      }
      await page.locator('[data-kind="not_found"] a').focus();
      await page.keyboard.press('Tab');
      if ((await page.evaluate(() => document.activeElement.textContent.trim())) !== 'Ignore all') { throw new Error('Tab from the row does not reach its button'); }
      await page.keyboard.press('Enter');
      await page.waitForFunction(() => document.querySelector('.pozornost') && !document.querySelector('[data-kind="not_found"]'));
    } finally {
      sql("DELETE FROM ka_poptavky WHERE formular = 'T7200'; DELETE FROM ka_nenalezeno WHERE cesta = 't7200-old'");
      await page.emulateMedia({ colorScheme: 'light' });
      await page.setViewportSize({ width: 1440, height: 900 });
    }
  });
};
