// Kaleta browser steps 7110 (tools/test-browser.mjs; tools/tests/README.md). 4.1.7: the builder goes on after a new sign-in in
// another tab, says when the canvas shows the unpublished look, and keeps the keyboard focus in the palette.
export default async (t) => {
  const { page, context, sql, step, visit, builderReady, builderSaved, BASE, PASSWORD } = t;
  const build = JSON.stringify({ v: 1, deti: [{ id: 's7110', typ: 'sekce', znacka: 'section', deti: [{ id: 'n7110', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Start' } }] }] });
  const open = async () => {
    const id = sql(`DELETE FROM ka_stranky WHERE seo_link = 'b7110'; INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('b7110', 'Builder 7110', '', 0, 1, '${build}'); SELECT LAST_INSERT_ID()`).trim();
    await visit(`/admin.php?module=pages&action=builder&id=${id}#element=n7110`);
    await builderReady();
    return (column) => sql(`SELECT JSON_UNQUOTE(JSON_EXTRACT(${column}, '$.deti[0].deti[0].obsah.text')) FROM ka_stranky WHERE ids = ${id}`).trim();
  };
  const close = async () => { await visit('/admin.php'); sql(`DELETE FROM ka_stranky WHERE seo_link = 'b7110'`); };
  const status = () => page.locator('.st-stav').first().textContent();
  const publish = page.locator('.st-lista button', { hasText: /^Publish/ }).first();
  const published = () => page.waitForFunction(() => /^Published/.test((document.querySelector('.st-stav') || {}).textContent || ''), null, { timeout: 8000 });
  const headingField = () => page.locator('.st-pravy .st-pole', { hasText: 'Text' }).locator('textarea, [contenteditable], input[type="text"]').first();
  // the session ends and the same person signs in again in a second tab: the builder still holds the old form token
  const signInAgain = async () => {
    await context.clearCookies({ name: 'kaleta' });
    const tab = await context.newPage();
    await tab.goto(`${BASE}/admin.php`);
    await tab.fill('input[name="user"]', 'admin');
    await tab.fill('input[name="password"]', PASSWORD);
    await Promise.all([tab.waitForNavigation(), tab.press('input[name="password"]', 'Enter')]);
    await tab.close();
  };

  await step('4.1.7 builder: signed in again in another tab – an edit saves itself and Publish works on the first click', async () => {
    const heading = await open();
    try {
      await signInAgain();
      await headingField().fill('After 7110');
      await headingField().blur();
      await builderSaved(8000);
      if (heading('stavba_koncept') !== 'After 7110') { throw new Error(`the draft holds “${heading('stavba_koncept')}”`); }
      await signInAgain();
      await publish.click(); // nothing unsaved: the publishing itself meets the old token
      await published().catch(async () => { throw new Error(`after Publish the bar says “${await status()}”`); });
      if (heading('stavba') !== 'After 7110') { throw new Error(`the site shows “${heading('stavba')}”`); }
    } finally {
      await close();
    }
  });

  await step('4.1.7 builder: signed out – the bar asks for a new sign-in, and the change saves itself after it', async () => {
    const heading = await open();
    try {
      await context.clearCookies({ name: 'kaleta' });
      await headingField().fill('Later 7110');
      await headingField().blur();
      await page.locator('.st-stav', { hasText: 'Your session has expired' }).waitFor({ timeout: 8000 });
      await signInAgain();
      await builderSaved(15000);
      if (heading('stavba_koncept') !== 'Later 7110') { throw new Error(`the draft holds “${heading('stavba_koncept')}”`); }
    } finally {
      await signInAgain();
      await close();
    }
  });
};
