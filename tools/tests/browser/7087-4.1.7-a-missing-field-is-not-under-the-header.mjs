// Kaleta browser steps 7087 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.7 – the browser jumps to a missing required field: it lands below the sticky header.
export default async (t) => {
  const { BASE, browser, context, watch, step } = t;

  await step('4.1.7: a missing required field of a long form lands below the header, at 390 and 1440 px', async () => {
    const ctx = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const [width, height] of [[390, 844], [1440, 600]]) {
        await p.setViewportSize({ width, height });
        await p.goto(`${BASE}/admin.php?module=bookings&action=new`, { waitUntil: 'load' });
        await p.locator('form.formular [type="submit"]').last().click();
        await p.waitForTimeout(400);
        const [field, header] = await p.evaluate(() => [document.activeElement, document.elementFromPoint(5, 5).closest('header, .hlavicka, .loginprouzek') || document.querySelector('.hlavicka')]
          .map((el) => { const box = el.getBoundingClientRect(); return { name: el.name || el.className, top: box.top, bottom: box.bottom }; }));
        if (field.name !== 'sluzba') { throw new Error(`${width}: the focus is on ${field.name}`); }
        const bar = width === 390 ? header.bottom : 64;
        if (field.top < bar || field.bottom > height) { throw new Error(`${width}: the field is at ${field.top}–${field.bottom} px, the header ends at ${bar} px`); }
      }
    } finally {
      await ctx.close();
    }
  });
};
