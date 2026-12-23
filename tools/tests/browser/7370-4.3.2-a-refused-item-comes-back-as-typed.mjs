// 4.3.2: a collection item or a collection the server refused comes back with everything that was typed (also the rich text in
// its editor), asks before the person leaves it, and is saved after the correction; Back opens the clean form.
export default async (t) => {
  const { page, step, visit, sql, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const go = (locator) => Promise.all([page.waitForNavigation(), locator.click()]);
  const shots = async (name) => {
    if (!SHOTS) { return; }
    for (const [width, height] of [[1440, 900], [390, 844]]) {
      for (const colorScheme of ['light', 'dark']) {
        await page.setViewportSize({ width, height }); await page.emulateMedia({ colorScheme });
        await page.screenshot({ path: `${SHOTS}/7370-${name}-${width}-${colorScheme}.png`, fullPage: true });
        same(`${name}: no sideways scroll at ${width}`, await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
      }
    }
    await page.emulateMedia({ colorScheme: null }); await page.setViewportSize({ width: 1440, height: 900 });
  };
  const leave = async () => { // does the browser ask when a link of the menu is followed? (the test stays on the page)
    let asked = false;
    const answer = async (d) => { asked = d.type() === 'beforeunload'; await d.dismiss(); };
    page.once('dialog', answer);
    await page.mouse.click(700, 5); // the browser asks only after a person did something on the page
    await page.locator('.menu a[href*="module=media"]').first().click({ noWaitAfter: true });
    await page.waitForTimeout(700);
    page.off('dialog', answer);
    return asked;
  };

  await step('4.3.2: a refused collection item and collection come back as typed, ask before leaving and are saved after the correction', async () => {
    const idk = Number(sql(`INSERT INTO ka_kolekce (nazev, seo_link, detail, pole) VALUES ('B7370', 'b7370', 1, '[{"klic":"lead","popisek":"Lead","typ":"text"},{"klic":"body","popisek":"Body","typ":"html"},{"klic":"kind","popisek":"Kind","typ":"volba","moznosti":["one","two"]}]'); SELECT LAST_INSERT_ID();`).trim());
    const guarded = page.listeners('dialog');
    guarded.forEach((l) => page.off('dialog', l));
    const opened = () => page.evaluate(() => { document.querySelectorAll('details').forEach((d) => { d.open = true; }); });
    const url = `/admin.php?module=collections&action=item&id=${idk}`;
    try {
      await visit(url);
      await page.fill('#nazev', 'B7370 typed');
      await page.fill('#pole-lead', 'A "lead" <b>');
      await page.locator('[contenteditable="true"]').first().click();
      await page.keyboard.type('Typed rich text');
      await page.selectOption('#pole-kind', 'two');
      await opened();
      await page.fill('#poradi', '55');
      await page.fill('#canonical_url', 'wrong address');
      await go(page.getByRole('button', { name: 'Save item' }));
      const typed = async () => [await page.inputValue('#nazev'), await page.inputValue('#pole-lead'), (await page.locator('[contenteditable="true"]').first().textContent()).trim(), await page.inputValue('#pole-kind'), await page.inputValue('#poradi'), await page.inputValue('#canonical_url')];
      same('refused, as typed', await typed(), ['B7370 typed', 'A "lead" <b>', 'Typed rich text', 'two', '55', 'wrong address']);
      same('the message is seen in the open details', [await page.locator('.chyba-pole:visible').count(), await page.locator('.hlaska-chyba').count()], [1, 1]);
      same('the collection stays the current item of the menu', await page.locator('.menu a[aria-current]').first().textContent().then((s) => s.trim()), 'B7370');
      await shots('item');
      same('a refused item asks', await leave(), true);
      await page.fill('#canonical_url', '');
      await go(page.locator('[data-save-shortcut]').first());
      same('saved after the correction', sql(`SELECT CONCAT_WS('|', nazev, poradi, zobrazit, data LIKE '%Typed rich text%', data LIKE '%two%') FROM ka_kolekce_polozky WHERE idk = ${idk}`).trim(), 'B7370 typed|55|1|1|1');
      same('a saved item does not ask', await leave(), false);
      // Back from a refused form: the form before it, not a second sending
      await visit(url);
      await page.fill('#nazev', '   ');
      await page.fill('#pole-lead', 'second');
      await go(page.getByRole('button', { name: 'Save item' }));
      same('refused again', await page.inputValue('#pole-lead'), 'second');
      page.once('dialog', (d) => d.accept());
      await page.goBack({ waitUntil: 'networkidle' });
      same('Back', [new URL(page.url()).searchParams.get('action'), sql(`SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = ${idk}`).trim()], ['item', '1']);

      await page.evaluate(() => { document.querySelectorAll('form').forEach((f) => { f.kaletaChanged = false; }); });
      await visit(`/admin.php?module=collections&action=edit&id=${idk}`);
      await page.fill('input[name="pole[1][popisek]"]', 'Body text');
      await page.fill('input[name="pole[3][popisek]"]', 'New choice');
      await page.selectOption('select[name="pole[3][typ]"]', 'volba');
      await page.fill('textarea[name="pole[3][moznosti]"]', 'red\nblue');
      await opened();
      await page.selectOption('#schema-typ', 'Product');
      await page.selectOption('#schema-sku', 'kind');
      await page.fill('#hidden_redirect', 'nowhere');
      await go(page.locator('[data-save-shortcut]').first());
      same('refused collection', [await page.inputValue('input[name="pole[1][popisek]"]'), await page.inputValue('input[name="pole[3][popisek]"]'), await page.inputValue('select[name="pole[3][typ]"]'), await page.inputValue('textarea[name="pole[3][moznosti]"]'),
        await page.inputValue('#schema-typ'), await page.inputValue('#schema-sku'), await page.inputValue('#hidden_redirect')], ['Body text', 'New choice', 'volba', 'red\nblue', 'Product', 'kind', 'nowhere']);
      await shots('collection');
      same('a refused collection asks', await leave(), true);
      await page.fill('#hidden_redirect', '/b7370');
      await go(page.locator('[data-save-shortcut]').first());
      same('saved', sql(`SELECT CONCAT_WS('|', pole LIKE '%"new_choice"%red%blue%', schema_org LIKE '%Product%kind%', hidden_redirect) FROM ka_kolekce WHERE idk = ${idk}`).trim(), '1|1|/b7370');
    } finally {
      await page.evaluate(() => { document.querySelectorAll('form').forEach((f) => { f.kaletaChanged = false; }); }).catch(() => {});
      guarded.forEach((l) => page.on('dialog', l));
      sql(`DELETE FROM ka_kolekce_polozky WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  });
};
