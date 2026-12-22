// Kaleta browser steps 7060 (tools/test-browser.mjs; tools/tests/README.md). 4.1.7: a form sent after the sign-in expired keeps
// what was typed – the page says so, the person signs in in a new tab and presses Save again.
export default async (t) => {
  const { BASE, PASSWORD, SHOTS, page, context, watch, sql, step, visit } = t;
  const signedOut = page.locator('dialog[data-signed-out-dialog][open]');
  const later = () => page.evaluate(() => { const now = Date.now; Date.now = () => now() + 40 * 60 * 1000; }); // the page has been open for 40 minutes
  const signInElsewhere = async () => {
    const [tab] = await Promise.all([context.waitForEvent('page'), signedOut.locator('a[target="_blank"]').click()]);
    watch(tab);
    await tab.fill('input[name="user"]', 'admin');
    await tab.fill('input[name="password"]', PASSWORD);
    await Promise.all([tab.waitForNavigation(), tab.press('input[name="password"]', 'Enter')]);
    await tab.close();
  };
  const city = () => sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'company_city'").trim();

  await step('4.1.7 signed out: Save keeps the typed text and says so; after a sign-in in a new tab the same Save stores it', async () => {
    const before = city();
    await visit('/admin.php?module=business');
    const form = page.locator('form', { has: page.locator('input[name="company_city"]') });
    const field = form.locator('input[name="company_city"]');
    const save = form.locator('.tlacitka button[type="submit"]');
    await field.fill('Typed after lunch 7064');
    await later();
    await context.clearCookies();
    await save.click();
    await signedOut.waitFor({ timeout: 5000 });
    if (SHOTS) { await page.screenshot({ path: `${SHOTS}/7064-signed-out.png` }); }
    if ((await field.inputValue()) !== 'Typed after lunch 7064' || !page.url().includes('module=business')) { throw new Error('the typed text is gone'); }
    await signInElsewhere();
    await signedOut.locator('button').click();
    await Promise.all([page.waitForNavigation(), save.click()]);
    if (city() !== 'Typed after lunch 7064') { throw new Error(`stored: “${city()}” at ${page.url()}`); }
    sql(`UPDATE ka_nastaveni SET hodnota = '${before}' WHERE promenna = 'company_city'`);
  });

  await step('4.1.7 signed in again meanwhile: a form with a confirmation asks once and goes through with the new token', async () => {
    sql("DELETE FROM ka_stranky WHERE seo_link = 'b7064'; INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit) VALUES ('b7064', 'Bulk 7064', '', 0, 1)");
    try {
      await visit('/admin.php?module=pages');
      await later();
      const tab = await context.newPage(); watch(tab); // a sign-out and a new sign-in in another tab: this page holds an old token
      await context.clearCookies();
      await tab.goto(`${BASE}/admin.php`);
      await tab.fill('input[name="user"]', 'admin');
      await tab.fill('input[name="password"]', PASSWORD);
      await Promise.all([tab.waitForNavigation(), tab.press('input[name="password"]', 'Enter')]);
      await tab.close();
      await page.getByLabel('Select Bulk 7064').check();
      await page.locator('#hromadne select[name="provest"]').selectOption('skryt');
      await page.locator('#hromadne button').click();
      const confirm = page.locator('dialog.potvrzeni[open]');
      await Promise.all([page.waitForNavigation(), confirm.locator('[data-ano]').click()]);
      if (sql("SELECT zobrazit FROM ka_stranky WHERE seo_link = 'b7064'").trim() !== '0') { throw new Error('the page was not hidden'); }
      // nothing ticked: no question, the server says what is missing
      await Promise.all([page.waitForNavigation(), page.locator('#hromadne button').click()]);
      if (!/Nothing is selected/.test(await page.locator('.hlaska-chyba').innerText())) { throw new Error('nothing says that nothing is selected'); }
    } finally {
      sql("DELETE FROM ka_stranky WHERE seo_link = 'b7064'");
    }
  });
};
