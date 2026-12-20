// Kaleta browser steps 7065 (tools/test-browser.mjs; tools/tests/README.md). 4.1.7: System status on a phone – the name of a
// check stands above its explanation instead of in a narrow column broken after every few letters.
export default async (t) => {
  const { BASE, SHOTS, browser, context, watch, step } = t;
  await step('4.1.7 System status at 390 px: no name of a check is broken inside a word, no sideways scroll; a desktop keeps the three columns', async () => {
    for (const [width, colorScheme] of [[390, 'light'], [390, 'dark'], [1440, 'light'], [1440, 'dark']]) {
      const other = await browser.newContext({ viewport: { width, height: 900 }, locale: 'en-GB', storageState: await context.storageState(), colorScheme });
      const p = await other.newPage(); watch(p);
      try {
        await p.goto(`${BASE}/admin.php?module=status`, { waitUntil: 'networkidle' });
        const found = await p.evaluate(() => {
          document.querySelectorAll('[data-status-group]').forEach((d) => { d.open = true; });
          const broken = [], range = document.createRange();
          document.querySelectorAll('[data-status-group] td:nth-child(2) strong').forEach((name) => {
            const node = name.firstChild;
            for (const word of node.data.matchAll(/[A-Za-z]{2,}/g)) {
              range.setStart(node, word.index); range.setEnd(node, word.index + word[0].length);
              if (range.getClientRects().length > 1) { broken.push(node.data); break; }
            }
          });
          const row = document.querySelector('[data-status-group] tr');
          return { broken, wide: document.documentElement.scrollWidth - window.innerWidth, under: row.cells[2].getBoundingClientRect().top >= row.cells[1].getBoundingClientRect().bottom - 1 };
        });
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7065-status-${width}-${colorScheme}.png`, fullPage: true }); }
        if (found.broken.length || found.wide > 1 || found.under !== (width === 390)) { throw new Error(`${width} px: ${JSON.stringify(found)}`); }
      } finally {
        await other.close();
      }
    }
  });
};
