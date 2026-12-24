// Kaleta browser steps 7070 (tools/test-browser.mjs; tools/tests/README.md). 4.1.7: System status on a phone – the name of a
// check stands above its explanation instead of in a narrow column broken after every few letters;
// the admin script goes only to http(s) addresses of this site, whatever the data of the quick search and the moved fields say.
export default async (t) => {
  const { BASE, SHOTS, browser, context, page, watch, step, visit } = t;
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

  await step('4.1.7 quick search: only addresses of this site are offered and opened', async () => {
    await visit('/admin.php');
    const item = (title, url) => ({ title, url });
    await page.route('**/admin.php?action=palette_search*', (route) => route.fulfill({ json: { groups: [{ label: 'G', total: 4, items: [
      item('zz7064 script', 'javascript:document.title=7064'), item('zz7064 other site', 'https://example.test/'), item('zz7064 other scheme', 'data:text/html,x'), item('zz7064 good', '/admin.php?module=pages')] }] } }));
    try {
      await page.keyboard.press('Control+k');
      await page.locator('.paleta-pole').fill('zz7064');
      await page.locator('#paleta [role="option"]', { hasText: 'zz7064 good' }).waitFor({ timeout: 5000 });
      const offered = await page.locator('#paleta [role="option"]:not(.paleta-ask)').allInnerTexts();
      if (offered.length !== 1) { throw new Error(`offered: ${offered.join(' | ')}`); }
      await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
      if (!page.url().endsWith('/admin.php?module=pages')) { throw new Error(`opened ${page.url()}`); }
      await visit('/admin.php?module=settings&tab=general#additional_languages'); // a moved field still goes on to its tab
      await page.waitForURL(/tab=languages/, { timeout: 5000 });
      // the same map with foreign addresses: the page stays where it is
      await page.route('**/admin.php?module=settings&tab=general', async (route) => {
        const answer = await route.fetch();
        await route.fulfill({ response: answer, body: (await answer.text()).replace(/data-pole-jinde="[^"]*"/, 'data-pole-jinde="{&quot;f7070a&quot;:&quot;https://example.test/a&quot;,&quot;f7070b&quot;:&quot;javascript:document.title=7070&quot;}"') });
      });
      for (const id of ['f7070a', 'f7070b']) {
        await visit('/admin.php');
        await visit(`/admin.php?module=settings&tab=general#${id}`);
        await page.waitForTimeout(300);
        if (!page.url().endsWith(`tab=general#${id}`) || (await page.title()) === '7070' || !(await page.locator('[data-pole-jinde*="f7070a"]').count())) { throw new Error(`moved field: ${page.url()}`); }
      }
    } finally {
      await page.unroute('**/admin.php?action=palette_search*');
      await page.unroute('**/admin.php?module=settings&tab=general');
    }
  });
};
