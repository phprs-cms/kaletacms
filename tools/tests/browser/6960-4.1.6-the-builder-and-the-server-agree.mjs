// Kaleta browser steps 6960 (tools/test-browser.mjs; tools/tests/README.md). 4.1.6: a conflict that Publish finds – "Overwrite
// with mine" sends this editor's build although it was saved before the other change, so the next Publish puts it on the site.
export default async (t) => {
  const { page, sql, step, visit, builderReady, builderSaved } = t;
  const build = (text) => JSON.stringify({ v: 1, deti: [{ id: 's6961', typ: 'sekce', znacka: 'section', deti: [{ id: 'n6961', typ: 'nadpis', znacka: 'h1', obsah: { text } }] }] });
  await step('4.1.6 builder: "Overwrite with mine" after a conflict on Publish saves and publishes this version', async () => {
    const id = sql(`DELETE FROM ka_stranky WHERE seo_link = 'b6961'; INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('b6961', 'Conflict 6961', '', 0, 1, '${build('Start')}'); SELECT LAST_INSERT_ID()`).trim();
    const heading = (column) => sql(`SELECT JSON_UNQUOTE(JSON_EXTRACT(${column}, '$.deti[0].deti[0].obsah.text')) FROM ka_stranky WHERE ids = ${id}`).trim();
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${id}#element=n6961`);
      await builderReady();
      const field = page.locator('.st-pravy .st-pole', { hasText: 'Text' }).locator('textarea, [contenteditable], input[type="text"]').first();
      await field.fill('Mine 6961');
      await field.blur();
      await builderSaved();
      if (heading('stavba_koncept') !== 'Mine 6961') { throw new Error(`the draft holds “${heading('stavba_koncept')}”`); }
      sql(`UPDATE ka_stranky SET stavba_koncept = REPLACE(stavba_koncept, 'Mine 6961', 'Theirs 6961') WHERE ids = ${id}`); // somebody else's later save
      const publish = page.locator('.st-lista button', { hasText: /^Publish/ }).first();
      await publish.click();
      await page.locator('dialog.st-dialog button', { hasText: 'Overwrite with mine' }).click();
      await builderSaved();
      if (heading('stavba_koncept') !== 'Mine 6961') { throw new Error(`“Draft saved”, but the draft holds “${heading('stavba_koncept')}”`); }
      await publish.click();
      await page.waitForFunction(() => /^Published/.test((document.querySelector('.st-stav') || {}).textContent || ''), null, { timeout: 10000 });
      if (heading('stavba') !== 'Mine 6961') { throw new Error(`the site shows “${heading('stavba')}”`); }
    } finally {
      await visit('/admin.php');
      sql(`DELETE FROM ka_stranky WHERE seo_link = 'b6961'`);
    }
  });

  // 4.1.6: a text over the limit of its field – once the field is left the builder shows what the server stored and says why;
  // leaving the field by a click does not swallow the click
  const cutBuild = JSON.stringify({ v: 1, deti: [{ id: 's6962', typ: 'sekce', znacka: 'section', deti: [{ id: 'n6962', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Start' } }] }] });
  await step('4.1.6 builder: a heading cut to the limit is shown as stored, with a note, and the click that left the field works', async () => {
    const id = sql(`DELETE FROM ka_stranky WHERE seo_link = 'b6962'; INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('b6962', 'Cut 6962', '', 0, 1, '${cutBuild}'); SELECT LAST_INSERT_ID()`).trim();
    const stored = () => sql(`SELECT JSON_UNQUOTE(JSON_EXTRACT(stavba_koncept, '$.deti[0].deti[0].obsah.text')) FROM ka_stranky WHERE ids = ${id}`).trim();
    const read = (field) => field.evaluate((n) => ('value' in n ? n.value : n.textContent).trim());
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${id}#element=n6962`);
      await builderReady();
      const field = page.locator('.st-pravy .st-pole', { hasText: 'Text' }).locator('textarea, [contenteditable], input[type="text"]').first();
      const long = 'word '.repeat(240) + 'END';
      await field.fill(long);
      await builderSaved(); // the focus is still in the field: nothing is taken from under the cursor
      if ((await read(field)) !== long) { throw new Error('the text changed while the cursor was in the field'); }
      const tab = page.locator('.st-pravy [role="tab"]').nth(1);
      await tab.click();
      if ((await tab.getAttribute('aria-selected')) !== 'true') { throw new Error('the click that left the field did not open the tab'); }
      await page.locator('.st-pravy [role="tab"]').first().click();
      await builderSaved();
      const [shown, kept] = [await read(field), stored()];
      if (shown !== kept || shown.endsWith('END')) { throw new Error(`the editor shows ${shown.length} characters, the draft has ${kept.length}`); }
      await page.locator('.st-pravy .st-chyba-pole', { hasText: 'the end was left out' }).waitFor({ timeout: 3000 });
      const status = await page.locator('.st-stav').first().textContent();
      if (!/warnings/.test(status)) { throw new Error(`the bar says “${status}”`); }
      // with the Style tab open (it adds an empty style to the element) the save settles too, it does not repeat for ever
      await field.fill(long);
      await tab.click();
      await builderSaved();
      let saves = 0;
      const count = (q) => { if (q.url().includes('action=build_save')) { saves++; } };
      page.on('request', count);
      await page.waitForTimeout(2000);
      page.off('request', count);
      if (saves > 1) { throw new Error(`${saves} saves in two seconds without a change`); }
      await builderSaved();
      await page.locator('.st-pravy [role="tab"]').first().click();
      await field.fill('Short 6962');
      await field.blur();
      await builderSaved();
      if (stored() !== 'Short 6962' || await page.locator('.st-pravy .st-chyba-pole').count()) { throw new Error('the next save does not settle'); }
    } finally {
      await visit('/admin.php');
      sql(`DELETE FROM ka_stranky WHERE seo_link = 'b6962'`);
    }
  });

  // 4.1.6: a shared class somebody else changed after this builder had loaded it – the editor asks instead of overwriting it
  await step('4.1.6 builder: a class changed by somebody else meanwhile – load the newer one, or overwrite it on purpose', async () => {
    const classBuild = JSON.stringify({ v: 1, deti: [{ id: 's6965', typ: 'sekce', znacka: 'section', deti: [{ id: 'n6965', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Class' }, tridy: ['b6965'] }] }] });
    const id = sql(`DELETE FROM ka_stranky WHERE seo_link = 'b6965'; DELETE FROM ka_tridy WHERE nazev = 'b6965'; INSERT INTO ka_tridy (nazev, styl, css) VALUES ('b6965', '{}', '');
      INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('b6965', 'Class 6965', '', 0, 1, '${classBuild}'); SELECT LAST_INSERT_ID()`).trim();
    // a save of the class from elsewhere: the request of another editor, without the version this page knows
    const save = (css) => page.evaluate(async (css) => {
      const D = JSON.parse(document.getElementById('stavitel-data').textContent);
      const f = new FormData();
      f.append('_csrf', document.querySelector('input[name="_csrf"]').value);
      f.append('name', 'b6965'); f.append('styl', '{}'); f.append('css', css);
      return (await (await fetch(D.adresy.trida, { method: 'POST', body: f, credentials: 'same-origin' })).json()).tridy.b6965.css;
    }, css);
    const stored = () => JSON.parse(sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'look_draft'").trim().replaceAll('\\\\', '\\')).classes.b6965.css;
    const status = (text) => page.waitForFunction((text) => ((document.querySelector('.st-stav') || {}).textContent || '').includes(text), text, { timeout: 10000 });
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${id}#element=n6965`);
      await builderReady();
      await page.locator('.st-pravy [role="tab"]', { hasText: 'Advanced' }).click();
      await page.locator('.st-pravy a', { hasText: '.b6965' }).click();
      const css = page.locator('.st-pravy textarea[placeholder^="transition"]');
      await css.waitFor({ timeout: 5000 });
      // own saves one after another never conflict
      await css.pressSequentially('opacity: .9;'); await status('Class saved');
      await css.fill('opacity: .8;'); await page.waitForTimeout(900); await status('Class saved');
      if (await page.locator('dialog.st-dialog[open]').count()) { throw new Error('the editor conflicts with itself'); }
      await save('letter-spacing: 1px;');
      await css.fill('opacity: .7;');
      const dialog = page.locator('dialog.st-dialog[open]', { hasText: 'Somebody else has changed this class' });
      await dialog.waitFor({ timeout: 5000 });
      if (!stored().includes('letter-spacing')) { throw new Error('the other change is gone before the answer'); }
      await dialog.locator('button', { hasText: 'Load newer' }).click();
      await page.waitForFunction(() => /letter-spacing/.test((document.querySelector('.st-pravy textarea[placeholder^="transition"]') || {}).value || ''), null, { timeout: 5000 });
      await save('letter-spacing: 2px;');
      await css.fill('opacity: .6;');
      await dialog.waitFor({ timeout: 5000 });
      await dialog.locator('button', { hasText: 'Overwrite with mine' }).click();
      await status('Class saved');
      if (!/^opacity/.test(stored())) { throw new Error(`the class holds “${stored()}”`); }
    } finally {
      await visit('/admin.php');
      sql("DELETE FROM ka_stranky WHERE seo_link = 'b6965'; DELETE FROM ka_tridy WHERE nazev = 'b6965'; DELETE FROM ka_nastaveni WHERE promenna = 'look_draft'");
    }
  });
};
