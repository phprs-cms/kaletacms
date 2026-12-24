// Kaleta browser steps 7310 (tools/test-browser.mjs; tools/tests/README.md). 4.3: Ctrl/⌘+K and the page title in the builder go
// to another page's builder; an unsaved change is saved first, and when it cannot be, the person stays and the bar says so.
export default async (t) => {
  const { page, sql, step, visit, builderReady, builderSaved, liveCanvas, axeViolations, context, browser, watch, BASE, SHOTS } = t;
  const build = (text) => JSON.stringify({ v: 1, deti: [{ id: 's7310', typ: 'sekce', znacka: 'section', deti: [{ id: 'n7310', typ: 'nadpis', znacka: 'h1', obsah: { text } }, { id: 't7310', typ: 'text', znacka: 'div', obsah: { html: '<p>Words 7310</p>' } }] }] });
  const add = (slug, title, stavba) => sql(`INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('${slug}', '${title}', '', 0, 1, ${stavba ? `'${stavba}'` : 'NULL'}); SELECT LAST_INSERT_ID()`).trim();
  sql("DELETE FROM ka_stranky WHERE seo_link LIKE 'b7310%'");
  const one = add('b7310-one', 'One 7310', build('Start')), two = add('b7310-two', 'Two 7310', build('Other')), plain = add('b7310-plain', 'Plain 7310', '');
  const draft = () => sql(`SELECT JSON_UNQUOTE(JSON_EXTRACT(stavba_koncept, '$.deti[0].deti[0].obsah.text')) FROM ka_stranky WHERE ids = ${one}`).trim();
  const at = (id) => new RegExp(`module=pages&id=${id}&action=builder|module=pages&action=builder&id=${id}(&|$)`);
  const palette = page.locator('dialog#paleta[open]');
  const row = (text) => page.locator('.paleta-seznam a[role="option"]:not(.paleta-ask)', { hasText: text }).first();
  const open = async (id = one) => { await visit('/admin.php'); await visit(`/admin.php?module=pages&action=builder&id=${id}#element=n7310`); await builderReady(); };
  const heading = () => page.locator('.st-pravy .st-pole', { hasText: 'Text' }).locator('textarea, [contenteditable], input[type="text"]').first();
  const search = async (text) => { await palette.waitFor(); await page.locator('.paleta-pole').fill(text); await row(text).waitFor(); };
  const status = () => page.locator('.st-stav').first().textContent();
  const asked = []; // the browser's own "Leave site?"
  const onDialog = (d) => { asked.push(d.type()); d.accept(); };
  page.on('dialog', onDialog);

  try {
    await step('4.3 builder: Ctrl+K goes to another page with an unsaved change – it is saved, nobody asks, and the way back is one Enter', async () => {
      await open();
      await heading().fill('Jumped 7310');
      await page.keyboard.press('Control+k');
      await search('Two 7310');
      if (!/open in the builder/.test(await row('Two 7310').textContent())) { throw new Error('the row does not say it opens the builder'); }
      await page.keyboard.press('Enter');
      await page.waitForURL(at(two));
      await builderReady();
      if (draft() !== 'Jumped 7310') { throw new Error(`the draft holds “${draft()}”`); }
      if (asked.length) { throw new Error(`the browser asked: ${asked}`); }
      await page.locator('.st-titulek').click();
      await palette.waitFor();
      const first = page.locator('.paleta-seznam a[role="option"]').first();
      if (!/^One 7310/.test(await first.textContent())) { throw new Error(`the first row is “${await first.textContent()}”`); }
      const rows = await page.locator('.paleta-seznam a').evaluateAll((as) => as.map((a) => a.firstChild.textContent));
      if (rows.includes('Two 7310')) { throw new Error('the open page is offered as a recent one'); }
      await page.keyboard.press('Enter');
      await page.waitForURL(at(one));
      await builderReady();
    });

    await step('4.3 builder: a text typed on the canvas is saved too; a click on a row; Shift+Enter opens the settings; a page without a build its settings', async () => {
      await open();
      await liveCanvas().locator('[data-ka-id="n7310"]').dblclick();
      await page.keyboard.press('ControlOrMeta+a');
      await page.keyboard.type('Canvas 7310');
      await page.locator('.st-titulek').click();
      await search('Two 7310');
      await row('Two 7310').click();
      await page.waitForURL(at(two));
      if (draft() !== 'Canvas 7310') { throw new Error(`the draft holds “${draft()}”`); }
      await builderReady();
      await page.keyboard.press('Control+k');
      await search('One 7310');
      await page.keyboard.press('Shift+Enter');
      await page.waitForURL(/action=edit/);
      await open();
      await page.keyboard.press('Control+k');
      await search('Plain 7310');
      await page.keyboard.press('Enter');
      await page.waitForURL(new RegExp(`action=edit&id=${plain}|id=${plain}&action=edit`));
    });

    await step('4.3 builder: on the canvas Ctrl+K opens the palette, in a text being edited there it stays a link; not over a dialog', async () => {
      await open();
      const words = liveCanvas().locator('[data-ka-id="t7310"]');
      await words.click();
      await page.keyboard.press('Control+k');
      await palette.waitFor();
      await page.keyboard.press('Escape');
      await palette.waitFor({ state: 'detached' });
      await words.dblclick();
      await page.keyboard.press('ControlOrMeta+a');
      await page.keyboard.press('Control+k');
      await page.locator('dialog:modal').first().waitFor(); // the link dialog
      if (await palette.count()) { throw new Error('the palette opened instead of the link'); }
      await page.keyboard.press('Control+k');
      if (await palette.count()) { throw new Error('the palette opened over a dialog'); }
      await page.keyboard.press('Escape');
    });

    await step('4.3 builder: the save fails – the person stays, the bar says so, and the change is saved when it can be', async () => {
      await open();
      await builderReady();
      let refuse = true;
      await page.route(/action=build_save(&|$)/, (route) => (refuse ? route.abort() : route.continue()));
      try {
        asked.length = 0;
        await heading().fill('Kept 7310');
        await page.keyboard.press('Control+k');
        await search('Two 7310').catch(() => {});
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => /You are still on this page/.test(document.querySelector('.st-stav').textContent), null, { timeout: 8000 });
        if (SHOTS) { await page.screenshot({ path: `${SHOTS}/7310-stay.png` }); }
        if (!at(one).test(page.url())) { throw new Error(`it left to ${page.url()}`); }
        if (!/not saved yet/.test(await status())) { throw new Error(`the bar says “${await status()}”`); }
        const left = page.waitForURL(/module=pages$/); // the whole way there, or the next address starts while this one still loads
        await page.locator('.st-lista a.st-tl').first().click({ noWaitAfter: true }); // after a failed save the link back asks as the browser does
        await left;
        if (asked[0] !== 'beforeunload') { throw new Error('the browser did not ask before losing the change'); }
        refuse = false; // opening the builder may save
        await open();
        refuse = true;
        await heading().fill('Later 7310');
        await page.keyboard.press('Control+k');
        await search('Two 7310').catch(() => {});
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => /You are still on this page/.test(document.querySelector('.st-stav').textContent), null, { timeout: 8000 });
        refuse = false;
        await builderSaved(15000);
        if (!at(one).test(page.url())) { throw new Error('the later save took the person away'); }
        if (draft() !== 'Later 7310') { throw new Error(`the draft holds “${draft()}”`); }
      } finally { await page.unroute(/action=build_save(&|$)/); }
    });

    await step('4.3 builder: a shared class edited just before leaving is stored; the whole title shows; an exact name wins over a weaker match', async () => {
      sql("INSERT INTO ka_tridy (nazev, styl, css) VALUES ('b7310c', '{}', '')");
      sql("INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('b7310-news', 'News', '', 0, 1, '" + build('News') + "')");
      try {
        await open();
        const cut = await page.locator('.st-titulek span').first().evaluate((n) => n.scrollWidth - n.clientWidth);
        if (cut > 0) { throw new Error(`the title is cut by ${cut} px`); }
        asked.length = 0;
        await page.evaluate(() => document.querySelector('.st-titulek').click());
        await palette.waitFor();
        await page.locator('.paleta-pole').fill('news');
        await page.locator('.paleta-seznam a', { hasText: '/b7310-news' }).waitFor();
        const first = await page.locator('.paleta-seznam a[role="option"]').evaluateAll((l) => [l.findIndex((x) => x.getAttribute('aria-selected') === 'true'), l[0].firstChild.textContent]);
        if (first[0] !== 0 || !/^News/.test(first[1])) { throw new Error(`selected row ${first[0]}, the first is “${first[1]}”`); }
        await page.keyboard.press('Escape');
        await page.evaluate(() => { const d = document.querySelector('dialog#paleta'); if (d.open) { d.close(); } });
        sql(`UPDATE ka_stranky SET stavba = JSON_SET(stavba, '$.deti[0].deti[0].tridy', JSON_ARRAY('b7310c')), stavba_koncept = NULL WHERE ids = ${one}`);
        await open();
        await page.locator('.st-pravy [role="tab"]', { hasText: 'Advanced' }).click();
        await page.locator('.st-trida a', { hasText: '.b7310c' }).click();
        asked.length = 0;
        await page.locator('.st-pravy textarea[placeholder^="transition"]').fill('letter-spacing: 2px;');
        await page.keyboard.press('ControlOrMeta+k');
        await search('Two 7310');
        await row('Two 7310').click();
        await page.waitForURL(at(two));
        const stored = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'look_draft'") + sql("SELECT css FROM ka_tridy WHERE nazev = 'b7310c'");
        if (!/letter-spacing: ?2px/.test(stored) || asked.length) { throw new Error(`the class edit was lost (asked ${asked.length}×): ${stored.slice(0, 200)}`); }
      } finally {
        sql("DELETE FROM ka_tridy WHERE nazev = 'b7310c'; DELETE FROM ka_nastaveni WHERE promenna = 'look_draft'; DELETE FROM ka_stranky WHERE seo_link = 'b7310-news'");
      }
    });

    await step('4.3 builder: the link back saves a fresh change without a question; the palette in light, dark and at 768 px, axe clean', async () => {
      await open();
      asked.length = 0;
      await heading().fill('Back 7310');
      await page.locator('.st-lista a.st-tl').first().click();
      await page.waitForURL(/module=pages$/);
      if (asked.length || draft() !== 'Back 7310') { throw new Error(`asked ${asked.length}×, the draft holds “${draft()}”`); }
      const ctx = await browser.newContext({ storageState: await context.storageState(), bypassCSP: true, viewport: { width: 1440, height: 900 }, locale: 'en-GB' });
      await ctx.addInitScript(() => localStorage.setItem('ka-st-prohlidka', '1'));
      const p = await ctx.newPage();
      watch(p);
      try {
        for (const [width, colorScheme] of [[1440, 'light'], [1440, 'dark'], [768, 'light'], [390, 'light']]) {
          await p.setViewportSize({ width, height: 900 });
          await p.emulateMedia({ colorScheme });
          await p.goto(`${BASE}/admin.php?module=pages&action=builder&id=${one}`, { waitUntil: 'networkidle' });
          if (width > 719) {
            const bar = await p.locator('.st-lista').evaluate((n) => n.scrollWidth - n.clientWidth);
            if (bar > 0) { throw new Error(`${width}: the bar is ${bar} px too wide`); }
            if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7310-bar-${width}-${colorScheme}.png` }); }
            await p.locator('.st-titulek').click();
            await p.locator('.paleta-pole').fill('7310');
            await p.locator('.paleta-seznam a', { hasText: 'Two 7310' }).waitFor();
            const found = await axeViolations(p, `${width} ${colorScheme}`);
            const ours = found.filter((v) => /paleta|st-titulek/.test(v));
            if (ours.length) { throw new Error(ours.join('; ')); }
          } else if (await p.locator('.st-titulek').isVisible()) { throw new Error('the builder shows on a phone'); }
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7310-palette-${width}-${colorScheme}.png` }); }
        }
      } finally { await ctx.close(); }
    });
  } finally {
    await page.unroute(/action=build_save(&|$)/).catch(() => {});
    await visit('/admin.php');
    page.off('dialog', onDialog);
    sql("DELETE FROM ka_stranky WHERE seo_link LIKE 'b7310%'");
  }
};
