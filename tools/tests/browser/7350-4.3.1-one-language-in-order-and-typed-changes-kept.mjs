// 4.3.1: the items of a collection filtered by a language are a whole order (rows are grouped by language first) – they are
// dragged as without a filter; any other filter still leaves rows out, so it has no handles while numbers repeat.
// Typed changes never go in silence – Add closed day saves the whole Business details, Delete / Apply / Discard of a
// closed day ask when something is not saved yet, and a form the server refused asks before the person leaves it.
export default async (t) => {
  const { page, step, visit, sql, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const handles = () => page.locator('.poradi-uchyt:visible').count();

  await step('4.3.1 order: a language filter keeps the handles, also with more items than a page; the other language stays; other filters do not', async () => {
    const before = sql("SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'").trim();
    const features = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'").trim();
    const site = sql("SELECT COALESCE(MAX(hodnota), 'cs') FROM ka_nastaveni WHERE promenna = 'site_language'").trim();
    if (!features.split(',').includes('jazyky')) { sql(`UPDATE ka_nastaveni SET hodnota = '${features},jazyky' WHERE promenna = 'extensions'`); }
    sql("REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'de')");
    const idk = Number(sql(`INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('B7350', 'b7350', '[{"klic":"kind","popisek":"Kind","typ":"volba","moznosti":["one","two"]}]'); SELECT LAST_INSERT_ID();`).trim());
    const rows = [];
    for (const l of ['', 'de']) { for (let i = 1; i <= 60; i++) { rows.push(`(${idk}, 'Item ${String(i).padStart(2, '0')}', 'b7350-${i}', '{"kind":"one"}', NOW(), 1, 100, '${l}')`); } }
    sql(`INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi, jazyk) VALUES ${rows.join(', ')}`);
    const url = `/admin.php?module=collections&action=items&id=${idk}`;
    try {
      await visit(url);
      same('two pages of repeated numbers', await handles(), 0);
      for (const language of ['de', site]) {
        await visit(`${url}&language=${language}`);
        same(`handles, ${language}`, await handles(), 60);
      }
      if (!/^Drag the rows/.test(await page.locator('form[data-reorder] .napoveda').textContent())) { throw new Error('the hint'); }
      await visit(`${url}&language=de`);
      await page.getByRole('button', { name: 'Move “Item 60”' }).focus();
      await page.keyboard.press('Home');
      if (SHOTS) { await page.screenshot({ path: `${SHOTS}/7350-order-language.png` }); }
      await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Save order' }).click()]);
      same('the filter stays', new URL(page.url()).searchParams.get('language'), 'de');
      same('stored', sql(`SELECT GROUP_CONCAT(CONCAT(nazev, '=', poradi) ORDER BY poradi SEPARATOR ',') FROM (SELECT * FROM ka_kolekce_polozky WHERE idk = ${idk} AND jazyk = 'de' ORDER BY poradi LIMIT 3) p`).trim(), 'Item 60=10,Item 01=20,Item 02=30');
      same('the other language', sql(`SELECT GROUP_CONCAT(DISTINCT poradi) FROM ka_kolekce_polozky WHERE idk = ${idk} AND jazyk = ''`).trim(), '100');
      for (const filter of ['search=Item', 'field_kind=one']) {
        await visit(`${url}&language=${site}&${filter}`);
        same(`repeated numbers, ${filter}`, [await page.locator('table.vypis tbody tr').count(), await handles()], [60, 0]);
        if (!/Clear the filter to reorder\.$/.test(await page.locator('form[data-reorder] .napoveda').textContent())) { throw new Error('the hint under a filter'); }
      }
    } finally {
      sql(`DELETE FROM ka_kolekce_polozky WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '${before}'); UPDATE ka_nastaveni SET hodnota = '${features}' WHERE promenna = 'extensions'`);
    }
  });

  const hours = () => sql("SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'company_hours'").trim();
  const days = () => Number(sql("SELECT COUNT(*) FROM ka_hours_exceptions WHERE note = 'B7350T'").trim());
  const day = new Date(Date.now() + 40 * 86400000).toISOString().slice(0, 10);
  const dialog = page.locator('dialog.potvrzeni[open]');
  const go = (locator) => Promise.all([page.waitForNavigation(), locator.click()]);

  await step('4.3.1: Business details – Add closed day keeps the typed hours; Delete, Apply and Discard ask only with unsaved changes', async () => {
    const before = hours();
    try {
      await visit('/admin.php?module=business');
      await page.fill('#company_hours', 'Mo-Fr 9:00-17:00');
      await page.fill('#exception_from', day);
      await page.fill('#exception_note', 'B7350T');
      await go(page.getByRole('button', { name: 'Add closed day' }));
      same('both saved', [hours(), days(), await page.inputValue('#company_hours')], ['Mo-Fr 9:00-17:00', 1, 'Mo-Fr 9:00-17:00']);
      const row = page.locator('#closed-days tr', { hasText: 'B7350T' });
      await page.fill('#company_hours', 'Mo-Fr 8:00-12:00');
      await row.getByRole('button', { name: 'Delete' }).click();
      same('the question', [await dialog.locator('p').textContent(), days()], ['You have changes on this page that are not saved yet. Continue without them?', 1]);
      if (SHOTS) {
        for (const [width, height] of [[1440, 900], [390, 844]]) {
          for (const colorScheme of ['light', 'dark']) { await page.setViewportSize({ width, height }); await page.emulateMedia({ colorScheme }); await page.screenshot({ path: `${SHOTS}/7350-ask-${width}-${colorScheme}.png` }); }
        }
        await page.emulateMedia({ colorScheme: null }); await page.setViewportSize({ width: 1440, height: 900 });
      }
      await dialog.locator('[data-ne]').click();
      same('Cancel keeps what was typed', [await page.inputValue('#company_hours'), days()], ['Mo-Fr 8:00-12:00', 1]);
      await row.getByRole('button', { name: 'Delete' }).click();
      await go(dialog.locator('[data-ano]'));
      same('confirmed', [days(), hours()], [0, 'Mo-Fr 9:00-17:00']);
      // nothing changed: no question; a proposal the same way
      sql(`INSERT INTO ka_hours_exceptions (date_from, date_to, closed, hours, note, notice_days, proposed, created_at) VALUES ('${day}', '${day}', 1, '', 'B7350T', 7, 0, NOW()), ('${day}', '${day}', 1, '', 'B7350T', 7, 1, NOW())`);
      await visit('/admin.php?module=business');
      await go(row.getByRole('button', { name: 'Delete' }).first());
      same('deleted at once', days(), 1);
      await page.fill('#company_hours', 'x');
      for (const name of ['Apply', 'Discard']) {
        await page.locator('#proposed-hours').getByRole('button', { name }).click();
        await dialog.locator('[data-ne]').click();
      }
      await visit('/admin.php?module=business').catch(() => {});
      await go(page.locator('#proposed-hours').getByRole('button', { name: 'Discard' }));
      same('discarded at once', days(), 0);
      // what came back refused is not saved: the question is asked although nothing was typed since
      sql(`INSERT INTO ka_hours_exceptions (date_from, date_to, closed, hours, note, notice_days, proposed, created_at) VALUES ('${day}', '${day}', 1, '', 'B7350T', 7, 0, NOW())`);
      await visit('/admin.php?module=business');
      await page.fill('#exception_from', '2020-01-01');
      await page.fill('#exception_note', 'typed');
      await go(page.getByRole('button', { name: 'Add closed day' }));
      same('refused and typed again', [await page.inputValue('#exception_from'), await page.inputValue('#exception_note')], ['2020-01-01', 'typed']);
      await row.getByRole('button', { name: 'Delete' }).click();
      await dialog.locator('[data-ne]').click();
      same('asked after a refusal', [days(), await page.inputValue('#exception_note')], [1, 'typed']);
    } finally {
      sql(`DELETE FROM ka_hours_exceptions WHERE note = 'B7350T'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_hours', '${before}')`);
    }
  });

  await step('4.3.1: a page, a news item and a category refused by the server ask before the person leaves; saved ones and untouched ones do not', async () => {
    const id = sql("INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit) VALUES ('b7350t', 'B7350T', '<p>x</p>', 0, 0), ('b7350t-taken', 'B7350T taken', '<p>x</p>', 0, 0); SELECT MIN(ids) FROM ka_stranky WHERE seo_link LIKE 'b7350t%'").trim();
    // leave(): does the browser ask when a link of the menu is followed? (the test stays on the page)
    const leave = async () => {
      let asked = false;
      const answer = async (d) => { asked = d.type() === 'beforeunload'; await d.dismiss(); };
      page.once('dialog', answer);
      await page.mouse.click(700, 5); // the browser asks only after a person did something on the page
      await page.locator('.menu a[href*="module=media"]').first().click({ noWaitAfter: true });
      await page.waitForTimeout(700);
      page.off('dialog', answer);
      return asked;
    };
    const guarded = page.listeners('dialog');
    guarded.forEach((l) => page.off('dialog', l));
    try {
      await visit(`/admin.php?module=pages&action=edit&id=${id}`);
      same('an untouched page', await leave(), false);
      await visit(`/admin.php?module=pages&action=edit&id=${id}`);
      await page.fill('#titulek', 'B7350T typed');
      await page.evaluate(() => { document.querySelectorAll('details').forEach((d) => { d.open = true; }); });
      await page.fill('#seo_link', 'b7350t-taken');
      await go(page.locator('[data-save-shortcut]').first());
      same('refused, as typed', [await page.locator('.chyba-pole').first().textContent(), await page.inputValue('#titulek')], ['A page with this URL already exists.', 'B7350T typed']);
      if (SHOTS) { await page.screenshot({ path: `${SHOTS}/7350-refused.png` }); }
      same('a refused page asks', await leave(), true);
      await page.fill('#seo_link', 'b7350t');
      await go(page.locator('[data-save-shortcut]').first());
      same('saved', sql(`SELECT titulek FROM ka_stranky WHERE ids = ${id}`).trim(), 'B7350T typed');
      same('a saved page does not ask', await leave(), false);
      for (const [module, field] of [['news', 'titulek'], ['categories', 'nazev']]) {
        await visit(`/admin.php?module=${module}&action=new`);
        await page.evaluate((name) => { const f = document.querySelector(`form.formular [name="${name}"]`); f.required = false; f.form.noValidate = true; }, field);
        await go(page.locator(`form.formular:has([name="${field}"])`).locator('[type=submit]').first());
        same(`${module}: refused`, await page.locator('.chyba-pole').count() > 0, true);
        same(`${module}: a refused form asks`, await leave(), true);
        await page.evaluate(() => { document.querySelectorAll('form.formular').forEach((f) => { f.kaletaChanged = false; }); });
      }
    } finally {
      guarded.forEach((l) => page.on('dialog', l));
      sql("DELETE FROM ka_stranky WHERE seo_link LIKE 'b7350t%'");
    }
  });
};
