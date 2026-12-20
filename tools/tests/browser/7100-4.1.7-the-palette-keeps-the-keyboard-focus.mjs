// Kaleta browser steps 7100 (tools/test-browser.mjs; tools/tests/README.md). 4.1.7: an element added from the palette with the
// keyboard leaves the focus on its tile – the next Enter or Tab goes on from there, not from the top of the page.
export default async (t) => {
  const { page, sql, step, visit, builderReady, builderIdle } = t;
  await step('4.1.7 builder: adding from the palette with the keyboard keeps the focus on the tile', async () => {
    const own = JSON.stringify({ id: 'v7111', typ: 'sekce', znacka: 'section', obsah: { sirka: 'obsah' }, deti: [] });
    const id = sql(`DELETE FROM ka_stranky WHERE seo_link = 'b7111'; DELETE FROM ka_sekce WHERE nazev = 'Own 7111'; INSERT INTO ka_sekce (nazev, prvek) VALUES ('Own 7111', '${own}');
      INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('b7111', 'Palette 7111', '', 0, 1, '{"v":1,"deti":[]}'); SELECT LAST_INSERT_ID()`).trim();
    const focused = () => page.evaluate(() => (document.activeElement === document.body ? 'nothing' : document.activeElement.textContent.trim()));
    const count = () => page.evaluate(() => document.querySelectorAll('.st-platno iframe:not(.st-nacita)')[0].contentDocument.querySelectorAll('[data-ka-id]').length);
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${id}`);
      await builderReady();
      for (const tile of [page.locator('.st-levy .st-prvky button', { hasText: /^Heading$/ }), page.locator('.st-levy button', { hasText: /^Own 7111$/ }), page.locator('.st-levy .st-knihovna > button').first()]) {
        const name = (await tile.textContent()).trim();
        const before = await count();
        await tile.focus();
        await page.keyboard.press('Enter');
        await page.waitForFunction((n) => { const f = document.querySelector('.st-platno iframe:not(.st-nacita)'); return f && f.contentDocument && f.contentDocument.querySelectorAll('[data-ka-id]').length > n; }, before, { timeout: 10000 });
        await builderIdle();
        if ((await focused()) !== name) { throw new Error(`after adding “${name}” the focus is on “${await focused()}”`); }
      }
    } finally {
      await visit('/admin.php');
      sql(`DELETE FROM ka_stranky WHERE seo_link = 'b7111'; DELETE FROM ka_sekce WHERE nazev = 'Own 7111'`);
    }
  });
};
