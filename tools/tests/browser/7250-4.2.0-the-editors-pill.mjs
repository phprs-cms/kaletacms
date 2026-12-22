// Kaleta browser steps 7250 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.2.0: the editor's pill on the public site – readable on every design, one way to
// edit a built page by the width of the screen, clear of the cookie bar.
export default async (t) => {
  const { BASE, PASSWORD, browser, watch, step, STARTER_SITES } = t;
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  const signedIn = async (base, options, fn) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'en-GB', ...options });
    const p = await ctx.newPage(); watch(p);
    try {
      await p.goto(`${base}/admin.php`);
      await p.fill('input[name=user]', 'admin'); await p.fill('input[name=password]', PASSWORD);
      await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
      await fn(p);
    } finally { await ctx.close(); }
  };
  const shown = (p) => p.locator('.ka-upravit-zde a:visible').evaluateAll((links) => links.map((a) => new URL(a.href).search.replace(/^.*action=(\w+).*$/, '$1')).join(' '));

  await step('4.2.0 Editor\'s pill on the three starters, light and dark: white on dark also under the pointer and with the focus', async () => {
    for (const [starter, base] of Object.entries(STARTER_SITES)) {
      for (const colorScheme of ['light', 'dark']) {
        await signedIn(base, { colorScheme }, async (p) => {
          await p.goto(`${base}/`, { waitUntil: 'networkidle' });
          const link = p.locator('.ka-upravit-zde a').first();
          const look = () => link.evaluate((a) => `${getComputedStyle(a).color} on ${getComputedStyle(a.parentElement).backgroundColor}`);
          const plain = await look();
          await link.hover(); const hover = await look();
          await link.focus(); const focus = await look();
          must([plain, hover, focus].every((l) => l === 'rgb(255, 255, 255) on rgb(20, 23, 31)'), `${starter} ${colorScheme}: ${plain}; ${hover}; ${focus}`);
        });
      }
    }
  });

  await step('4.2.0 Editor\'s pill of a built page: the builder on a computer, the form with the texts on a phone; it stays inside the window and off the cookie bar', async () => {
    await signedIn(BASE, {}, async (p) => {
      await p.goto(`${BASE}/contact`, { waitUntil: 'networkidle' });
      must(await shown(p) === 'builder edit', `at 1280 px: ${await shown(p)}`);
      for (const width of [768, 390]) {
        await p.setViewportSize({ width, height: 844 });
        await p.waitForTimeout(100);
        must(await shown(p) === (width === 390 ? 'texts edit' : 'builder edit'), `at ${width} px: ${await shown(p)}`);
        const [pill, bar] = await p.evaluate(() => ['.ka-upravit-zde', '#cookies-lista'].map((s) => document.querySelector(s).getBoundingClientRect().toJSON()));
        must(bar.height > 0, 'the cookie bar does not show, so the check says nothing');
        must(pill.left >= 0 && pill.right <= width && pill.bottom <= bar.top, `at ${width} px the pill lies over the cookie bar or outside the window`);
      }
      await p.setViewportSize({ width: 390, height: 844 });
      await p.locator('#cookies-lista [data-cookies="nic"]').click();
      const under = await p.evaluate(() => { // the longest labels (Hungarian): still clear of the controls in the other corner
        document.querySelector('.ka-upravit-texty').textContent = 'Szövegek módosítása ezen az oldalon';
        const pill = document.querySelector('.ka-upravit-zde').getBoundingClientRect();
        return ['#cookies-znovu', '.ka-pristupnost-tl'].filter((s) => { const e = document.querySelector(s), r = e && e.getBoundingClientRect(); return r && r.height && r.top < pill.bottom && r.right > pill.left; });
      });
      must(under.length === 0, `the pill covers ${under.join(', ')}`);
      await Promise.all([p.waitForURL(/action=texts/), p.locator('.ka-upravit-texty').click()]);
      must(await p.locator('form textarea, form input[type=text]').count() > 0, 'the form with the texts is empty');
    });
  });
};
