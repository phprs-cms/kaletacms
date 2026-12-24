// 4.3.3: a saved request leads to Claude – the button copies the sentence that names it and opens Claude; a refused clipboard
// leaves the sentence selected on the screen. The server side is in smoke 7410–7412.
export default async (t) => {
  const { page, step, visit, sql, context, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const shots = async (name) => {
    if (!SHOTS) { return; }
    for (const [width, height] of [[1440, 900], [390, 844]]) {
      await page.setViewportSize({ width, height });
      for (const scheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: scheme });
        await page.screenshot({ path: `${SHOTS}/7410-${name}-${width}-${scheme}.png`, fullPage: true });
      }
    }
    await page.emulateMedia({ colorScheme: 'light' });
    await page.setViewportSize({ width: 1440, height: 900 });
  };
  const button = page.locator('[data-open-claude]');
  // claude.ai is never contacted: every request to it is answered here
  const stub = (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<title>Claude</title>' });

  await step('4.3.3 requests: the message after sending opens Claude with a copied sentence, a refused clipboard selects it', async () => {
    // a connection of its own, used just now – a token an earlier step left unused is no connected Claude
    sql("INSERT INTO ka_api_tokeny (idu, nazev, access, otisk, vytvoren, pouzit) SELECT idu, 'B7410', 'full', SHA2('b7410', 256), NOW(), NOW() FROM ka_uzivatele WHERE user = 'admin'");
    await context.route('https://claude.ai/**', stub);
    await visit('/admin.php');
    await page.fill('#ask-claude-text', 'B7410 change the opening hours.');
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('form:has(#ask-claude-text) button.tl').click()]); // the form asks the server first (4.6.0)
    const id = Number(sql('SELECT MAX(id) FROM ka_requests').trim());
    const sentence = (await page.locator(`#claude-request-${id}`).textContent()).trim();
    same('the sentence', [sentence.includes(`#${id}`), sentence.includes('B7410 change the opening hours.'), sentence.includes('127.0.0.1')], [true, true, true]);
    await shots('sent');
    await page.evaluate(() => { window.b7410 = ''; Object.defineProperty(navigator.clipboard, 'writeText', { configurable: true, value: async (s) => { window.b7410 = s; } }); });
    const [opened] = await Promise.all([context.waitForEvent('page'), button.click()]);
    await opened.waitForLoadState(); same('the address', opened.url(), 'https://claude.ai/new'); await opened.close();
    same('copied', await page.evaluate(() => window.b7410), sentence);
    same('the button says so', (await button.textContent()).includes('Copied'), true);
    await visit(`/admin.php?module=requests&action=detail&id=${id}`);
    await shots('new');
    await page.evaluate(() => { Object.defineProperty(navigator.clipboard, 'writeText', { configurable: true, value: () => Promise.reject(new Error('refused')) }); });
    const [again] = await Promise.all([context.waitForEvent('page'), button.click()]);
    await again.close();
    await page.waitForFunction(() => window.getSelection().toString().includes('B7410'));
    same('selected', (await page.evaluate(() => window.getSelection().toString())).trim(), sentence);
    same('the button stays', (await button.textContent()).includes('Copied'), false);
    await context.unroute('https://claude.ai/**', stub);
    sql("DELETE FROM ka_requests WHERE title LIKE 'B7410%'; DELETE FROM ka_api_tokeny WHERE nazev = 'B7410'");
  });
};
