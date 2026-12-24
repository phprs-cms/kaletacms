// 4.2.0: Pages, News and collection items show one line per record – one visible action, the rest in a popover under ⋯. The
// keyboard walks it, the menu stands by its button and is never cut, a phone has short cards, and the actions work as before.
export default async (t) => {
  const { page, step, visit, sql, MYSQL, axeViolations, context, browser, watch, BASE } = t;
  const LISTS = { pages: '/admin.php?module=pages', news: '/admin.php?module=news' };

  await step('4.2.0 lists: one line per record at 1440 px, the menu by its button, Tab, Enter and Esc (Pages)', async () => {
    if (!MYSQL.length) { throw new Error('MYSQL_JSON is not set'); }
    for (const [name, url] of Object.entries(LISTS)) {
      await visit(url);
      const tall = await page.locator('table.vypis-strucny tbody tr').evaluateAll((rows) => rows.map((r) => Math.round(r.getBoundingClientRect().height)).filter((h) => h > 52));
      if (tall.length) { throw new Error(`${name}: rows of ${tall.join(', ')} px, at most 52 expected`); }
    }
    await visit(LISTS.pages);
    const row = page.locator('table.vypis-strucny tbody tr').first(), more = row.locator('.radek-vice');
    await row.locator('.vypis-nazev a').first().focus();
    const walked = [];
    for (let i = 0; i < 4; i++) { await page.keyboard.press('Tab'); walked.push(await page.evaluate(() => document.activeElement.className || document.activeElement.parentElement.className)); }
    if (walked.join('|') !== 'vypis-adresa|navigace zeptat-se|jen-pocitac|radek-vice') { throw new Error(`Tab walks ${walked.join(' → ')}`); }
    await page.keyboard.press('Enter');
    const menu = row.locator('.radek-vice-menu');
    if (!(await menu.isVisible())) { throw new Error('Enter does not open the menu'); }
    await page.keyboard.press('Tab');
    if (!(await menu.evaluate((m) => m.contains(document.activeElement)))) { throw new Error('Tab does not enter the menu'); }
    const [b, m] = [await more.boundingBox(), await menu.boundingBox()];
    if (Math.abs(b.x + b.width - m.x - m.width) > 2 || m.y - b.y - b.height > 12 || m.y < b.y + b.height - 1) { throw new Error(`the menu is not under its button: ${JSON.stringify([b, m])}`); }
    await page.keyboard.press('Escape');
    if (await menu.isVisible() || !(await more.evaluate((el) => el === document.activeElement))) { throw new Error('Esc does not close the menu and return to ⋯'); }
    // the last row: the menu turns up instead of leaving the window
    const last = page.locator('table.vypis-strucny tbody tr').last();
    await last.evaluate((el) => window.scrollBy(0, el.getBoundingClientRect().bottom - window.innerHeight + 4));
    await last.locator('.radek-vice').click();
    const box = await last.locator('.radek-vice-menu').boundingBox();
    if (!box || box.y < 0 || box.y + box.height > 900) { throw new Error(`the menu of the last row leaves the window: ${JSON.stringify(box)}`); }
    await page.mouse.click(600, 100);
    if (await last.locator('.radek-vice-menu').isVisible()) { throw new Error('a click outside does not close the menu'); }
  });

  await step('4.2.0 lists: Duplicate and Move to trash from the menu; Cancel of the confirmation returns to ⋯', async () => {
    const id = Number(sql("INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('b7230', 'B7230 page', '<p>x</p>', 1, 0); SELECT LAST_INSERT_ID();").trim());
    const open = () => page.click(`[popovertarget="vice-stranka-${id}"]`), item = (name) => page.locator(`#vice-stranka-${id}`).getByRole('button', { name });
    try {
      await visit(LISTS.pages);
      await open();
      await Promise.all([page.waitForNavigation(), item('Duplicate').click()]);
      if (sql("SELECT COUNT(*) FROM ka_stranky WHERE titulek LIKE 'B7230 page%'").trim() !== '2') { throw new Error('Duplicate made no copy'); }
      await visit(LISTS.pages);
      await open();
      await item('Move to trash').click();
      await page.click('dialog.potvrzeni [data-ne]');
      await page.waitForFunction((i) => document.activeElement?.getAttribute('popovertarget') === `vice-stranka-${i}`, id, { timeout: 3000 });
      if (sql(`SELECT smazano IS NULL FROM ka_stranky WHERE ids = ${id}`).trim() !== '1') { throw new Error('Cancel moved the page to the trash'); }
      await open();
      await item('Move to trash').click();
      await Promise.all([page.waitForNavigation(), page.click('dialog.potvrzeni [data-ano]')]);
      if (sql(`SELECT smazano IS NULL FROM ka_stranky WHERE ids = ${id}`).trim() !== '0') { throw new Error('the page is not in the trash'); }
    } finally {
      sql("DELETE FROM ka_stranky WHERE titulek LIKE 'B7230 page%'");
    }
  });

  await step('4.2.0 lists: short cards at 390 px, a built page offers Change the texts and never Builder; axe light and dark', async () => {
    const other = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-GB', storageState: await context.storageState(), isMobile: true, hasTouch: true, bypassCSP: true });
    try {
      const p2 = await other.newPage(); watch(p2);
      for (const [name, url] of Object.entries(LISTS)) {
        for (const scheme of ['light', 'dark']) {
          await p2.emulateMedia({ colorScheme: scheme });
          await p2.goto(BASE + url, { waitUntil: 'networkidle' });
          const seen = await p2.evaluate(() => ({ wide: document.documentElement.scrollWidth - window.innerWidth,
            // a name, an address or a date on more lines makes its card taller – the limit is for one line of each
            tall: [...document.querySelectorAll('table.vypis-strucny tbody tr')].filter((r) => r.querySelector('.vypis-nazev').offsetHeight < 30 && [...r.querySelectorAll('.vypis-adresa, .vypis-tema, .vypis-kdy')].every((c) => c.offsetHeight < 30) && r.offsetHeight > 120).map((r) => `${r.innerText.replace(/\s+/g, ' ').slice(0, 90)} ${r.offsetHeight} px`),
            builders: [...document.querySelectorAll('.vypis-strucny a[href*="action=builder"]')].filter((a) => a.offsetHeight).length }));
          if (seen.wide > 0 || seen.tall.length || seen.builders) { throw new Error(`${name} (${scheme}): ${JSON.stringify(seen)}`); }
          await p2.locator('.radek-vice').first().click();
          const found = await axeViolations(p2, `${name} ${scheme} phone, menu open`);
          if (found.length) { throw new Error(found.join('; ')); }
        }
      }
      await p2.goto(BASE + LISTS.pages, { waitUntil: 'networkidle' });
      if (!(await p2.locator('.vypis-strucny').getByRole('link', { name: 'Change the texts' }).count())) { throw new Error('no built page offers Change the texts'); }
    } finally {
      await other.close();
    }
    for (const scheme of ['light', 'dark']) {
      const desk = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-GB', colorScheme: scheme, storageState: await context.storageState(), bypassCSP: true });
      try {
        const p3 = await desk.newPage();
        await p3.goto(BASE + LISTS.pages, { waitUntil: 'networkidle' });
        await p3.locator('.radek-vice').first().click();
        const found = await axeViolations(p3, `pages ${scheme} 1440, menu open`);
        if (found.length) { throw new Error(found.join('; ')); }
      } finally {
        await desk.close();
      }
    }
  });
};
