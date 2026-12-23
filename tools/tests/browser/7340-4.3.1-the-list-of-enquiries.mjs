// 4.3.1: the list of enquiries – one line per enquiry at 1440 and 1024 px without sideways scroll, a short card on a phone,
// the message once, Select all, the row menu resolves one and keeps the filter, the Kind select sends itself.
export default async (t) => {
  const { BASE, SHOTS, browser, context, watch, sql, step, axeViolations } = t;

  await step('4.3.1: enquiries – one line each at 1440 and 1024 px, a short card at 390 px, light and dark, axe', async () => {
    const admin = sql("SELECT idu FROM ka_uzivatele WHERE user = 'admin'").trim();
    const message = 'Good morning, we are looking for a joiner to make a fitted kitchen for a new house near the river, about three by two metres, in oak. When could you come to measure it?';
    const add = (name, state, more = {}) => {
      const p = { priorita: 2, prirazeno: 'NULL', waiting_since: 'NULL', zdroj: 'stranka:1', tema: 'Contact', stranka: '/contact', ...more };
      const data = JSON.stringify([['Name', name], ['E-mail', 'b7340@example.com'], ['Phone', '+420 604 734 000'], ['Message', message]]);
      return sql(`INSERT INTO ka_poptavky (datum, formular, stranka, zdroj, tema, email, data, stav, kategorie, priorita, prirazeno, waiting_since) VALUES (NOW(), 'Form B7340', '${p.stranka}', '${p.zdroj}', '${p.tema}', 'b7340@example.com', '${data}', ${state}, 'sales', ${p.priorita}, ${p.prirazeno}, ${p.waiting_since}); SELECT LAST_INSERT_ID();`).trim();
    };
    const ids = [add('Jane Mercer', 0, { priorita: 3, prirazeno: admin }), add('Bartholomew Featherstonehaugh-Cholmondeley', 1, { waiting_since: 'NOW() - INTERVAL 2 DAY', prirazeno: admin }), add('Tom Reed', 2, { zdroj: "kolekce:1", tema: 'Oak door' })];
    const ctx = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB', bypassCSP: true });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const [width, height, limit] of [[1440, 900, 70], [1024, 800, 70], [390, 844, 180]]) {
        for (const colorScheme of ['light', 'dark']) {
          await p.setViewportSize({ width, height });
          await p.emulateMedia({ colorScheme });
          await p.goto(`${BASE}/admin.php?module=enquiries&category=sales`, { waitUntil: 'load' });
          const seen = await p.evaluate((list) => ({
            wide: document.documentElement.scrollWidth - innerWidth, inner: [...document.querySelectorAll('.tab-obal')].map((b) => b.scrollWidth - b.clientWidth).filter((d) => d > 1),
            rows: list.map((id) => { const tr = document.querySelector(`tr:has(input[value="${id}"])`); return { height: tr.getBoundingClientRect().height, text: tr.textContent.split('fitted kitchen').length - 1, phone: tr.textContent.includes('604 734'), stripe: tr.classList.contains('nevydany') }; }),
          }), ids);
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7340-${width}-${colorScheme}.png` }); }
          if (seen.wide > 0 || seen.inner.length || seen.rows.some((r) => r.height > limit || r.text !== 1 || r.phone || r.stripe)) { throw new Error(`${width} ${colorScheme}: ${JSON.stringify(seen)}`); }
          const found = await axeViolations(p, `enquiries ${width} ${colorScheme}`);
          if (found.length) { throw new Error(found.join('\n')); }
        }
      }
      await p.emulateMedia({ colorScheme: 'light' });
      await p.setViewportSize({ width: 1440, height: 900 });
      // the Kind select sends itself and keeps the tab
      await p.goto(`${BASE}/admin.php?module=enquiries&status=moje`, { waitUntil: 'load' });
      await Promise.all([p.waitForNavigation(), p.locator('select[name="category"]').selectOption('sales')]);
      if (!/status=moje/.test(p.url()) || !/category=sales/.test(p.url())) { throw new Error(`the Kind select led to ${p.url()}`); }
      // Select all ticks every row
      await p.locator('[data-vybrat-vse]').check();
      if (await p.locator('input[name="oznacene[]"]:not(:checked)').count()) { throw new Error('Select all left a row without a tick'); }
      await p.locator('[data-vybrat-vse]').uncheck();
      // the row menu: its note stays inside, Mark as resolved returns to the same list
      const row = p.locator(`tr:has(input[value="${ids[0]}"])`);
      await row.locator('.radek-vice').click();
      const menu = row.locator('.radek-vice-menu');
      const over = await menu.evaluate((m) => ({ over: m.scrollWidth - m.clientWidth, note: m.querySelector('.napoveda').textContent, topic: m.querySelector('a[target]').textContent }));
      if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7340-menu.png` }); }
      if (over.over > 0 || !/^Form B7340 · b7340@example\.com · /.test(over.note) || !/^Topic: Contact$/.test(over.topic)) { throw new Error(`the menu: ${JSON.stringify(over)}`); }
      await Promise.all([p.waitForNavigation(), menu.getByRole('button', { name: 'Mark as resolved' }).click()]);
      if (sql(`SELECT stav FROM ka_poptavky WHERE idp = ${ids[0]}`).trim() !== '2') { throw new Error('the menu did not resolve the enquiry'); }
      if (!/status=moje/.test(p.url()) || !/category=sales/.test(p.url())) { throw new Error(`the filter was lost: ${p.url()}`); }
      // Mine: the open one comes before the one just resolved, though that one is older
      const order = await p.locator('input[name="oznacene[]"]').evaluateAll((b) => b.map((i) => i.value));
      if (order.indexOf(ids[1]) > order.indexOf(ids[0])) { throw new Error(`Mine lists ${order}`); }
      // a search keeps the marked word in sight – here near the end of the message – also in a small window
      for (const [width, limit] of [[1440, 45], [1024, 65], [390, 65]]) {
        await p.setViewportSize({ width, height: 900 });
        await p.goto(`${BASE}/admin.php?module=enquiries&search=measure`, { waitUntil: 'load' });
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7340-search-${width}.png` }); }
        const mark = await p.locator(`tr:has(input[value="${ids[0]}"]) [data-enquiry-text]`).evaluate((td) => { const m = td.querySelector('mark').getBoundingClientRect(), a = td.querySelector('a').getBoundingClientRect(); return { height: a.height, inside: m.bottom <= a.bottom + 1 && m.top >= a.top - 1 }; });
        if (!mark.inside || mark.height > limit) { throw new Error(`the marked word at ${width} px: ${JSON.stringify(mark)}`); }
      }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_poptavky WHERE formular = 'Form B7340'; DELETE FROM ka_contacts WHERE email_norm = 'b7340@example.com'`);
    }
  });

  // 4.3.1: on a phone a row of a list is a card with the column name beside each value – a name on two lines stays inside its
  // cell, and the jobs of System status do not print the name over the value.
  await step('4.3.1: phone cards – every column label fits its cell and stands beside the value (390 px, light and dark)', async () => {
    const admin = sql("SELECT idu FROM ka_uzivatele WHERE user = 'admin'").trim();
    const deal = sql(`INSERT INTO ka_deals (title, stage, owner_id, created_at, updated_at) VALUES ('Deal B7341', 'new', ${admin}, NOW(), NOW()); SELECT LAST_INSERT_ID();`).trim();
    const ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 390, height: 844 }, locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const colorScheme of ['light', 'dark']) {
        await p.emulateMedia({ colorScheme });
        for (const module of ['my_work', 'status', 'settings&tab=backups', 'users']) {
          await p.goto(`${BASE}/admin.php?module=${module}`, { waitUntil: 'load' });
          const seen = await p.evaluate(() => {
            document.querySelectorAll('details').forEach((d) => { d.open = true; });
            // two lines of a label, whatever the language of the test: the longest name of a column in Czech
            document.querySelectorAll('[data-list="deals"] td[data-popisek]').forEach((td) => { td.dataset.popisek = 'Předpokládané uzavření'; });
            const cells = [...document.querySelectorAll('table.vypis-karty:not(.vypis-strucny) tbody td[data-popisek]')].filter((td) => td.offsetParent && getComputedStyle(td, '::before').display !== 'none');
            const bad = cells.filter((td) => {
              const label = getComputedStyle(td, '::before'), cell = getComputedStyle(td), box = td.getBoundingClientRect();
              const room = td.clientHeight - parseFloat(cell.paddingTop) - parseFloat(cell.paddingBottom);
              const value = document.createRange(); value.selectNodeContents(td);
              return parseFloat(label.height) > room + 1 || parseFloat(label.width) + 14 > parseFloat(cell.paddingLeft) || [...value.getClientRects()].some((r) => r.width > 0 && r.left < box.left + parseFloat(label.width) + 14);
            });
            return { cells: cells.length, bad: bad.slice(0, 3).map((td) => `${td.dataset.popisek}: ${td.textContent.trim().slice(0, 40)}`), two: cells.filter((td) => parseFloat(getComputedStyle(td, '::before').height) > 30).length, wide: document.documentElement.scrollWidth - innerWidth };
          });
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7341-${module.replace(/\W/g, '-')}-${colorScheme}.png`, fullPage: true }); }
          if (seen.bad.length || seen.wide > 0 || (module !== 'settings&tab=backups' && !seen.cells) || (module === 'my_work' && !seen.two)) { throw new Error(`${module} ${colorScheme}: ${JSON.stringify(seen)}`); }
        }
      }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_deals WHERE id = ${deal}`);
    }
  });
};
