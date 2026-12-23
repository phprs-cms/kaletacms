// 4.3.2: a list longer than a page whose items share a number has no handles – Number the items in this order gives them
// 10, 20, 30… after a question, the order stays and both pages can be dragged; a typed number that is not saved is asked about.
export default async (t) => {
  const { page, step, visit, sql, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const handles = () => page.locator('.poradi-uchyt:visible').count();
  const names = () => page.locator('table.vypis tbody .vypis-nazev a').allTextContents();

  await step('4.3.2 order: 130 items with one number are numbered in their order and can be dragged on both pages', async () => {
    const idk = Number(sql(`INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('B7380', 'b7380', '[]'); SELECT LAST_INSERT_ID();`).trim());
    const rows = [];
    for (let i = 1; i <= 130; i++) { rows.push(`(${idk}, 'Item ${String(i * 37 % 131).padStart(3, '0')}', 'b7380-${i}', '{}', NOW(), 1, 100)`); }
    sql(`INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi) VALUES ${rows.join(', ')}`);
    const url = `/admin.php?module=collections&action=items&id=${idk}`;
    const button = page.getByRole('button', { name: 'Number the items in this order' });
    const dialog = page.locator('dialog.potvrzeni[open]');
    const guarded = page.listeners('dialog');
    try {
      await visit(`${url}&page=2`);
      const second = await names();
      await visit(url);
      const first = await names();
      same('before', [await handles(), first.length, second.length], [0, 100, 30]);
      if (SHOTS) {
        for (const [width, height] of [[1440, 900], [390, 844]]) {
          for (const colorScheme of ['light', 'dark']) {
            await page.setViewportSize({ width, height }); await page.emulateMedia({ colorScheme }); await button.scrollIntoViewIfNeeded();
            await page.screenshot({ path: `${SHOTS}/7380-button-${width}-${colorScheme}.png` });
            same(`no sideways scroll at ${width}`, await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
          }
        }
        await button.click(); await page.screenshot({ path: `${SHOTS}/7380-question-390-dark.png` }); await dialog.locator('[data-ne]').click();
        await page.emulateMedia({ colorScheme: null }); await page.setViewportSize({ width: 1440, height: 900 });
      }
      // a typed number would be lost: the browser asks, staying keeps it
      await page.locator('.cislo-poradi').first().fill('7');
      guarded.forEach((l) => page.off('dialog', l));
      let asked = '';
      page.once('dialog', async (d) => { asked = d.type(); await d.dismiss(); });
      await button.click();
      await dialog.locator('[data-ano]').click({ noWaitAfter: true });
      await page.waitForTimeout(700);
      guarded.forEach((l) => page.on('dialog', l));
      same('a typed number is asked about', [asked, await page.locator('.cislo-poradi').first().inputValue(), sql(`SELECT COUNT(DISTINCT poradi) FROM ka_kolekce_polozky WHERE idk = ${idk}`).trim()], ['beforeunload', '7', '1']);
      await page.evaluate(() => { document.querySelectorAll('form').forEach((f) => { f.kaletaChanged = false; }); });
      await visit(url);
      await button.click();
      await Promise.all([page.waitForNavigation(), dialog.locator('[data-ano]').click()]);
      same('page 1', [await handles(), await button.count(), await names()], [100, 0, first]);
      await visit(`${url}&page=2`);
      same('page 2', [await handles(), await names()], [30, second]);
      same('numbers', sql(`SELECT CONCAT_WS('|', MIN(poradi), MAX(poradi), COUNT(DISTINCT poradi)) FROM ka_kolekce_polozky WHERE idk = ${idk}`).trim(), '10|1300|130');
    } finally {
      sql(`DELETE FROM ka_kolekce_polozky WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  });
};
