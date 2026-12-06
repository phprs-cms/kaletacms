// Kaleta browser steps 0470 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.1 – the menu editor warns before its changes are lost, also when an arrow or a
// button made them; the Order column of collection items does the same; the builder on a phone offers the page's settings and
// the page, never "Edit here". The browser site is installed in English.
export default async (t) => {
  const { BASE, sql, browser, context, page, watch, step, visit } = t;
  const dialog = page.locator('dialog[data-unsaved-dialog][open]');

  await step('4.0.1 menu editor: an added item and an arrow ask before a link is followed – Stay keeps them, Leave without saving goes; an untouched menu does not ask', async () => {
    const stored = () => sql("SELECT umisteni, jazyk, polozky FROM ka_menu ORDER BY umisteni, jazyk; SELECT hodnota FROM ka_nastaveni WHERE promenna = 'look_draft'");
    const before = stored();
    const away = page.locator('a[href*="module=pages"]').first();
    await visit('/admin.php?module=menu');
    await Promise.all([page.waitForNavigation(), away.click()]);
    if (!page.url().includes('module=pages')) { throw new Error('an untouched menu kept the person on the page'); }

    await visit('/admin.php?module=menu');
    const items = page.locator('[data-menu-seznam] > li');
    const count = await items.count();
    await page.locator('[data-menu-pridej="skupina"]').click();
    await away.click();
    await dialog.waitFor({ timeout: 3000 });
    if (await dialog.locator('[data-unsaved-save]').isVisible()) { throw new Error('the menu offers to save and open a page'); }
    await dialog.locator('[data-unsaved-stay]').click();
    if (!page.url().includes('module=menu') || (await items.count()) !== count + 1) { throw new Error('Stay lost the added item'); }

    await away.click();
    await dialog.waitFor({ timeout: 3000 });
    await Promise.all([page.waitForNavigation(), dialog.locator('[data-unsaved-leave]').click()]);
    if (!page.url().includes('module=pages')) { throw new Error('Leave without saving did not follow the link'); }
    await visit('/admin.php?module=menu');
    if (await page.locator('form[data-unsaved-changed]').count()) { throw new Error('a fresh menu is marked as changed'); }
    // an arrow alone, on a fresh page
    if (count < 2) { throw new Error(`the menu has ${count} items, two are needed for the arrow`); }
    await items.nth(1).locator('.menu-radek button:not([disabled])').first().click();
    await away.click();
    await dialog.waitFor({ timeout: 3000 });
    await Promise.all([page.waitForNavigation(), dialog.locator('[data-unsaved-leave]').click()]);
    if (stored() !== before) { throw new Error('leaving saved the menu'); }
  });

  await step('4.0.1 collection items: a typed order asks before a link is followed; Save order writes it; no sideways scroll at 390 px', async () => {
    sql("INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('Order B401', 'order-b401', '[{\"klic\":\"code\",\"popisek\":\"Code\",\"typ\":\"text\"}]', 1)");
    const idk = Number(sql("SELECT idk FROM ka_kolekce WHERE seo_link = 'order-b401'").trim());
    sql(`INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi) VALUES (${idk}, 'Alpha B401', 'alpha-b401', '{}', NOW(), 1, 10), (${idk}, 'Beta B401', 'beta-b401', '{}', NOW(), 1, 20)`);
    try {
      await visit(`/admin.php?module=collections&action=items&id=${idk}`);
      const beta = page.getByLabel('Order of Beta B401');
      await beta.fill('5');
      await page.getByRole('link', { name: 'Alpha B401', exact: true }).click();
      await dialog.waitFor({ timeout: 3000 });
      await dialog.locator('[data-unsaved-stay]').click();
      await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Save order' }).click()]);
      const order = sql(`SELECT GROUP_CONCAT(CONCAT(nazev, '=', poradi) ORDER BY poradi) FROM ka_kolekce_polozky WHERE idk = ${idk}`).trim();
      if (order !== 'Beta B401=5,Alpha B401=10') { throw new Error(`Save order wrote ${order}`); }
      const other = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-GB', storageState: await context.storageState(), isMobile: true, hasTouch: true });
      const p2 = await other.newPage(); watch(p2);
      try {
        await p2.goto(`${BASE}/admin.php?module=collections&action=items&id=${idk}`, { waitUntil: 'networkidle' });
        const wide = await p2.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        if (wide > 1) { throw new Error(`${wide} px of sideways scroll in the list of items`); }
        // the builder on a phone
        const ids = sql("SELECT MIN(ids) FROM ka_stranky WHERE stavba IS NOT NULL AND smazano IS NULL AND zobrazit = 1").trim();
        await p2.goto(`${BASE}/admin.php?module=pages&action=builder&id=${ids}`, { waitUntil: 'networkidle' });
        const note = p2.locator('.st-uzky');
        if (!(await note.isVisible()) || /Edit here/.test(await note.innerText())) { throw new Error('the builder on a phone shows no notice, or still sends people to Edit here'); }
        await note.getByRole('link', { name: 'View on site' }).waitFor({ timeout: 3000 });
        await Promise.all([p2.waitForNavigation(), note.getByRole('link', { name: 'Page settings' }).click()]);
        if (!p2.url().includes('action=edit')) { throw new Error(`Page settings opened ${p2.url()}`); }
      } finally {
        await other.close();
      }
    } finally {
      sql(`DELETE FROM ka_kolekce_polozky WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  });
};
