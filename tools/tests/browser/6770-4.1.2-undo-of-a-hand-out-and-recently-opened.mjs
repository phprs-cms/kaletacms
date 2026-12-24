// Kaleta browser steps 6770 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.2 – a pre-order handed out by mistake: Undo hand-out on the order's page asks in
// the dialog and returns the order to ready; the page at 1440 and 390 px, light and dark, axe clean. "Recently opened" of the
// command palette (N177, I60) holds names and e-mails of records: nothing of it is left in the browser after the sign-out.
export default async (t) => {
  const { BASE, PASSWORD, browser, context, watch, sql, step, SHOTS, AXE, WCAG, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $s = $app->settings(); ${code}`], { cwd: WEB_DIR, encoding: 'utf8' });

  await step('4.1.2: Undo hand-out asks first and returns the order to ready – 1440 and 390 px, light and dark, axe clean', async () => {
    const before = php('echo implode(",", Kaleta\\Core\\Extensions::enabled($s)); Kaleta\\Core\\Extensions::save($s, [...Kaleta\\Core\\Extensions::enabled($s), "preorders"]);').trim();
    const id = sql(`INSERT INTO ka_preorders (pickup_day, pickup_time, status, name, email, phone, payment, food_total, packaging, paid_total, paid_by, handed_at, token_hash, created_at, updated_at)
      VALUES (CURDATE() + INTERVAL 2 DAY, '11:00', 'handed', 'Jane Browser', 'jane-b6771@example.com', '+420777000771', 'cash', 178, 12.5, 190.5, 'cash', '2026-01-02 11:05:00', SHA2('b6771', 256), '2026-01-01 10:00:00', '2026-01-02 11:05:00');
      SET @o = LAST_INSERT_ID(); INSERT INTO ka_preorder_items (preorder_id, name, price, quantity) VALUES (@o, 'Soup', 89, 2);
      INSERT INTO ka_preorder_log (preorder_id, created_at, user_id, action, detail) VALUES (@o, '2026-01-02 11:05:00', 1, 'handed', 'cash 190.50'); SELECT @o;`).trim();
    const ctx = await browser.newContext({ storageState: await context.storageState(), bypassCSP: true, locale: 'en-GB' }); // axe is injected
    const p = await ctx.newPage();
    watch(p);
    const look = async (name) => {
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await p.setViewportSize({ width, height });
        for (const colorScheme of ['light', 'dark']) {
          await p.emulateMedia({ colorScheme });
          await p.waitForTimeout(150);
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/6771-${name}-${width}-${colorScheme}.png`, fullPage: true }); }
          const wide = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
          if (wide > 0) { throw new Error(`${name} ${width} ${colorScheme}: the page scrolls sideways by ${wide} px`); }
          await p.addScriptTag({ path: AXE });
          const found = await p.evaluate((tags) => window.axe.run({ include: [['main']] }, { runOnly: { type: 'tag', values: tags }, resultTypes: ['violations'] }), WCAG);
          if (found.violations.length) { throw new Error(`axe ${name} ${width} ${colorScheme}: ` + found.violations.map((v) => `${v.id} ${v.nodes[0].target.join(' ')}`).join(', ')); }
        }
      }
    };
    try {
      await p.goto(`${BASE}/admin.php?module=preorders&action=detail&id=${id}`, { waitUntil: 'networkidle' });
      await look('handed');
      await p.getByRole('button', { name: 'Undo hand-out' }).click();
      const dialog = p.locator('dialog.potvrzeni[open]');
      await dialog.waitFor();
      if (SHOTS) { await p.screenshot({ path: `${SHOTS}/6771-dialog.png` }); }
      if (!(await dialog.textContent()).includes('190')) { throw new Error('the dialog does not say the amount'); }
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), dialog.locator('[data-ano]').click()]);
      if (await p.locator('[data-preorder-status="ready"]').count() !== 1) { throw new Error('the order is not ready again'); }
      await look('undone');
      sql(`UPDATE ka_preorders SET status = 'no_show' WHERE id = ${id}`);
      await p.reload({ waitUntil: 'networkidle' });
      await look('not-collected');
      if (await p.getByRole('button', { name: 'Undo “not collected”' }).count() !== 1) { throw new Error('"not collected" has no way back'); }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_preorders WHERE id = ${id || 0}`);
      php(`Kaleta\\Core\\Extensions::save($s, explode(",", "${before}"));`);
    }
  });

  const KEY = 'kaleta-paleta-posledni';
  await step('4.1.2 N177, I60: Recently opened lasts across pages, never leads off-site, and no tab or storage keeps it after the sign-out', async () => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    const stored = (tab) => tab.evaluate(() => JSON.stringify([{ ...localStorage }, { ...sessionStorage }]));
    const recent = async (tab) => {
      await tab.keyboard.press('Control+k');
      await tab.locator('dialog#paleta[open]').waitFor();
      const hasHeading = await tab.locator('.paleta-seznam .paleta-skupina', { hasText: 'Recently opened' }).count();
      const rows = await tab.locator('.paleta-seznam a').evaluateAll((as) => as.map((a) => [a.firstChild.textContent, a.href]));
      await tab.keyboard.press('Escape');
      return hasHeading ? rows : [];
    };
    const open = async (tab, word) => {
      await tab.keyboard.press('Control+k');
      await tab.locator('.paleta-pole').fill(word);
      await tab.locator('.paleta-seznam a:not(.paleta-ask)', { hasText: word }).first().waitFor();
      await Promise.all([tab.waitForNavigation({ waitUntil: 'networkidle' }), tab.keyboard.press('Enter')]);
    };
    try {
      await p.goto(BASE + '/admin.php', { waitUntil: 'networkidle' });
      await p.fill('#user', 'admin');
      await p.fill('#password', PASSWORD);
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('#password').press('Enter')]);
      await open(p, 'Redirects');
      await p.goto(BASE + '/admin.php?module=pages', { waitUntil: 'networkidle' });
      const rows = await recent(p);
      if (rows.length === 0 || rows[0][0] !== 'Redirects') { throw new Error('the list does not last to the next page: ' + JSON.stringify(rows.slice(0, 2))); }
      // I60: what is in the storage is not trusted – only an address of this site is offered
      await p.evaluate((key) => {
        for (const s of [localStorage, sessionStorage]) {
          const d = JSON.parse(s.getItem(key) || 'null');
          if (d) { d.list.unshift({ n: 'Bad A', u: '/\\example.invalid/x', s: '' }, { n: 'Bad B', u: '/\t/example.invalid/x', s: '' }, { n: 'Bad C', u: '//example.invalid/x', s: '' }); s.setItem(key, JSON.stringify(d)); }
        }
      }, KEY);
      const cleaned = await recent(p);
      if (cleaned.length === 0 || cleaned[0][0] !== 'Redirects' || cleaned.some(([, href]) => !href.startsWith(BASE + '/'))) { throw new Error('an address off the site is offered: ' + JSON.stringify(cleaned.slice(0, 3))); }
      // a second tab of the same sign-in with its own list; what 4.1.1 left in localStorage goes too
      const q = await ctx.newPage();
      watch(q);
      await q.goto(BASE + '/admin.php', { waitUntil: 'networkidle' });
      await open(q, 'Redirects');
      await p.evaluate((key) => localStorage.setItem(key, '{"who":"1:1","list":[{"n":"old@example.com","u":"/admin.php","s":""}]}'), KEY);
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('.menu-logout button').evaluate((b) => b.click())]);
      await p.locator('#password').waitFor();
      for (const [name, tab] of [['the tab that signed out', p], ['another tab of the administration', q]]) {
        await tab.waitForTimeout(300);
        const left = await stored(tab);
        if (left.includes(KEY) || left.includes('Redirects') || left.includes('old@example.com')) { throw new Error(`${name} keeps the list after the sign-out: ${left}`); }
      }
    } finally {
      await ctx.close();
    }
  });
};
