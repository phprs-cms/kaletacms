// 4.3.0: the items of a collection are put in order by dragging a handle or with ↑ ↓ Home End on it; Save order sends the
// numbers as before. What is checked here is the numbering: different numbers are dealt out again (rows on another page or
// outside the filter keep theirs), repeated ones become 10, 20, 30… only in a whole list, a language is a group of its own,
// and a row the person may not move keeps its number.
export default async (t) => {
  const { page, step, visit, sql, axeViolations, context, browser, watch, BASE, SHOTS, PASSWORD, execFileSync } = t;
  const fail = (what, got) => { throw new Error(`${what}: ${JSON.stringify(got)}`); };
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { fail(`${what}, expected ${JSON.stringify(want)}`, got); } };
  // rows: [name, number, language = '', visible = 1]
  const collection = async (rows, run) => {
    sql("INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('Order B7300', 'order-b7300', '[{\"klic\":\"code\",\"popisek\":\"Code\",\"typ\":\"text\"}]', 1)");
    const idk = Number(sql("SELECT idk FROM ka_kolekce WHERE seo_link = 'order-b7300'").trim());
    sql(`INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, datum, zobrazit, poradi, jazyk) VALUES ${rows.map(([n, o, l = '', v = 1], i) => `(${idk}, '${n}', 'b7300-${i}', '{}', NOW(), ${v}, ${o}, '${l}')`).join(', ')}`);
    try {
      await run(`/admin.php?module=collections&action=items&id=${idk}`, () => sql(`SELECT CONCAT(jazyk, nazev, '=', poradi) FROM ka_kolekce_polozky WHERE idk = ${idk} ORDER BY jazyk, poradi, nazev, idp`).trim().split('\n'));
    } finally {
      sql(`DELETE FROM ka_kolekce_polozky WHERE idk = ${idk}; DELETE FROM ka_kolekce WHERE idk = ${idk}`);
    }
  };
  const names = (p = page) => p.locator('td.vypis-nazev > a').allTextContents();
  const numbers = (p = page) => p.locator('.cislo-poradi').evaluateAll((f) => f.map((i) => Number(i.value)));
  const handle = (name, p = page) => p.getByRole('button', { name: `Move “${name}”`, exact: true });
  const handles = (p = page) => p.locator('.poradi-uchyt:visible').count();
  const hint = (p = page) => p.locator('form[data-reorder] .napoveda').textContent();
  const marked = (p = page) => p.locator('form[data-reorder][data-unsaved-changed]').count();
  const save = (p = page) => Promise.all([p.waitForNavigation(), p.getByRole('button', { name: 'Save order' }).click()]);
  const focused = (p = page) => p.evaluate(() => document.activeElement.getAttribute('aria-label'));
  const middle = async (locator) => { const b = await locator.boundingBox(); return [b.x + b.width / 2, b.y + b.height / 2, b]; };

  await step('4.3.0 order: ↑ ↓ Home End move an item, the same numbers are dealt out again, Save order keeps the order', async () => {
    await collection([['Anna', 5], ['Bert', 7], ['Cyril', 100], ['Dana', 101], ['Emil', 900]], async (url, stored) => {
      await visit(url);
      same('handles', await handles(), 5);
      if (!/^Drag the rows/.test(await hint())) { fail('the hint', await hint()); }
      await handle('Emil').focus();
      await page.keyboard.press('ArrowUp');
      await page.keyboard.press('ArrowUp');
      same('after ↑ ↑', await names(), ['Anna', 'Bert', 'Emil', 'Cyril', 'Dana']);
      same('the numbers after ↑ ↑', await numbers(), [5, 7, 100, 101, 900]);
      same('the focus', await focused(), 'Move “Emil”');
      same('the announcement', await page.locator('form[data-reorder] [aria-live]').textContent(), 'Emil moved to position 3 of 5');
      if (!(await page.locator('.poradi-zmena').isVisible()) || (await page.locator('form[data-reorder]').evaluate((f) => getComputedStyle(f).position)) !== 'sticky') { fail('no bar with the note', await marked()); }
      await page.keyboard.press('Home');
      same('after Home', await names(), ['Emil', 'Anna', 'Bert', 'Cyril', 'Dana']);
      await page.keyboard.press('ArrowUp'); // already the first
      same('↑ at the top', await names(), ['Emil', 'Anna', 'Bert', 'Cyril', 'Dana']);
      await page.keyboard.press('End');
      same('after End', await names(), ['Anna', 'Bert', 'Cyril', 'Dana', 'Emil']);
      same('moved back: nothing to save', await marked(), 0);
      await page.keyboard.press('ArrowUp');
      await page.keyboard.press('ArrowUp');
      // a link asks first, as with typed numbers
      await page.getByRole('link', { name: 'Anna', exact: true }).click();
      await page.locator('dialog[data-unsaved-dialog][open] [data-unsaved-stay]').click();
      await save();
      same('stored', stored(), ['Anna=5', 'Bert=7', 'Emil=100', 'Cyril=101', 'Dana=900']);
      await visit(url);
      same('after a reload', await names(), ['Anna', 'Bert', 'Emil', 'Cyril', 'Dana']);
      same('a fresh list has nothing to save', await marked(), 0);
    });
  });

  await step('4.3.0 order: the mouse drags a row, Esc puts it back; a typed number counts before the move', async () => {
    await collection([['Anna', 10], ['Bert', 20], ['Cyril', 30], ['Dana', 40]], async (url, stored) => {
      await visit(url);
      const [x, y] = await middle(handle('Dana'));
      const target = (await middle(page.locator('tr', { hasText: 'Bert' })))[2];
      const drag = async () => { await page.mouse.move(x, y); await page.mouse.down(); await page.mouse.move(x, y - 20, { steps: 3 }); await page.mouse.move(x, target.y + 4, { steps: 5 }); };
      await drag();
      same('the line', await page.locator('tr.poradi-pred td.vypis-nazev > a').allTextContents(), ['Bert']);
      if (SHOTS) { await page.screenshot({ path: `${SHOTS}/order-dragging.png` }); }
      await page.keyboard.press('Escape');
      await page.mouse.up();
      same('Esc', [await names(), await marked(), await page.locator('.poradi-pred, .poradi-za, .poradi-tazeny').count()], [['Anna', 'Bert', 'Cyril', 'Dana'], 0, 0]);
      await drag();
      await page.mouse.up();
      same('dropped', [await names(), await numbers()], [['Anna', 'Dana', 'Bert', 'Cyril'], [10, 20, 30, 40]]);
      // Cyril typed before Anna, then Bert moved to the end: both count
      await page.getByLabel('Order of Cyril').fill('5');
      await handle('Bert').focus();
      await page.keyboard.press('End');
      same('typed and moved', [await names(), await numbers()], [['Cyril', 'Anna', 'Dana', 'Bert'], [5, 10, 20, 30]]);
      await save();
      same('stored', stored(), ['Cyril=5', 'Anna=10', 'Dana=20', 'Bert=30']);
    });
  });

  await step('4.3.0 order: repeated numbers become 10, 20, 30 in a whole list; under a filter there is no handle and the hint says why', async () => {
    await collection([['Anna xylo', 0], ['Bert', 0], ['Cyril xylo', 0], ['Dana', 3]], async (url, stored) => {
      await visit(`${url}&search=xylo`);
      same('repeated numbers under a filter', [await names(), await handles()], [['Anna xylo', 'Cyril xylo'], 0]);
      if (!/Clear the filter to reorder\.$/.test(await hint())) { fail('the hint', await hint()); }
      await visit(url);
      await handle('Dana').focus();
      await page.keyboard.press('Home');
      same('renumbered', [await names(), await numbers()], [['Dana', 'Anna xylo', 'Bert', 'Cyril xylo'], [10, 20, 30, 40]]);
      await save();
      same('stored', stored(), ['Dana=10', 'Anna xylo=20', 'Bert=30', 'Cyril xylo=40']);
      // different numbers under a filter: the two change places, the rows outside it stay
      await visit(`${url}&search=xylo`);
      await handle('Cyril xylo').focus();
      await page.keyboard.press('ArrowUp');
      same('dealt out under the filter', [await names(), await numbers()], [['Cyril xylo', 'Anna xylo'], [20, 40]]);
      await save();
      if (!page.url().includes('search=xylo')) { fail('the filter is lost', page.url()); }
      same('the rows outside the filter', stored(), ['Dana=10', 'Cyril xylo=20', 'Bert=30', 'Anna xylo=40']);
    });
  });

  await step('4.3.0 order: a list of two pages – the other page keeps its numbers; repeated numbers have no handle until they differ', async () => {
    const rows = Array.from({ length: 103 }, (_, i) => [`Item ${String(i + 1).padStart(3, '0')}`, (i + 1) * 3]);
    await collection(rows, async (url, stored) => {
      const before = stored();
      await visit(`${url}&page=2`);
      same('the second page', await names(), ['Item 101', 'Item 102', 'Item 103']);
      await handle('Item 103').focus();
      await page.keyboard.press('Home');
      same('numbers of the second page', await numbers(), [303, 306, 309]);
      await save();
      same('stored', stored(), [...before.slice(0, 100), 'Item 103=303', 'Item 101=306', 'Item 102=309']);
      sql("UPDATE ka_kolekce_polozky SET poradi = 303 WHERE seo_link LIKE 'b7300-%' AND nazev IN ('Item 101', 'Item 103')");
      await visit(`${url}&page=2`);
      same('repeated numbers on a page', await handles(), 0);
      if (!/^Smaller number .* Some items share a number/.test(await hint())) { fail('the hint', await hint()); }
      await page.getByLabel('Order of Item 101').fill('304');
      same('a typed number of its own brings the handles', await handles(), 3);
      // the first page: a long list scrolls under the held row
      await visit(url);
      const [x, y] = await middle(handle('Item 002'));
      await page.mouse.move(x, y); await page.mouse.down(); await page.mouse.move(x, 880, { steps: 6 });
      await page.waitForFunction(() => window.scrollY > 600, null, { timeout: 8000 });
      await page.keyboard.press('Escape'); await page.mouse.up();
      same('Esc after the scroll', await marked(), 0);
    });
  });

  await step('4.3.0 order: a row never leaves its language – neither the keyboard nor the mouse', async () => {
    await collection([['Anna', 10], ['Bert', 20], ['Anna', 10, 'de'], ['Bert', 20, 'de'], ['Cyril', 30, 'de'], ['Dora', 10, 'fr']], async (url, stored) => {
      await visit(url);
      same('one item of a language has no handle', await handles(), 5);
      const row = (i) => page.locator('table.vypis tbody tr').nth(i);
      await row(1).locator('.poradi-uchyt').focus();
      await page.keyboard.press('ArrowDown');
      await page.keyboard.press('End');
      same('↓ at the end of a language', await marked(), 0);
      const [x, y] = await middle(row(0).locator('.poradi-uchyt'));
      const last = (await middle(row(5)))[2];
      await page.mouse.move(x, y); await page.mouse.down(); await page.mouse.move(x, last.y + last.height - 2, { steps: 8 });
      if (SHOTS) { await page.screenshot({ path: `${SHOTS}/order-line-end.png` }); }
      await page.mouse.up();
      same('dragged far below', [await names(), await numbers()], [['Bert', 'Anna', 'Anna', 'Bert', 'Cyril', 'Dora'], [10, 20, 10, 20, 30, 10]]);
      await save();
      same('stored', stored(), ['Bert=10', 'Anna=20', 'deAnna=10', 'deBert=20', 'deCyril=30', 'frDora=10']);
    });
  });

  await step('4.3.0 order: a role that does not publish moves its hidden items around those on the site', async () => {
    const hash = execFileSync('php', ['-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', '--', PASSWORD], { encoding: 'utf8' });
    sql(`INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno) VALUES ('writer-b7300', '${hash}', 'Writer B7300', '', 'en', 0, NOW(), NOW());
      INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'collections' FROM ka_uzivatele WHERE user = 'writer-b7300'`);
    const other = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en-GB' });
    try {
      const p2 = await other.newPage(); watch(p2);
      await p2.goto(`${BASE}/admin.php`);
      await p2.fill('input[name=user]', 'writer-b7300'); await p2.fill('input[name=password]', PASSWORD);
      await Promise.all([p2.waitForNavigation(), p2.press('input[name=password]', 'Enter')]);
      await collection([['Anna', 10, '', 0], ['Site', 20], ['Bert', 30, '', 0], ['Cyril', 40, '', 0]], async (url, stored) => {
        await p2.goto(BASE + url, { waitUntil: 'networkidle' });
        same('handles', await handles(p2), 3);
        await handle('Anna', p2).focus();
        await p2.keyboard.press('ArrowDown');
        same('the item on the site stays', await names(p2), ['Bert', 'Site', 'Anna', 'Cyril']);
        await save(p2);
        same('stored', stored(), ['Bert=10', 'Site=20', 'Anna=30', 'Cyril=40']);
        // a number shared with the item it may not move: renumbering would pass it
        sql("UPDATE ka_kolekce_polozky SET poradi = 20 WHERE seo_link LIKE 'b7300-%' AND nazev = 'Anna'");
        await p2.goto(BASE + url, { waitUntil: 'networkidle' });
        same('no handles', await handles(p2), 0);
      });
    } finally {
      await other.close();
      sql("DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user = 'writer-b7300'); DELETE FROM ka_uzivatele WHERE user = 'writer-b7300'");
    }
  });

  await step('4.3.0 order: a finger drags the handle at 390 px; axe light and dark; without JavaScript the numbers are typed as before', async () => {
    await collection([['Anna with a rather long name that takes two lines of a card', 10], ['Bert', 20], ['Cyril', 30, '', 0], ['Dana', 40]], async (url, stored) => {
      const state = await context.storageState();
      const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-GB', storageState: state, isMobile: true, hasTouch: true, bypassCSP: true });
      try {
        const p2 = await phone.newPage(); watch(p2);
        for (const scheme of ['dark', 'light']) {
          await p2.emulateMedia({ colorScheme: scheme });
          await p2.goto(BASE + url, { waitUntil: 'networkidle' });
          const [x, y, box] = await middle(handle('Dana', p2));
          const to = (await middle(p2.locator('tr', { hasText: 'Bert' })))[2];
          if (box.width < 44 || box.height < 44) { fail('the handle is small', box); }
          const touch = await phone.newCDPSession(p2);
          const send = (type, yy) => touch.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y: yy }] });
          await send('touchStart', y);
          for (let i = 1; i <= 8; i++) { await send('touchMove', y + (to.y + 5 - y) * i / 8); }
          if (SHOTS) { await p2.screenshot({ path: `${SHOTS}/order-phone-dragging-${scheme}.png` }); }
          await send('touchEnd');
          same('dropped', (await names(p2)).slice(1), ['Dana', 'Bert', 'Cyril']);
          const wide = await p2.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
          if (wide > 1) { fail('sideways scroll in px', wide); }
          const found = await axeViolations(p2, `items ${scheme} phone`);
          if (found.length) { throw new Error(found.join('; ')); }
          if (SHOTS) { await p2.screenshot({ path: `${SHOTS}/order-phone-${scheme}.png` }); }
        }
        await save(p2);
        same('stored', stored().slice(1), ['Dana=20', 'Bert=30', 'Cyril=40']);
      } finally {
        await phone.close();
      }
      for (const scheme of ['light', 'dark']) {
        const desk = await browser.newContext({ viewport: { width: scheme === 'light' ? 1440 : 1024, height: 700 }, locale: 'en-GB', colorScheme: scheme, storageState: state, bypassCSP: true });
        try {
          const p3 = await desk.newPage(); watch(p3);
          await p3.goto(BASE + url, { waitUntil: 'networkidle' });
          await handle('Dana', p3).focus();
          await p3.keyboard.press('ArrowDown');
          const tall = await p3.locator('table.vypis-strucny tbody tr').evaluateAll((r) => r.map((x) => Math.round(x.getBoundingClientRect().height)));
          if (scheme === 'light' && Math.max(...tall) > 52) { fail('rows higher than one line', tall); }
          const found = await axeViolations(p3, `items ${scheme} desktop`);
          if (found.length) { throw new Error(found.join('; ')); }
          if (SHOTS) { await p3.screenshot({ path: `${SHOTS}/order-desktop-${scheme}.png` }); }
        } finally {
          await desk.close();
        }
      }
      const plain = await browser.newContext({ locale: 'en-GB', storageState: state, javaScriptEnabled: false });
      try {
        const p4 = await plain.newPage();
        await p4.goto(BASE + url);
        same('without JavaScript', [await p4.locator('.poradi-uchyt').count(), await p4.locator('.cislo-poradi:visible').count(), await hint(p4)], [0, 4, 'Smaller number = earlier in the list.']);
      } finally {
        await plain.close();
      }
    });
  });
};
