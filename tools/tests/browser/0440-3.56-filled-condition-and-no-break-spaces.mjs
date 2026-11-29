// Kaleta browser steps 0440 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 3.56 – collection pages without holes: Advanced → Display conditions of an item
// template offers "Show only when filled" with the collection's fields; a ticked field hides the element on the page of an
// item where it is empty while the canvas keeps showing it, and a key set elsewhere (Claude) stays as an extra checked box
// (A4). The admin text editor: typed spaces, a double space and a space at the end of a paragraph store no non-breaking
// space, an existing "v&nbsp;Praze" survives while its paragraph is not typed into (B2); nor does typing past italic, bold or a link, or a
// paste after a typed space (3.56 review). The browser site is installed in English.
export default async (t) => {
  const { BASE, SHOTS, sql, browser, page, watch, canvas, builderReady, builderSaved, step, visit, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $app->applyTimezone(); $db = $app->db(); ${code}`], { cwd: WEB_DIR, encoding: 'utf8' });
  const until = async (fn, what, ms = 8000) => { const end = Date.now() + ms; for (;;) { const v = await fn(); if (v) { return v; } if (Date.now() > end) { throw new Error(what); } await page.waitForTimeout(150); } };

  await step('3.56 A4: "Show only when filled" in an item template – the fields to tick, the canvas keeps the element, the empty item\'s page leaves it out; a key set by Claude stays', async () => {
    if (!WEB_DIR) { throw new Error('WEB_DIR is not set (tools/test-browser.sh)'); }
    sql("DELETE FROM ka_kolekce WHERE seo_link = 'contacts-b356'");
    sql("INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('Contacts B356', 'contacts-b356', '[{\"klic\":\"telefon\",\"popisek\":\"Phone\",\"typ\":\"text\"},{\"klic\":\"skupina\",\"popisek\":\"Group\",\"typ\":\"text\"}]', 1);"
      + " INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi) SELECT idk, 'Anna B356', 'anna-b356', '{\"telefon\":\"123 456\"}', NOW(), 1, 1 FROM ka_kolekce WHERE seo_link = 'contacts-b356';"
      + " INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi) SELECT idk, 'Bob B356', 'bob-b356', '{\"telefon\":\"\"}', NOW(), 1, 2 FROM ka_kolekce WHERE seo_link = 'contacts-b356'");
    const idk = Number(sql("SELECT idk FROM ka_kolekce WHERE seo_link = 'contacts-b356'").trim());
    // the item template: a heading with the phone, and one whose condition Claude set on a built-in key the editor does not list
    php(`[$b] = Kaleta\\Builder\\Build::sanitize(['v' => 1, 'deti' => [['id' => 's356', 'typ' => 'sekce', 'deti' => [
      ['id' => 'h356a', 'typ' => 'nadpis', 'obsah' => ['text' => 'Phone line B356: {{telefon}}']],
      ['id' => 'h356b', 'typ' => 'nadpis', 'obsah' => ['text' => 'Detail B356'], 'podminky' => ['vyplneno' => ['url']]]]]]]);
      $j = json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      $db->run('UPDATE {kolekce} SET stavba = ?, stavba_koncept = ? WHERE idk = ?', [$j, $j, ${idk}]);`);
    try {
      await visit(`/admin.php?module=collections&action=builder&id=${idk}`);
      await builderReady();
      await canvas().locator('h2', { hasText: 'Phone line B356' }).first().click();
      await page.getByRole('tab', { name: 'Advanced' }).first().click();
      const block = page.locator('.st-panel .st-pole', { has: page.locator('span', { hasText: /^Show only when filled \(any of the checked fields\)$/ }) });
      await block.waitFor();
      const offered = await block.locator('label.st-zaskrt').allTextContents();
      if (offered.map((s) => s.trim()).join('|') !== 'Name|Phone|Group') { throw new Error(`the block offers ${JSON.stringify(offered)} – Name, Phone and Group expected`); }
      if (await block.locator('input:checked').count()) { throw new Error('a field is ticked before anything was chosen'); }
      if (SHOTS) { await page.locator('.st-pravy').screenshot({ path: `${SHOTS}/440-filled-condition.png` }); }
      await block.locator('label.st-zaskrt', { hasText: 'Phone' }).locator('input').check();
      await builderSaved();
      const draftConditions = (i) => JSON.stringify(JSON.parse(sql(`SELECT stavba_koncept FROM ka_kolekce WHERE idk = ${idk}`)).deti[0].deti[i].podminky || {});
      await until(() => draftConditions(0) === '{"vyplneno":["telefon"]}', 'ticking Phone did not save the condition in the draft');
      if (!(await canvas().locator('h2', { hasText: 'Phone line B356' }).first().isVisible())) { throw new Error('the canvas hides the element with the condition'); }
      // the heading Claude gave a condition on "url": an extra checked box, kept when the other heading changes
      await canvas().locator('h2', { hasText: 'Detail B356' }).first().click();
      await page.getByRole('tab', { name: 'Advanced' }).first().click();
      await block.waitFor();
      const extra = block.locator('input[value="url"]');
      if ((await extra.count()) !== 1 || !(await extra.isChecked())) { throw new Error('the key "url" set elsewhere is not shown as a checked box'); }
      await block.locator('label.st-zaskrt', { hasText: 'Group' }).locator('input').check();
      await builderSaved();
      await until(() => draftConditions(1) === '{"vyplneno":["url","skupina"]}', 'the editor dropped the "url" key or did not add Group');
      // publish (the pre-publish check may ask first) and look at the two item pages as a visitor
      await page.locator('.st-lista button.st-tl-hlavni').click();
      const anyway = page.locator('dialog[open] .st-tl-hlavni');
      if (await anyway.waitFor({ timeout: 1500 }).then(() => true, () => false)) { await anyway.click(); }
      await until(() => (sql(`SELECT stavba FROM ka_kolekce WHERE idk = ${idk}`).match(/vyplneno/g) || []).length === 2, 'the template was not published with both conditions');
      const visitor = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
      const v = await visitor.newPage();
      watch(v);
      try {
        await v.goto(`${BASE}/contacts-b356/anna-b356`, { waitUntil: 'networkidle' });
        if (!(await v.locator('h2', { hasText: 'Phone line B356: 123 456' }).count())) { throw new Error('Anna\'s page (phone filled) has no phone heading'); }
        await v.goto(`${BASE}/contacts-b356/bob-b356`, { waitUntil: 'networkidle' });
        if (await v.locator('h2', { hasText: 'Phone line B356' }).count()) { throw new Error('Bob\'s page (empty phone) shows the phone heading'); }
        if (!(await v.locator('h2', { hasText: 'Detail B356' }).count())) { throw new Error('the heading shown when the item has a page ("url") is missing'); }
        if (/\{\{/.test(await v.content())) { throw new Error('an item page prints a bare {{placeholder}}'); }
      } finally {
        await visitor.close();
      }
    } finally {
      sql(`DELETE FROM ka_stavba_revize WHERE cast LIKE 'kolekce:${idk}%'; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  });

  await step('3.56 review: inside a Collection list of categories "Show only when filled" offers the category\'s fields, not the items\'', async () => {
    sql("DELETE FROM ka_kolekce WHERE seo_link = 'kinds-b356'");
    sql("INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('Kinds B356', 'kinds-b356', '[{\"klic\":\"telefon\",\"popisek\":\"Phone\",\"typ\":\"text\"}]', 1);"
      + " INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi) SELECT idk, 'Item B356', 'item-b356', '{}', NOW(), 1, 1 FROM ka_kolekce WHERE seo_link = 'kinds-b356'");
    const idk = Number(sql("SELECT idk FROM ka_kolekce WHERE seo_link = 'kinds-b356'").trim());
    php(`Kaleta\\Builder\\CollectionCategories::save($db, ${idk}, null, '', ['name' => 'Kind A', 'slug' => 'kind-a']);
      [$b] = Kaleta\\Builder\\Build::sanitize(['v' => 1, 'deti' => [['id' => 'k356', 'typ' => 'kolekce', 'obsah' => ['kolekce' => 'kinds-b356', 'zdroj' => 'kategorie'], 'deti' => [
        ['id' => 'h356k', 'typ' => 'nadpis', 'obsah' => ['text' => 'Kind B356: {{nazev}}']]]]]]);
      $j = json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      $db->run('UPDATE {kolekce} SET stavba = ?, stavba_koncept = ? WHERE idk = ?', [$j, $j, ${idk}]);`);
    try {
      await visit(`/admin.php?module=collections&action=builder&id=${idk}`);
      await builderReady();
      await canvas().locator('h2', { hasText: 'Kind B356' }).first().click();
      await page.getByRole('tab', { name: 'Advanced' }).first().click();
      const block = page.locator('.st-panel .st-pole', { has: page.locator('span', { hasText: /^Show only when filled \(any of the checked fields\)$/ }) });
      await block.waitFor();
      const offered = (await block.locator('label.st-zaskrt').allTextContents()).map((x) => x.trim()).join('|');
      if (offered !== 'Name|Category description|Image|Parent category|Parent category page') { throw new Error(`a list of categories offers ${offered}`); }
    } finally {
      sql(`DELETE FROM ka_collection_category_texts WHERE category_id IN (SELECT id FROM ka_collection_categories WHERE idk = ${idk}); DELETE FROM ka_collection_categories WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  });

  await step('3.56 B2: the admin text editor stores no non-breaking space from typing (spaces, a double space, a space at the end) and keeps an existing "v&nbsp;Praze"', async () => {
    const text = (id) => sql(`SELECT text FROM ka_novinky WHERE idc = ${id}`).replace(/\n$/, '');
    const surface = () => page.locator('.editor:not(.editor-maly) .editor-plocha').first();
    const save = async () => { await Promise.all([page.waitForNavigation(), page.locator('button[name="po_ulozeni"][value="zustat"]').click()]); };
    await visit('/admin.php?module=news&action=new');
    await page.fill('input[name="titulek"]', 'Spaces B356');
    await surface().click();
    await page.keyboard.type('a b c');
    await page.keyboard.press('Enter');
    await page.keyboard.type('d  e');
    await page.keyboard.press('Enter');
    await page.keyboard.type('f ');
    await save();
    const id = Number(new URL(page.url()).searchParams.get('id'));
    if (!id) { throw new Error(`the news item was not saved (${page.url()})`); }
    try {
      const typed = text(id);
      if (/&nbsp;| /.test(typed)) { throw new Error(`typing stored a non-breaking space: ${typed}`); }
      if (!typed.includes('a b c')) { throw new Error(`the typed text is not stored as typed: ${typed}`); }
      // an existing no-break space between two words survives loading and saving while its text is not typed into; in the
      // text typed into they become spaces, as before 3.56 (review 2: no rule tells typing debris from an intended one)
      sql(`UPDATE ka_novinky SET text = '<p>Sklad v&nbsp;Praze, balík 10&nbsp;kg.</p><p>Druhý 5&nbsp;kg.</p>' WHERE idc = ${id}`);
      sql(`DELETE FROM ka_novinky_koncepty WHERE idc = ${id}`); // a server draft of the first save must not stand in for the stored text
      await visit(`/admin.php?module=news&action=edit&id=${id}`);
      await surface().click();
      await page.keyboard.press('Control+End');
      await page.keyboard.press('Meta+ArrowDown');
      await page.keyboard.press('End');
      await page.keyboard.type(' Ok');
      await save();
      const kept = text(id);
      if (!kept.includes('v&nbsp;Praze') || !kept.includes('10&nbsp;kg')) { throw new Error(`the no-break spaces between words were lost: ${kept}`); }
      if (!/kg\. Ok<\/p>|kg\.\s+Ok/.test(kept) || /kg\.(&nbsp;| )Ok/.test(kept)) { throw new Error(`the typed space after the text is stored as a non-breaking space: ${kept}`); }
    } finally {
      sql(`DELETE FROM ka_novinky WHERE idc = ${id}`);
    }
  });

  await step('3.56 review: typing past italic and bold from the toolbar, past the end of a link and pasting after a typed space stores no non-breaking space', async () => {
    const text = (id) => sql(`SELECT text FROM ka_novinky WHERE idc = ${id}`).replace(/\n$/, '');
    const editor = page.locator('.editor:not(.editor-maly)').first();
    const surface = () => editor.locator('.editor-plocha');
    const save = async () => { await Promise.all([page.waitForNavigation(), page.locator('button[name="po_ulozeni"][value="zustat"]').click()]); };
    await visit('/admin.php?module=news&action=new');
    await page.fill('input[name="titulek"]', 'Seams B356');
    await surface().click();
    await page.keyboard.type('one ');
    await editor.locator('button[title^="Italic"]').click();
    await page.keyboard.type('two');
    await editor.locator('button[title^="Italic"]').click();
    await page.keyboard.type(' three');
    await page.keyboard.press('Enter');
    await editor.locator('button[title^="Bold"]').click();
    await page.keyboard.type('Pozor');
    await editor.locator('button[title^="Bold"]').click();
    await page.keyboard.type(' na zmenu.');
    await page.keyboard.press('Enter');
    await page.keyboard.type('Price ');
    // a paste of HTML after the typed space (the editor's own paste handler: insertHTML of the cleaned HTML)
    await surface().evaluate((el) => {
      const data = new DataTransfer();
      data.setData('text/html', '<span>10 kg</span>');
      data.setData('text/plain', '10 kg');
      el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    });
    await save();
    const id = Number(new URL(page.url()).searchParams.get('id'));
    if (!id) { throw new Error(`the news item was not saved (${page.url()})`); }
    try {
      const typed = text(id);
      if (/&nbsp;|\u00a0/.test(typed)) { throw new Error(`typing at a formatting or paste seam stored a non-breaking space: ${typed}`); }
      if (!/one <(i|em)>two<\/(i|em)> three/.test(typed) || !/<(b|strong)>Pozor<\/(b|strong)> na zmenu\./.test(typed) || !typed.includes('Price 10 kg')) { throw new Error(`the typed text is not stored as typed: ${typed}`); }
      // past the end of an existing link
      sql(`UPDATE ka_novinky SET text = '<p>see <a href="/x">link</a></p>' WHERE idc = ${id}`);
      sql(`DELETE FROM ka_novinky_koncepty WHERE idc = ${id}`);
      await visit(`/admin.php?module=news&action=edit&id=${id}`);
      await surface().click();
      await page.keyboard.press('Control+End');
      await page.keyboard.press('Meta+ArrowDown');
      await page.keyboard.press('End');
      await page.keyboard.type(' more text');
      await save();
      const linked = text(id);
      if (/&nbsp;|\u00a0/.test(linked) || !/<\/a> more text/.test(linked)) { throw new Error(`typing past the end of a link stored a non-breaking space: ${linked}`); }
    } finally {
      sql(`DELETE FROM ka_novinky WHERE idc = ${id}`);
    }
  });

  await step('3.56 review 2: a paragraph pasted after a typed space keeps the words apart, undo brings the typed space back, the loaded no-break spaces beside bold or a link stay – in the editor and on the canvas', async () => {
    const text = (id) => sql(`SELECT text FROM ka_novinky WHERE idc = ${id}`).replace(/\n$/, '');
    const editor = page.locator('.editor:not(.editor-maly)').first();
    const surface = () => editor.locator('.editor-plocha');
    const save = async () => { await Promise.all([page.waitForNavigation(), page.locator('button[name="po_ulozeni"][value="zustat"]').click()]); };
    const pasteInto = (locator, html, plain) => locator.evaluate((el, [h, p]) => {
      const data = new DataTransfer();
      if (h) { data.setData('text/html', h); }
      data.setData('text/plain', p);
      el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    }, [html, plain]);
    const undo = process.platform === 'darwin' ? 'Meta+z' : 'Control+z';
    await visit('/admin.php?module=news&action=new');
    await page.fill('input[name="titulek"]', 'Paste B356');
    await surface().click();
    await page.keyboard.type('Cost ');
    await pasteInto(surface(), null, '5 kg');
    await page.keyboard.press(undo);
    const undone = await surface().innerHTML();
    if (!/Cost(&nbsp;| )<\/p>|Cost(&nbsp;| )$/.test(undone)) { throw new Error(`undo after a paste did not bring back the typed space: ${undone}`); }
    await page.keyboard.press('End');
    await page.keyboard.press('Enter');
    await page.keyboard.type('Price ');
    // a paragraph from Word: the browser merges it into the current paragraph
    await pasteInto(surface(), '<p class="MsoNormal">10 kg</p>', '10 kg');
    await save();
    const id = Number(new URL(page.url()).searchParams.get('id'));
    if (!id) { throw new Error(`the news item was not saved (${page.url()})`); }
    try {
      const pasted = text(id);
      if (/Price10/.test(pasted) || !/Price( |&nbsp;)10 kg/.test(pasted)) { throw new Error(`a pasted paragraph fused with the typed word: ${pasted}`); }
      // no-break spaces written by MCP or an import beside bold and a link survive a click into the editor and out; the text
      // pasted into becomes ordinary spaces
      sql(`UPDATE ka_novinky SET text = '<p>v&nbsp;<strong>Praze</strong> a k&nbsp;<a href="/y">nám</a></p><p>10&nbsp;kg</p>' WHERE idc = ${id}`);
      sql(`DELETE FROM ka_novinky_koncepty WHERE idc = ${id}`);
      await visit(`/admin.php?module=news&action=edit&id=${id}`);
      await surface().click();
      await page.locator('input[name="titulek"]').click();
      await surface().evaluate((el) => {
        const t = el.querySelectorAll('p')[1].firstChild;
        el.focus();
        document.getSelection().collapse(t, 3);
      });
      await pasteInto(surface(), null, 'až 20 ');
      await save();
      const kept = text(id);
      if (!kept.includes('v&nbsp;<strong>Praze</strong>') || !kept.includes('k&nbsp;<a href="/y">nám</a>')) { throw new Error(`a loaded no-break space beside bold or a link was lost: ${kept}`); }
      if (!kept.includes('10 až 20')) { throw new Error(`the text pasted into kept a no-break space: ${kept}`); }
    } finally {
      sql(`DELETE FROM ka_novinky WHERE idc = ${id}`);
    }

    // the builder's canvas: a double-click and a click away change nothing; a paragraph pasted after a typed space keeps the words apart
    sql("DELETE FROM ka_stranky WHERE seo_link = 'paste-b356'");
    const build = JSON.stringify({ v: 1, deti: [{ id: 'tx356a', typ: 'text', obsah: { html: '<p>v&nbsp;<strong>Praze</strong> a k&nbsp;<a href="/y">nám</a></p>' } }, { id: 'tx356b', typ: 'text', obsah: { html: '<p>Start</p>' } }] }).replace(/'/g, "''");
    sql(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba, stavba_koncept) VALUES ('paste-b356', 'Paste B356', '', 0, 0, '${build}', '${build}')`);
    const ids = Number(sql("SELECT ids FROM ka_stranky WHERE seo_link = 'paste-b356'").trim());
    const draft = () => JSON.parse(sql(`SELECT stavba_koncept FROM ka_stranky WHERE ids = ${ids}`)).deti.map((p) => p.obsah.html);
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${ids}`);
      await builderReady();
      const first = canvas().locator('[data-ka-id="tx356a"]');
      await first.dblclick();
      await first.evaluate((node) => node.blur());
      await page.waitForTimeout(1200);
      if (draft()[0] !== '<p>v&nbsp;<strong>Praze</strong> a k&nbsp;<a href="/y">nám</a></p>') { throw new Error(`a double-click and a click away rewrote the text: ${draft()[0]}`); }
      const second = canvas().locator('[data-ka-id="tx356b"]');
      await second.dblclick();
      await second.evaluate((node) => {
        const t = node.querySelector('p').firstChild;
        node.ownerDocument.getSelection().collapse(t, t.data.length);
      });
      await page.keyboard.type(' ');
      await pasteInto(second, '<p>10 kg</p>', '10 kg');
      await second.evaluate((node) => node.blur());
      await builderSaved();
      await until(() => draft()[1] !== '<p>Start</p>', 'the canvas paste was not saved to the draft');
      if (/Start10/.test(draft()[1]) || !/Start( |&nbsp;)10 kg/.test(draft()[1])) { throw new Error(`a paragraph pasted on the canvas fused with the typed word: ${draft()[1]}`); }
    } finally {
      sql(`DELETE FROM ka_stavba_revize WHERE ids = ${ids}; DELETE FROM ka_stranky WHERE ids = ${ids}`);
    }
  });
};
