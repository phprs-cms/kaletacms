// Kaleta browser steps 7260 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.2.0: a fresh starter site without holes – the numbers fit their columns, the
// contact form has the row at a reading width.
export default async (t) => {
  const { browser, watch, step, STARTER_SITES } = t;

  await step('4.2.0 Consulting starter: a big number fits its column at every width, also 1,200+ and 25 years', async () => {
    const over = [];
    for (const width of [1440, 1024, 768, 390]) {
      const ctx = await browser.newContext({ viewport: { width, height: 900 }, locale: 'en-GB' });
      const p = await ctx.newPage(); watch(p);
      try {
        await p.goto(STARTER_SITES.poradenstvi + '/', { waitUntil: 'networkidle' });
        const found = await p.evaluate(() => {
          const numbers = [...document.querySelectorAll('main p')].filter((el) => el.textContent.trim() === '[number]');
          const wide = [];
          for (const text of ['[number]', '1,200+', '25 years']) {
            for (const el of numbers) { el.textContent = text; if (el.scrollWidth > el.clientWidth) { wide.push(`${text} ${el.scrollWidth} > ${el.clientWidth}`); } }
          }
          return [numbers.length, wide];
        });
        if (found[0] !== 3) { throw new Error(`${found[0]} numbers on the home page, not 3`); }
        over.push(...found[1].map((w) => `${width} px: ${w}`));
      } finally { await ctx.close(); }
    }
    if (over.length) { throw new Error(over.join('; ')); }
  });

  await step('4.2.0 Contact page of a fresh starter: the form is as wide as text reads and starts under the page title', async () => {
    const bad = [];
    for (const [starter, base] of Object.entries(STARTER_SITES)) {
      const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-GB' });
      const p = await ctx.newPage(); watch(p);
      try {
        await p.goto(base + '/contact', { waitUntil: 'networkidle' });
        const [width, left, title, limit] = await p.evaluate(() => {
          const card = document.querySelector('.ka-mrizka-jedna > *')?.getBoundingClientRect();
          return [card?.width ?? 0, card?.left ?? 0, document.querySelector('h1').getBoundingClientRect().left, 44 * parseFloat(getComputedStyle(document.documentElement).fontSize)];
        });
        if (width < 480 || width > limit + 1 || Math.abs(left - title) > 1) { bad.push(`${starter}: ${width} px wide (limit ${limit}), left ${left}, title ${title}`); }
      } finally { await ctx.close(); }
    }
    if (bad.length) { throw new Error(bad.join('; ')); }
  });
};
