// Kaleta browser steps 6961 (tools/test-browser.mjs; tools/tests/README.md). 4.1.6: a conflict that Publish finds – "Overwrite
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
};
