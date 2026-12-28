// Kaleta browser steps 0560 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.9 – Ctrl+S (⌘S on a Mac) in a News item and in a collection item presses
// the button that saves and stays ("Save" of a news item since 4.7.0, "Save and continue" of a collection item): the item is saved and the form stays open. Nothing happens while the focus is outside the form, while a
// dialog is open, when the button is disabled (a published news item its author cannot save), or while the form is already
// on its way (a second press on a slow server). The site is in English.
export default async (t) => {
  const { sql, page, step, visit } = t;
  const stays = async () => { await page.waitForTimeout(700); return page.url(); };

  await step('4.0.9 news: Ctrl+S in the text editor saves the item and stays in its form; not with the focus outside the form, an open dialog or a disabled button', async () => {
    await visit('/admin.php?module=news&action=new');
    await page.fill('input[name="titulek"]', 'Shortcut B409');
    const surface = page.locator('.editor:not(.editor-maly) .editor-plocha').first();
    await surface.click();
    await page.keyboard.type('Typed before the shortcut.');
    await Promise.all([page.waitForNavigation(), page.keyboard.press('ControlOrMeta+s')]);
    const id = Number(new URL(page.url()).searchParams.get('id'));
    if (!id || !page.url().includes('action=edit')) { throw new Error(`Ctrl+S did not save and stay in the form (${page.url()})`); }
    try {
      const text = sql(`SELECT text FROM ka_novinky WHERE idc = ${id}`);
      if (!text.includes('Typed before the shortcut.')) { throw new Error(`the editor's text was not sent with Ctrl+S: ${text}`); }
      const button = page.locator('button[data-save-shortcut]');
      if ((await button.getAttribute('aria-keyshortcuts')) !== 'Control+S Meta+S') { throw new Error('the button does not announce its shortcut'); }

      // Meta+S (a Mac) from a plain field of the form saves too
      await page.fill('input[name="titulek"]', 'Shortcut B409 again');
      await Promise.all([page.waitForNavigation(), page.keyboard.press('Meta+s')]);
      if (sql(`SELECT titulek FROM ka_novinky WHERE idc = ${id}`).trim() !== 'Shortcut B409 again') { throw new Error('Meta+S did not save the title'); }

      // the focus outside the form (the page itself): nothing is sent
      const url = page.url();
      await page.fill('input[name="titulek"]', 'Not sent B409');
      await page.evaluate(() => { document.activeElement.blur(); });
      await page.keyboard.press('Control+s');
      if ((await stays()) !== url || sql(`SELECT titulek FROM ka_novinky WHERE idc = ${id}`).trim() !== 'Shortcut B409 again') { throw new Error('Ctrl+S outside the form sent it'); }

      // an open dialog (on top of the form): nothing is sent
      await page.locator('input[name="titulek"]').focus();
      await page.evaluate(() => { const d = document.createElement('dialog'); d.id = 'b409'; d.textContent = 'x'; document.body.appendChild(d); d.show(); });
      await page.locator('input[name="titulek"]').focus();
      await page.keyboard.press('Control+s');
      if ((await stays()) !== url || sql(`SELECT titulek FROM ka_novinky WHERE idc = ${id}`).trim() !== 'Shortcut B409 again') { throw new Error('Ctrl+S with an open dialog sent the form'); }
      await page.evaluate(() => { document.getElementById('b409').remove(); });

      // a disabled button (what a published item shows its author): nothing is sent, the key stays the browser's
      await page.evaluate(() => { document.querySelector('button[data-save-shortcut]').disabled = true; });
      await page.locator('input[name="titulek"]').focus();
      const prevented = await page.evaluate(() => new Promise((resolve) => {
        document.addEventListener('keydown', (e) => setTimeout(() => resolve(e.defaultPrevented), 0), { once: true });
        document.querySelector('input[name="titulek"]').dispatchEvent(new KeyboardEvent('keydown', { key: 's', ctrlKey: true, bubbles: true, cancelable: true }));
      }));
      if (prevented || (await stays()) !== url) { throw new Error('Ctrl+S on a disabled button took the key or sent the form'); }
      await page.evaluate(() => { document.querySelector('form.formular').kaletaChanged = false; }); // the typed title is left unsaved on purpose
    } finally {
      sql(`DELETE FROM ka_novinky WHERE idc = ${id}; DELETE FROM ka_novinky_koncepty WHERE idc = ${id}`);
    }
  });

  await step('4.0.9 collection item: Ctrl+S in the item form saves it and stays; the delete forms beside it are never sent', async () => {
    sql("INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('Shortcut B409', 'shortcut-b409', '[{\"klic\":\"code\",\"popisek\":\"Code\",\"typ\":\"text\"}]', 1)");
    const idk = Number(sql("SELECT idk FROM ka_kolekce WHERE seo_link = 'shortcut-b409'").trim());
    try {
      await visit(`/admin.php?module=collections&action=item&id=${idk}`);
      await page.fill('input[name="nazev"]', 'Item B409');
      await Promise.all([page.waitForNavigation(), page.keyboard.press('ControlOrMeta+s')]);
      const idp = Number(sql(`SELECT idp FROM ka_kolekce_polozky WHERE idk = ${idk} AND nazev = 'Item B409'`).trim());
      if (!idp) { throw new Error('Ctrl+S did not save the new item'); }
      if (!page.url().includes('action=item') || Number(new URL(page.url()).searchParams.get('item')) !== idp) { throw new Error(`Ctrl+S did not stay in the item's form (${page.url()})`); }
      await page.fill('input[name="nazev"]', 'Item B409 renamed');
      await Promise.all([page.waitForNavigation(), page.keyboard.press('ControlOrMeta+s')]);
      const rows = sql(`SELECT nazev FROM ka_kolekce_polozky WHERE idk = ${idk} AND smazano IS NULL`).trim();
      if (rows !== 'Item B409 renamed') { throw new Error(`the second Ctrl+S left: ${rows}`); }
    } finally {
      sql(`DELETE FROM ka_kolekce_polozky WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  });

  await step('4.0.9 collection item: a second Ctrl+S while a slow save is still on its way sends nothing – one new item, not two', async () => {
    sql("INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('Twin B409', 'twin-b409', '[{\"klic\":\"code\",\"popisek\":\"Code\",\"typ\":\"text\"}]', 1)");
    const idk = Number(sql("SELECT idk FROM ka_kolekce WHERE seo_link = 'twin-b409'").trim());
    const posts = [];
    const count = (r) => { if (r.method() === 'POST' && r.url().includes('action=save_item')) { posts.push(r.url()); } };
    // a hosting that takes its time: the save is held 1.5 s in the browser before it leaves
    const slow = async (route) => { if (route.request().method() === 'POST') { await new Promise((r) => setTimeout(r, 1500)); } await route.continue().catch(() => {}); };
    try {
      await visit(`/admin.php?module=collections&action=item&id=${idk}`);
      await page.fill('input[name="nazev"]', 'Twin B409');
      page.on('request', count);
      await page.route(/action=save_item/, slow);
      const navigated = page.waitForNavigation();
      await page.keyboard.press('ControlOrMeta+s');
      await page.waitForTimeout(250);
      await page.keyboard.press('ControlOrMeta+s');
      await navigated;
      await page.unroute(/action=save_item/, slow);
      page.off('request', count);
      const rows = sql(`SELECT COUNT(*) FROM ka_kolekce_polozky WHERE idk = ${idk}`).trim();
      if (posts.length !== 1 || rows !== '1') { throw new Error(`two presses sent ${posts.length} saves and left ${rows} items`); }
      // back on the saved item's form the shortcut works again
      await page.fill('input[name="nazev"]', 'Twin B409 renamed');
      await Promise.all([page.waitForNavigation(), page.keyboard.press('ControlOrMeta+s')]);
      if (sql(`SELECT nazev FROM ka_kolekce_polozky WHERE idk = ${idk}`).trim() !== 'Twin B409 renamed') { throw new Error('Ctrl+S on the saved item\'s form did not save'); }
    } finally {
      page.off('request', count);
      await page.unroute(/action=save_item/, slow).catch(() => {});
      sql(`DELETE FROM ka_kolekce_polozky WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  });
};
