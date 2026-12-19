// Kaleta browser steps 6770 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.2 – a pre-order handed out by mistake: Undo hand-out on the order's page asks in
// the dialog and returns the order to ready; the page at 1440 and 390 px, light and dark, axe clean.
export default async (t) => {
  const { BASE, browser, context, watch, sql, step, SHOTS, AXE, WCAG, WEB_DIR, execFileSync } = t;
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
};
