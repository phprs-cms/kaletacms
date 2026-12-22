// Kaleta browser steps 7240 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.2.0, long forms: Save stays in view at every place of a page, a collection's settings
// and Business details and never covers the field in focus; Ctrl+S saves and stays; the links of Business details lead to the section.
export default async (t) => {
  const { BASE, browser, context, watch, sql, step, SHOTS } = t;
  const text = '<p>We bake bread every night from flour of the local mill.</p>'.repeat(30);

  await step('4.2.0: Save is in view all the way down a long form and never over the focused field; Ctrl+S saves and stays', async () => {
    const pageId = sql(`INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit) VALUES ('b7240', 'B7240', '${text}', 0, 1); SELECT LAST_INSERT_ID();`).trim();
    const collection = sql(`INSERT INTO ka_kolekce (nazev, seo_link, pole) VALUES ('B7240', 'b7240c', '[{"klic":"text","popisek":"Text","typ":"text"}]'); SELECT LAST_INSERT_ID();`).trim();
    const ctx = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await p.setViewportSize({ width, height });
        for (const query of [`module=pages&action=edit&id=${pageId}`, `module=collections&action=edit&id=${collection}`, 'module=business']) {
          await p.goto(`${BASE}/admin.php?${query}`, { waitUntil: 'load' });
          const wrong = await p.evaluate(async () => {
            const bar = document.querySelector('.ulozit-pruh'), form = bar.closest('form'), save = bar.querySelector('[data-save-shortcut]');
            const settle = () => new Promise((r) => { setTimeout(r, 40); });
            const out = [];
            const end = form.getBoundingClientRect().bottom + scrollY - innerHeight;
            for (const part of [0, 0.3, 0.6, 1]) {
              scrollTo(0, end * part); await settle();
              const box = save.getBoundingClientRect();
              if (box.top < 0 || box.bottom > innerHeight || document.elementFromPoint(box.left + 9, box.top + 9)?.closest('button') !== save) { out.push(`Save is not in view at ${part}`); }
            }
            scrollTo(0, 0);
            for (const field of form.querySelectorAll('input, select, textarea')) {
              if (field.disabled || field.offsetParent === null || field.type === 'hidden' || field.tabIndex < 0) { continue; }
              field.focus(); await settle();
              const covered = field.getBoundingClientRect().bottom - bar.getBoundingClientRect().top;
              if (document.activeElement === field && covered > 1) { out.push(`${field.name} is ${Math.round(covered)} px under the bar`); }
            }
            if (document.documentElement.scrollWidth > innerWidth + 1) { out.push('the page scrolls sideways'); }
            return out;
          });
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7240-${query.split('&')[0].slice(7)}-${width}.png` }); }
          if (wrong.length) { throw new Error(`${query} at ${width}: ${wrong.join('; ')}`); }
        }
      }
      // Ctrl+S from a field and from the text editor of a page, and from the settings of a collection: saved, still in the form
      const press = async (selector, keys) => {
        await p.locator(selector).first().focus();
        await p.keyboard.type(keys);
        await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.keyboard.press('Control+s')]);
        if (!/action=edit&id=\d+/.test(p.url())) { throw new Error(`Ctrl+S in ${selector} left the form: ${p.url()}`); }
        if (!(await p.locator('.hlaska').allTextContents()).join(' ').includes('saved')) { throw new Error(`no message after Ctrl+S in ${selector}`); }
      };
      await p.goto(`${BASE}/admin.php?module=pages&action=edit&id=${pageId}`, { waitUntil: 'load' });
      await press('#titulek', 'Xy');
      await press('.editor-plocha', 'Typed7240 ');
      const stored = sql(`SELECT CONCAT(titulek, '|', text LIKE '%Typed7240%') FROM ka_stranky WHERE ids = ${pageId}`).trim();
      if (!stored.includes('Xy') || !stored.endsWith('|1')) { throw new Error(`stored: ${stored}`); }
      await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.locator('.ulozit-pruh button:not([name])').click()]);
      if (p.url().includes('action=edit')) { throw new Error('Save and close stayed in the form'); }
      await p.goto(`${BASE}/admin.php?module=collections&action=edit&id=${collection}`, { waitUntil: 'load' });
      await press('input[name="nazev"]', 'Xy');
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_stranky WHERE ids = ${pageId || 0}; DELETE FROM ka_kolekce WHERE idk = ${collection || 0}`);
    }
  });

  await step('4.2.0: the links of Business details move to the section and the focus with them; a closed day of a phone is all in view', async () => {
    sql(`INSERT INTO ka_hours_exceptions (created_at, date_from, date_to, closed, note, notice_days) VALUES (NOW(), '2032-12-24', '2032-12-26', 1, 'B7240 ${'a long reason '.repeat(8)}', 7)`);
    const ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 390, height: 844 }, locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const id of ['closed-days', 'opening-hours']) {
        await p.goto(`${BASE}/admin.php?module=business`, { waitUntil: 'load' });
        await p.locator(`nav a[href="#${id}"]`).focus();
        await p.keyboard.press('Enter');
        await p.waitForTimeout(500);
        const at = await p.evaluate((i) => ({ focus: document.activeElement.id, top: document.getElementById(i).getBoundingClientRect().top, header: document.elementFromPoint(5, 5).getBoundingClientRect().bottom }), id);
        if (at.focus !== id || at.top < 40 || at.top > 420) { throw new Error(`#${id}: ${JSON.stringify(at)}`); }
      }
      const cut = await p.evaluate(() => { const box = document.querySelector('#closed-days .tab-obal'); return box.scrollWidth - box.clientWidth; });
      if (cut > 1) { throw new Error(`the list of closed days is cut by ${cut} px`); }
    } finally {
      await ctx.close();
      sql("DELETE FROM ka_hours_exceptions WHERE note LIKE 'B7240%'");
    }
  });
};
