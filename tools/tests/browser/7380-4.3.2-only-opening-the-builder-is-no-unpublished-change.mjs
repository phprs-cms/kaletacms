// 4.3.2: opening the builder of a page or a site part and leaving is no "unpublished change"; one changed word is. The server
// side is in smoke 7380 – here the builder really runs, so nothing it saves by itself may turn the visit into a change.
export default async (t) => {
  const { page, step, visit, sql, builderReady, builderIdle, canvas, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const label = 'unpublished changes';
  const shots = async (state, screens) => {
    if (!SHOTS) { return; }
    for (const [name, url] of screens) {
      await visit(url);
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await page.setViewportSize({ width, height });
        for (const scheme of ['light', 'dark']) {
          await page.emulateMedia({ colorScheme: scheme });
          await page.screenshot({ path: `${SHOTS}/7380-${name}-${state}-${width}-${scheme}.png` });
        }
      }
      await page.emulateMedia({ colorScheme: 'light' });
      await page.setViewportSize({ width: 1440, height: 900 });
    }
  };
  const open = async (url) => { await visit(url); await builderReady(); await builderIdle(); await page.waitForTimeout(1500); };

  await step('4.3.2 builder: a page only opened has no unpublished changes, one changed word makes them', async () => {
    const id = Number(sql("INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno) VALUES ('b7380', 'Page B7380', '<p>Old text</p>', 1, 0, NOW()); SELECT LAST_INSERT_ID();").trim());
    const row = async () => { await visit('/admin.php?module=pages&search=B7380'); return (await page.locator('tr', { hasText: 'Page B7380' }).first().textContent()).includes(label); };
    const screens = [['dashboard', '/admin.php'], ['pages', '/admin.php?module=pages&search=B7380'], ['form', `/admin.php?module=pages&action=edit&id=${id}`]];
    try {
      await open(`/admin.php?module=pages&action=builder&id=${id}`);
      await shots('opened', screens);
      same('opened and left', await row(), false);
      await open(`/admin.php?module=pages&action=builder&id=${id}`);
      await canvas().locator('h1').click();
      const field = page.locator('.st-panel input, .st-panel textarea').filter({ visible: true });
      const index = await field.evaluateAll((all) => all.findIndex((f) => f.value === 'Page B7380'));
      await field.nth(index).fill('Site B7380');
      for (let i = 0; i < 50 && sql(`SELECT stavba_koncept LIKE '%Site B7380%' FROM ka_stranky WHERE ids = ${id}`).trim() !== '1'; i++) { await page.waitForTimeout(200); }
      await builderIdle();
      await shots('changed', screens);
      same('one word changed', await row(), true);
    } finally {
      await visit('/admin.php');
      sql(`DELETE FROM ka_stranky WHERE ids = ${id}`);
    }
  });

  await step('4.3.2 builder: a site part only opened has no unpublished changes', async () => {
    same('the page not found has no design yet', sql("SELECT COUNT(*) FROM ka_casti WHERE typ = 'nenalezeno'").trim(), '0');
    const count = async () => { await visit('/admin.php?module=parts'); return page.locator('.stitek-koncept', { hasText: label }).count(); };
    const before = await count();
    try {
      await open('/admin.php?module=parts&action=builder&type=nenalezeno&language=');
      await shots('opened', [['parts', '/admin.php?module=parts']]);
      same('opened and left', [sql("SELECT COUNT(*) FROM ka_casti WHERE typ = 'nenalezeno' AND stavba_koncept IS NOT NULL").trim(), await count()], ['1', before]);
    } finally {
      await visit('/admin.php');
      sql("DELETE FROM ka_casti WHERE typ = 'nenalezeno'; DELETE FROM ka_stavba_revize WHERE cast LIKE '%nenalezeno:%'");
    }
  });
};
