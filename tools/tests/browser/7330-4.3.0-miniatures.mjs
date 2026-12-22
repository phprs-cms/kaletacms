// Kaleta browser steps 7330 (tools/tests/README.md). 4.3.0: the page layouts and the site part templates are chosen from miniatures
// of the site – nothing loads before "Ready-made layout" is chosen, the frames take no focus and run nothing, the cards are radios.
export default async (t) => {
  const { BASE, browser, context, watch, step, SHOTS, axeViolations } = t;

  await step('4.3.0: miniatures of the page layouts load only once they are shown; the cards are a radio group for the keyboard', async () => {
    const ctx = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB', viewport: { width: 1440, height: 900 } });
    const p = await ctx.newPage();
    watch(p);
    const loaded = [], outside = [];
    p.on('request', (r) => { if (r.url().includes('template=page')) { loaded.push(r.url()); } if (/^http/.test(r.url()) && !r.url().startsWith(BASE)) { outside.push(r.url()); } });
    try {
      await p.goto(`${BASE}/admin.php?module=pages&action=new`, { waitUntil: 'networkidle' });
      await p.evaluate(() => scrollTo(0, document.body.scrollHeight));
      await p.waitForTimeout(700);
      if (loaded.length) { throw new Error(`miniatures loaded before the choice: ${loaded.join(', ')}`); }
      await p.locator('label.karta-volba:has(#start-layout)').click();
      await p.locator('#sablona').scrollIntoViewIfNeeded();
      await p.waitForFunction(() => document.querySelector('.nahled-okno iframe').contentDocument?.querySelector('main.stavba h1'), null, { timeout: 15000 });
      if (!loaded.length) { throw new Error('no miniature loaded after the choice'); }
      await p.waitForLoadState('networkidle');
      // the page drawn 1280 px wide fills its card exactly
      const fit = await p.evaluate(() => [...document.querySelectorAll('.nahled-okno iframe')].map((f) => [f.contentWindow.innerWidth, Math.round(f.getBoundingClientRect().width - f.parentElement.clientWidth), Math.round(f.getBoundingClientRect().height - f.parentElement.clientHeight)]));
      if (fit.some(([w, dx, dy]) => w !== 1280 || Math.abs(dx) > 1 || Math.abs(dy) > 1)) { throw new Error(`the miniatures do not fit: ${JSON.stringify(fit)}`); }
      // Tab enters the group once and leaves it, never into a frame; the arrows choose
      const chosen = () => p.evaluate(() => `${document.activeElement.name}=${document.activeElement.value}/${document.querySelector('[name=sablona]:checked').value}`);
      await p.locator('#start-layout').focus();
      await p.keyboard.press('Tab');
      if (await chosen() !== 'sablona=o-nas/o-nas') { throw new Error(`Tab went to ${await chosen()}`); }
      await p.keyboard.press('ArrowDown'); await p.keyboard.press('ArrowDown');
      if (await chosen() !== 'sablona=landing/landing') { throw new Error(`the arrows chose ${await chosen()}`); }
      await p.keyboard.press('Tab');
      if (await p.evaluate(() => document.activeElement.tagName === 'IFRAME' || document.activeElement.name === 'sablona')) { throw new Error('Tab stays in the cards'); }
      // a click on the picture itself chooses the card
      await p.locator('.karta-nahled:has([value=sluzby])').scrollIntoViewIfNeeded();
      const picture = await p.locator('.karta-nahled:has([value=sluzby]) .nahled-okno').boundingBox();
      await p.mouse.click(picture.x + picture.width / 2, picture.y + picture.height / 2);
      if (await p.locator('[name=sablona]:checked').getAttribute('value') !== 'sluzby') { throw new Error('a click on the miniature does not choose it'); }
      if (outside.length) { throw new Error(`requests to other sites: ${outside.join(', ')}`); }
      for (const [width, scheme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        await p.setViewportSize({ width, height: 900 }); await p.emulateMedia({ colorScheme: scheme }); await p.waitForTimeout(300);
        if (await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) { throw new Error(`the page scrolls sideways at ${width}`); }
        if (SHOTS) { await p.locator('.nova-stranka-start').screenshot({ path: `${SHOTS}/7330-layouts-${width}-${scheme}.png` }); }
      }
      const open = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB', bypassCSP: true }); // axe is an injected script
      const q = await open.newPage();
      await q.goto(`${BASE}/admin.php?module=pages&action=new`, { waitUntil: 'networkidle' });
      await q.locator('label.karta-volba:has(#start-layout)').click();
      await q.waitForLoadState('networkidle');
      const wrong = await axeViolations(q, 'New page');
      await open.close();
      if (wrong.length) { throw new Error(wrong.join('; ')); }
    } finally { await ctx.close(); }
  });

  await step('4.3.0: site part templates show the current part and every template, the button at the bottom of its card', async () => {
    const ctx = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB', viewport: { width: 1440, height: 1000 } });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const type of ['hlavicka', 'paticka', 'novinka']) {
        await p.setViewportSize({ width: 1440, height: 1000 }); await p.emulateMedia({ colorScheme: 'light' });
        await p.goto(`${BASE}/admin.php?module=parts&action=templates&type=${type}&language=`, { waitUntil: 'networkidle' });
        const wrong = await p.evaluate(() => {
          const cards = [...document.querySelectorAll('.karta-nahled')];
          const out = cards[0].querySelector('button') || !cards[0].textContent.includes('Current') ? ['Current is not first'] : [];
          for (const card of cards.slice(1)) {
            const gap = card.getBoundingClientRect().bottom - card.querySelector('button').getBoundingClientRect().bottom;
            if (gap < 8 || gap > 20) { out.push(`a button ${Math.round(gap)} px above the bottom of its card`); }
          }
          return out;
        });
        if (wrong.length) { throw new Error(`${type}: ${wrong.join('; ')}`); }
        for (const [width, scheme] of [[1440, 'light'], [1440, 'dark'], [390, 'light']]) {
          await p.setViewportSize({ width, height: 1000 }); await p.emulateMedia({ colorScheme: scheme }); await p.waitForTimeout(300);
          if (await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) { throw new Error(`${type} scrolls sideways at ${width}`); }
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7330-${type}-${width}-${scheme}.png`, fullPage: true }); }
        }
      }
    } finally { await ctx.close(); }
  });
};
