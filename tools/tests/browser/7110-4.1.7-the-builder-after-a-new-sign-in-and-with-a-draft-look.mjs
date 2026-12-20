// Kaleta browser steps 7110 (tools/test-browser.mjs; tools/tests/README.md). 4.1.7: the builder goes on after a new sign-in in
// another tab, says when the canvas shows the unpublished look, and keeps the keyboard focus in the palette.
export default async (t) => {
  const { page, context, sql, step, visit, builderReady, builderSaved, BASE, PASSWORD, SHOTS } = t;
  const build = (more = '') => JSON.stringify({ v: 1, deti: [{ id: 's7110', typ: 'sekce', znacka: 'section', deti: [{ id: 'n7110', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Start' } }] }] }).replace('{"text":"Start"}', `{"text":"Start"}${more}`);
  const open = async (more) => {
    const id = sql(`DELETE FROM ka_stranky WHERE seo_link = 'b7110'; INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('b7110', 'Builder 7110', '', 0, 1, '${build(more)}'); SELECT LAST_INSERT_ID()`).trim();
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

  await step('4.1.7 builder: the bar says when the canvas shows the draft look, and Publish that the look still waits', async () => {
    const chip = page.locator('.st-lista [data-draft-look]');
    const saysClass = (text) => page.waitForFunction((text) => ((document.querySelector('.st-stav') || {}).textContent || '').includes(text), text, { timeout: 10000 });
    sql(`DELETE FROM ka_nastaveni WHERE promenna = 'look_draft'; DELETE FROM ka_tridy WHERE nazev = 'b7110'; INSERT INTO ka_tridy (nazev, styl, css) VALUES ('b7110', '{}', '')`);
    try {
      await open(`,"tridy":["b7110"]`);
      if (await chip.count()) { throw new Error('the bar speaks of a draft look and there is none'); }
      await page.locator('.st-pravy [role="tab"]', { hasText: 'Advanced' }).click();
      await page.locator('.st-pravy a', { hasText: '.b7110' }).click();
      await page.locator('.st-pravy textarea[placeholder^="transition"]').fill('opacity: .9;');
      await saysClass('Class saved to the draft look');
      await chip.waitFor({ timeout: 3000 }); // at once, without opening the builder again
      if (!/module=appearance/.test(await chip.getAttribute('href'))) { throw new Error('the chip does not lead to Site appearance'); }
      for (const width of [1440, 1024, 900, 768]) {
        await page.setViewportSize({ width, height: 900 });
        const bar = await page.locator('.st-lista').evaluate((n) => [n.scrollWidth - n.clientWidth, n.offsetHeight]);
        if (bar[0] > 0 || (width >= 900 && bar[1] > 60)) // narrower, the bar has two rows with or without the chip
        { throw new Error(`at ${width} px the bar is ${bar[1]} px high and ${bar[0]} px too wide`); }
        for (const colorScheme of SHOTS ? ['light', 'dark'] : []) {
          await page.emulateMedia({ colorScheme });
          await page.screenshot({ path: `${SHOTS}/draft-look-${width}-${colorScheme}.png`, clip: { x: 0, y: 0, width, height: 320 } });
        }
      }
      await page.emulateMedia({ colorScheme: null });
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.locator('.st-pravy .st-akce button').first().click();
      await page.locator('.st-pravy [role="tab"]').first().click();
      await headingField().fill('Look 7110');
      await headingField().blur();
      await builderSaved();
      await publish.click();
      await published();
      if (!/The look you see here is still a draft/.test(await status())) { throw new Error(`the bar says “${await status()}”`); }
    } finally {
      await page.emulateMedia({ colorScheme: null });
      await page.setViewportSize({ width: 1440, height: 900 });
      await close();
      sql("DELETE FROM ka_tridy WHERE nazev = 'b7110'; DELETE FROM ka_nastaveni WHERE promenna = 'look_draft'");
    }
  });
};
