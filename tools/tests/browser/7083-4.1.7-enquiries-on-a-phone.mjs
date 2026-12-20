// Kaleta browser steps 7083 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.7 – the enquiries on a phone: short cards that still show the text and the tick.
export default async (t) => {
  const { BASE, browser, context, watch, sql, step, SHOTS } = t;

  await step('4.1.7: an enquiry on a phone is a short card with its text, its status and the tick in the corner', async () => {
    const text = 'Good morning, we would like an offer for a fitted kitchen of about three by two metres, when could you come to measure it? '.repeat(2).trim();
    const id = sql(`INSERT INTO ka_poptavky (datum, formular, stranka, email, data, stav) VALUES (NOW(), 'Contact form', '/contact', 'b7083@example.com', '[["Name","Jane B7083"],["E-mail","b7083@example.com"],["Message","${text}"]]', 0); SELECT LAST_INSERT_ID();`).trim();
    const ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 390, height: 844 }, locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const colorScheme of ['light', 'dark']) {
        await p.emulateMedia({ colorScheme });
        await p.goto(`${BASE}/admin.php?module=enquiries&search=b7083`, { waitUntil: 'load' });
        const row = p.locator(`tr:has(input[value="${id}"])`);
        const card = await row.evaluate((tr) => {
          const box = (el) => el.getBoundingClientRect();
          const content = tr.querySelector('[data-enquiry-text]'), tick = tr.querySelector('input[type="checkbox"]');
          const center = [box(tick).left + box(tick).width / 2, box(tick).top + box(tick).height / 2];
          return { height: box(tr).height, text: content.textContent, textHeight: box(content).height, corner: box(tr).right - box(tick).right < 30 && box(tick).top - box(tr).top < 30,
            hit: document.elementFromPoint(...center) === tick, wide: document.documentElement.scrollWidth > window.innerWidth + 1, status: !!tr.querySelector('.stitek') };
        });
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7083-${colorScheme}.png` }); }
        if (card.height > 180 || card.textHeight > 60) { throw new Error(`${colorScheme}: the card is ${card.height} px high, its text ${card.textHeight} px`); }
        if (!card.text.startsWith('Good morning')) { throw new Error(`the text starts with what the row shows already: ${card.text.slice(0, 60)}`); }
        if (!card.corner || !card.hit || !card.status || card.wide) { throw new Error(`${colorScheme}: ${JSON.stringify(card)}`); }
      }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_poptavky WHERE idp = ${id || 0}`);
    }
  });
};
