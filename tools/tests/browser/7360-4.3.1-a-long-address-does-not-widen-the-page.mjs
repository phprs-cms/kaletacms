// 4.3.1: a long e-mail or web address in a Text element breaks instead of making the page scroll sideways on a small phone.
export default async (t) => {
  const { BASE, browser, watch, step, sql, SHOTS } = t;

  await step('4.3.1: a 60-character address in a text fits a phone 320 px wide', async () => {
    const mail = `${'a'.repeat(40)}@${'b'.repeat(15)}.com`;
    const build = JSON.stringify({ v: 1, deti: [{ id: 's7360', typ: 'sekce', znacka: 'section', obsah: { sirka: 'obsah', video: '', pri_rolovani: '', text_nahore: '' }, deti: [{ id: 't7360', typ: 'text', znacka: 'div', obsah: { html: `<p><strong>E-mail:</strong> <a href="mailto:${mail}">${mail}</a></p>`, odkazy: '' } }] }] }).replaceAll('\\', '\\\\'); // for the SQL string
    const id = Number(sql(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba) VALUES ('b7360', 'B7360', '', 1, 0, '${build}'); SELECT LAST_INSERT_ID();`).trim());
    const ctx = await browser.newContext({ locale: 'en-GB', viewport: { width: 320, height: 700 } });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const [width, scheme] of [[320, 'light'], [320, 'dark'], [390, 'light'], [390, 'dark'], [1440, 'light'], [1440, 'dark']]) {
        await p.setViewportSize({ width, height: 700 }); await p.emulateMedia({ colorScheme: scheme });
        await p.goto(`${BASE}/b7360`, { waitUntil: 'networkidle' });
        const [scroll, client] = await p.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]);
        const right = await p.locator('.ka-text a').evaluate((a) => Math.max(...[...a.getClientRects()].map((r) => r.right)));
        if (scroll !== client || right > width) { throw new Error(`${width} px: the page is ${scroll} px wide, the address ends at ${right}`); }
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7360-${width}-${scheme}.png` }); }
      }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_stranky WHERE ids = ${id}`);
    }
  });
};
