// 4.3.1: the items of a collection filtered by a language are a whole order (rows are grouped by language first) – they are
// dragged as without a filter; any other filter still leaves rows out, so it has no handles while numbers repeat.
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
};
