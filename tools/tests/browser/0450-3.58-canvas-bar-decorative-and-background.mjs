// Kaleta browser steps 0450 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 3.58 – images and editing text: the formatting bar of a text edited on the canvas
// (bold, link through the editor's dialog, Escape, highlight on a heading, none on a button) and the panel editor in the
// builder's font while the news editor keeps its serif (B); the background position in the style panel and the switch
// Decorative image hiding alt, with the pre-publish check of a decorative image that is a link (A). The site is in English.
export default async (t) => {
  const { SHOTS, sql, page, liveCanvas, builderReady, builderSaved, step, visit } = t;
  const until = async (fn, what, ms = 8000) => { const end = Date.now() + ms; for (;;) { const v = await fn(); if (v) { return v; } if (Date.now() > end) { throw new Error(what); } await page.waitForTimeout(150); } };
  // a build inserted through the mysql client keeps its backslashes doubled; a value is read back through JSON_EXTRACT
  const insertPage = (slug, title, build) => {
    const json = JSON.stringify(build).replace(/\\/g, '\\\\').replace(/'/g, "''");
    sql(`DELETE FROM ka_stranky WHERE seo_link = '${slug}'`);
    sql(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba, stavba_koncept) VALUES ('${slug}', '${title}', '', 0, 0, '${json}', '${json}')`);
    return Number(sql(`SELECT ids FROM ka_stranky WHERE seo_link = '${slug}'`).trim());
  };
  const draftValue = (ids, path) => sql(`SELECT JSON_UNQUOTE(JSON_EXTRACT(stavba_koncept, '${path}')) FROM ka_stranky WHERE ids = ${ids}`).replace(/\n$/, '');
  const element = (id, typ, obsah, znacka) => ({ id, typ, obsah, znacka, styl: {}, tridy: [], deti: [] });
  // selects the given word inside the element being edited on the canvas
  const selectWord = (locator, word) => locator.evaluate((node, w) => {
    const walker = node.ownerDocument.createTreeWalker(node, NodeFilter.SHOW_TEXT);
    for (let t = walker.nextNode(); t; t = walker.nextNode()) {
      const at = t.data.indexOf(w);
      if (at >= 0) { const r = node.ownerDocument.createRange(); r.setStart(t, at); r.setEnd(t, at + w.length); const s = node.ownerDocument.getSelection(); s.removeAllRanges(); s.addRange(r); return true; }
    }
    return false;
  }, word);
  const bar = () => liveCanvas().locator('#ka-st-format');
  const barShown = (what) => bar().waitFor({ state: 'visible', timeout: 5000 }).catch(async () => {
    const seen = await liveCanvas().locator('body').evaluate((b) => [b.ownerDocument.activeElement.tagName, !!b.querySelector('[contenteditable]'), b.ownerDocument.getSelection().toString(), document.activeElement && document.activeElement.tagName]).catch((e) => String(e));
    throw new Error(`the formatting bar did not show ${what} (${JSON.stringify(seen)})`);
  });

  await step('3.58 B2–B4: the canvas formatting bar – bold, a link through the dialog, Escape closes the bar then the edit, highlight on a heading, none on a button', async () => {
    const ids = insertPage('canvas-bar-b358', 'Canvas bar B358', { v: 1, deti: [
      element('h358', 'nadpis', { text: 'Heading words here' }, 'h2'),
      element('t358', 'text', { html: '<p>Some plain words to format.</p>' }, 'div'),
      element('b358', 'tlacitko', { text: 'Button text', odkaz: '/contact' }, 'a'),
      element('h358a', 'nadpis', { text: 'Our <a href="/x">services</a>' }, 'h2')] });
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${ids}`);
      await builderReady();
      const text = liveCanvas().locator('[data-ka-id="t358"]');
      await text.dblclick();
      await selectWord(text, 'plain');
      await barShown('over a selected word of a Text');
      const labels = await bar().locator('button').evaluateAll((b) => b.map((x) => x.dataset.format).join(','));
      if (labels !== 'bold,italic,link,clear') { throw new Error(`a Text's bar offers ${labels}`); }
      // the bar keeps a readable size on the scaled-down canvas (it is drawn inside the 1280 px page)
      const width = await bar().evaluate((b) => b.getBoundingClientRect().width * (b.ownerDocument.defaultView.frameElement.getBoundingClientRect().width / b.ownerDocument.defaultView.frameElement.clientWidth));
      if (width < 110 || width > 260) { throw new Error(`the bar is ${Math.round(width)} px wide on screen – the canvas zoom is not undone`); }
      if (SHOTS) { await page.locator('.st-platno').screenshot({ path: `${SHOTS}/450-canvas-bar.png` }); }
      await bar().locator('[data-format="bold"]').click();
      if ((await text.getAttribute('contenteditable')) === null) { throw new Error('a click on the bar ended the edit'); }
      // a link through the editor's dialog: the edit holds while the dialog is open, the link lands on the selected word
      await selectWord(text, 'words');
      await barShown('over the second selection');
      await bar().locator('[data-format="link"]').click();
      const dialog = page.locator('dialog.odkaz-okno[open]');
      await dialog.waitFor({ timeout: 5000 }).catch(() => { throw new Error('the link button did not open the link dialog'); });
      if ((await text.getAttribute('contenteditable')) === null) { throw new Error('opening the link dialog ended the canvas edit'); }
      await dialog.locator('input[name="adresa"]').fill('/contact-b358');
      await dialog.locator('button[value="ok"]').click();
      await dialog.waitFor({ state: 'detached' }).catch(() => dialog.waitFor({ state: 'hidden' }));
      // the dialog's close event inserts the link (and puts the caret after it) a moment later
      await until(async () => (await text.locator('a[href="/contact-b358"]').count()) === 1, 'the link did not land in the edited text');
      if ((await text.getAttribute('contenteditable')) === null) { throw new Error('closing the link dialog ended the canvas edit'); }
      // Escape: the bar first, the edit second
      await selectWord(text, 'format');
      await barShown('for Escape');
      await page.keyboard.press('Escape');
      await bar().waitFor({ state: 'hidden', timeout: 5000 }).catch(() => { throw new Error('Escape did not close the bar'); });
      if ((await text.getAttribute('contenteditable')) === null) { throw new Error('the first Escape ended the edit instead of closing the bar'); }
      await page.keyboard.press('Escape');
      await until(async () => (await text.getAttribute('contenteditable')) === null, 'the second Escape did not end the edit');
      await builderSaved();
      const html = await until(() => { const h = draftValue(ids, '$.deti[1].obsah.html'); return /href/.test(h) ? h : null; }, 'the formatted text was not saved to the draft');
      if (!/<(strong|b)>plain<\/(strong|b)>/.test(html) || !/<a href="\/contact-b358">words<\/a>/.test(html)) { throw new Error(`the draft does not hold the bold word and the link: ${html}`); }

      // Ctrl+B and the highlight on a heading
      const heading = liveCanvas().locator('[data-ka-id="h358"]');
      await heading.dblclick();
      await selectWord(heading, 'words');
      await barShown('over a heading word');
      if (!(await bar().locator('[data-format="mark"]').count())) { throw new Error('a heading\'s bar has no highlight'); }
      await bar().locator('[data-format="mark"]').click();
      await selectWord(heading, 'here');
      await page.keyboard.press('Control+b');
      await heading.evaluate((node) => node.blur());
      await builderSaved();
      const title = await until(() => { const h = draftValue(ids, '$.deti[0].obsah.text'); return /mark/.test(h) ? h : null; }, 'the highlighted heading was not saved');
      if (!/<mark>words<\/mark>/.test(title) || !/<(strong|b)>here<\/(strong|b)>/.test(title)) { throw new Error(`the heading lost its highlight or bold: ${title}`); }

      // 3.58 review: bold over a whole heading holding a link wraps through the DOM – the link survives inside the <strong>
      const linked = liveCanvas().locator('[data-ka-id="h358a"]');
      await linked.dblclick();
      await linked.evaluate((node) => { const r = node.ownerDocument.createRange(); r.selectNodeContents(node); const s = node.ownerDocument.getSelection(); s.removeAllRanges(); s.addRange(r); });
      await barShown('over a whole heading with a link');
      await bar().locator('[data-format="bold"]').click();
      await linked.evaluate((node) => node.blur());
      await builderSaved();
      const linkedTitle = await until(() => { const h = draftValue(ids, '$.deti[3].obsah.text'); return /strong|<b>/.test(h) ? h : null; }, 'the bolded heading with a link was not saved');
      if (!/^<(strong|b)>Our <a href="\/x">services<\/a><\/(strong|b)>$/.test(linkedTitle)) { throw new Error(`bold on a heading dropped its link: ${linkedTitle}`); }

      // a button is plain text: no bar
      const button = liveCanvas().locator('[data-ka-id="b358"]');
      await button.dblclick();
      await selectWord(button, 'Button');
      await page.waitForTimeout(300);
      if (await bar().isVisible().catch(() => false)) { throw new Error('a Button shows the formatting bar'); }
      await button.evaluate((node) => node.blur());
    } finally {
      sql(`DELETE FROM ka_stavba_revize WHERE ids = ${ids}; DELETE FROM ka_stranky WHERE ids = ${ids}`);
    }
  });

  await step('3.58 B1: a text in the builder\'s panel is in the builder\'s font, the news editor keeps its serif; light, dark and a narrow panel', async () => {
    const ids = insertPage('panel-font-b358', 'Panel font B358', { v: 1, deti: [element('t358f', 'text', { html: '<p>Panel text B358</p><h2>Sub</h2>' }, 'div')] });
    try {
      for (const scheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: scheme });
        await visit(`/admin.php?module=pages&action=builder&id=${ids}`);
        await builderReady();
        await liveCanvas().locator('[data-ka-id="t358f"]').click();
        const surface = page.locator('.st-panel .st-pole .editor-plocha').first();
        await surface.waitFor();
        const font = await surface.evaluate((s) => [getComputedStyle(s).fontFamily, getComputedStyle(s).fontSize, getComputedStyle(s).color, getComputedStyle(s.closest('.editor')).backgroundColor]);
        if (!/Google Sans/.test(font[0]) || font[1] !== '14px') { throw new Error(`the panel editor (${scheme}) reads ${font[0]} ${font[1]}`); }
        if (font[2] === font[3]) { throw new Error(`the panel text (${scheme}) has the colour of its background`); }
        if (SHOTS) { await page.locator('.st-pravy').screenshot({ path: `${SHOTS}/450-panel-font-${scheme}.png` }); }
      }
      await page.emulateMedia({ colorScheme: 'light' });
      await visit('/admin.php?module=news&action=new');
      const news = await page.locator('.editor:not(.editor-maly) .editor-plocha').first().evaluate((s) => getComputedStyle(s).fontFamily);
      if (!/Georgia/.test(news)) { throw new Error(`the news editor no longer uses its serif: ${news}`); }
    } finally {
      await page.emulateMedia({ colorScheme: null });
      sql(`DELETE FROM ka_stavba_revize WHERE ids = ${ids}; DELETE FROM ka_stranky WHERE ids = ${ids}`);
    }
  });

  await step('3.58 A1, A5: the background position and size in the style panel; Decorative image hides alt; a decorative image that is a link is a pre-publish finding', async () => {
    const section = { id: 's358', typ: 'sekce', obsah: {}, znacka: 'section', styl: { zaklad: { obrazek_pozadi: 'media/2026/11/none-b358.jpg', min_vyska: '12rem' } }, tridy: [],
      deti: [element('i358', 'obrazek', { src: 'https://example.com/b358.jpg', alt: 'A dog' }, 'img'), element('h358h', 'nadpis', { text: 'Background B358' }, 'h1')] };
    const ids = insertPage('background-b358', 'Background B358', { v: 1, deti: [section] });
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${ids}`);
      await builderReady();
      await liveCanvas().locator('[data-ka-id="s358"]').click({ position: { x: 5, y: 5 } }); // the section's own padding
      await page.getByRole('tab', { name: 'Style' }).first().click();
      await page.evaluate(() => document.querySelectorAll('.st-styl details').forEach((d) => { d.open = true; }));
      const position = page.locator('#st-v-poloha_pozadi');
      await position.waitFor();
      const options = await position.locator('option').allTextContents();
      if (!options.includes('focal point (from Media)') || !options.includes('bottom right')) { throw new Error(`the position offers ${JSON.stringify(options)}`); }
      const sizes = await page.locator('#st-v-velikost_pozadi option').allTextContents();
      if (sizes.join('|') !== '—|fill the area (crop)|whole image|original size|repeat as a pattern') { throw new Error(`the size offers ${JSON.stringify(sizes)}`); }
      await position.selectOption('top');
      await builderSaved();
      await until(() => draftValue(ids, '$.deti[0].styl.zaklad.poloha_pozadi') === 'top', 'the position was not saved to the draft');
      const css = await liveCanvas().locator('[data-ka-id="s358"]').evaluate((s) => getComputedStyle(s).backgroundPosition);
      if (!/^50% 0%|^center top|^50% top/.test(css)) { throw new Error(`the canvas shows background-position ${css}`); }

      // the image: Decorative hides alt, a link makes it a finding
      await liveCanvas().locator('[data-ka-id="i358"]').click();
      await page.getByRole('tab', { name: 'Content' }).first().click();
      const alt = page.locator('.st-panel .st-pole', { has: page.locator('span', { hasText: /\(alt\)/ }) });
      await alt.first().waitFor();
      const decorative = page.locator('.st-panel label.st-zaskrt', { hasText: 'Decorative image' }).locator('input');
      await decorative.check();
      await until(async () => (await alt.count()) === 0, 'the alt field stays while the image is decorative');
      await builderSaved();
      await until(() => draftValue(ids, '$.deti[0].deti[0].obsah.dekorativni') === 'true', 'Decorative image was not saved');
      if (SHOTS) { await page.locator('.st-pravy').screenshot({ path: `${SHOTS}/450-decorative.png` }); }
      // a link on it: the pre-publish check names it
      const link = page.locator('.st-panel .st-pole', { has: page.locator('span', { hasText: /^Link$/ }) }).locator('input').first();
      await link.fill('/contact');
      await link.press('Tab');
      await builderSaved();
      await page.locator('.st-lista button.st-tl-hlavni').click();
      await page.locator('dialog[open] .st-kontrola li').first().waitFor({ timeout: 5000 });
      const findings = (await page.locator('dialog[open] .st-kontrola li').allTextContents()).join(' | ');
      if (!/A linked image needs a description/.test(findings) || /has no description for blind visitors/.test(findings)) { throw new Error(`the pre-publish check says: ${findings}`); }
      await page.locator('dialog[open] footer .st-tl').first().click();
    } finally {
      sql(`DELETE FROM ka_stavba_revize WHERE ids = ${ids}; DELETE FROM ka_stranky WHERE ids = ${ids}`);
    }
  });
};
