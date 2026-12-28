// 4.5.0: the frame of the administration – one bar that stays at the top with the only h1 and the tools, the menu with the
// requests to Claude, and the same menu as a sheet on a phone. Who sees which requests is in smoke 7600.
export default async (t) => {
  const { page, step, visit, sql, browser, context, watch, axeViolations, execFileSync, fs, BASE, PASSWORD, SHOTS, WEB_DIR } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const sizes = [[1440, 900], [1100, 800], [390, 844], [320, 640], [720, 450]];
  const longTitle = 'The kitchen in the family house in Brno with an island, a dining corner and a pantry behind sliding doors, second offer after the visit in December';
  const longName = 'Alexandra Montgomery-Wolfeschlegelsteinhausen';
  const siteTitle = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'site_title'").trim();
  const admin = sql("SELECT CONCAT(jmeno, '|', jazyk) FROM ka_uzivatele WHERE user = 'admin'").trim().split('|');
  const shoot = (p, name) => (SHOTS ? p.screenshot({ path: `${SHOTS}/a-${name}.png` }) : null);
  const as = (language, name = admin[0]) => sql(`UPDATE ka_uzivatele SET jazyk = '${language}', jmeno = '${name}' WHERE user = 'admin'`);
  let review = 0; let addons = ''; let customer = 0;

  await step('4.5.0 frame: a site with work on it', async () => {
    const hash = execFileSync('php', ['-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', '--', PASSWORD], { encoding: 'utf8' });
    const add = (title, status, sender, days) => { const id = Number(sql(`INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) SELECT NOW() - INTERVAL ${days} DAY, NOW(), idu, '${title}', 'Please change it.', '${status}', IF('${status}' = 'done', NOW(), NULL) FROM ka_uzivatele WHERE user = 'admin'; SELECT LAST_INSERT_ID()`));
      if (sender) { sql(`INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES (${id}, '${sender}', 'Claude', '', NOW())`); } return id; };
    sql("DROP TABLE IF EXISTS ka_b7610, ka_b7610m; CREATE TABLE ka_b7610 AS SELECT * FROM ka_requests; CREATE TABLE ka_b7610m AS SELECT * FROM ka_request_messages; DELETE FROM ka_requests");
    add('Shorter text on the home page', 'done', 'reviewed', 5); add('Photos from the Brno kitchen', 'in_progress', 'claude', 2);
    review = add('New hourly rate and Christmas closing', 'done', 'finished', 1); add('A page about the new workshop', 'new', '', 0); add(longTitle, 'new', '', 0);
    customer = Number(sql(`INSERT INTO ka_contacts (name, created_at, updated_at) VALUES ('${longTitle}', NOW(), NOW()); SELECT LAST_INSERT_ID()`));
    sql(`INSERT INTO ka_uzivatele (user, password, jmeno, email, jazyk, admin, posledni_login, potvrzeno) VALUES ('b7610-editor', '${hash}', 'Eva Editor', '', 'en', 1, NOW(), NOW()), ('b7610-author', '${hash}', 'Adam Author', '', 'en', 0, NOW(), NOW());
      INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, m.ident FROM ka_uzivatele JOIN (SELECT 'pages' AS ident UNION SELECT 'media' UNION SELECT 'requests') m WHERE user = 'b7610-editor';
      INSERT INTO ka_uzivatele_prava (fk_id_user, ident_modulu) SELECT idu, 'news' FROM ka_uzivatele WHERE user = 'b7610-author'`);
    fs.cpSync(`${WEB_DIR}/docs/examples/extensions/hello`, `${WEB_DIR}/extensions/hello`, { recursive: true });
    addons = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'addons_enabled'").trim();
    sql("REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('addons_enabled', 'hello')");
  });

  // the bar as a person sees it: its parts from left to right without a crossing, the order of the tools, the only heading
  const bar = (p) => p.evaluate(() => {
    const el = document.querySelector('.horni-lista'), box = (e) => e.getBoundingClientRect();
    const parts = [...el.children].filter((e) => e.checkVisibility()), at = parts.map(box), h1 = document.querySelector('h1');
    const name = (e) => ['claude-stav', 'zvonek', 'tema-prepinac'].find((c) => e.classList.contains(c));
    return { apart: at.every((b, i) => i === 0 || b.left >= at[i - 1].right - 1) && at.at(-1).right <= innerWidth, tools: [...document.querySelector('.lista-nastroje').children].map(name),
      headings: document.querySelectorAll('h1').length, whole: h1.textContent.trim(), lines: h1.closest('.horni-lista') ? Math.round(box(h1).height / parseFloat(getComputedStyle(h1).lineHeight)) : 0,
      menu: document.querySelector('.menu-prepinac').checkVisibility(), aside: document.querySelector('.menu-obal').checkVisibility(), wide: document.documentElement.scrollWidth - innerWidth };
  });

  await step('4.5.0 frame: every size, cs, de and en – the parts of the bar never cross, the whole heading is there, nothing scrolls sideways', async () => {
    try {
      sql(`UPDATE ka_nastaveni SET hodnota = 'The Joinery of the Dub Family and Sons, Kitchens and Furniture to Measure since 1964' WHERE promenna = 'site_title'`);
      for (const language of ['cs', 'de', 'en']) {
        as(language, longName);
        for (const [width, height] of sizes) {
          await page.setViewportSize({ width, height });
          const long = sql(`SELECT id FROM ka_requests WHERE title = '${longTitle}'`).trim();
          for (const [name, url, title] of [['long', `?module=contacts&action=detail&id=${customer}`, longTitle], ['request', `?module=requests&action=detail&id=${long}`, longTitle], ['settings', '?module=settings', ''], ['add-on', '?module=addons&action=page&p=hello.settings', 'Hello settings']]) {
            await visit(`/admin.php${url}`);
            const at = `${language} ${width} ${name}`; const s = await bar(page);
            await shoot(page, `${name}-${language}-${width}`);
            same(`${at}: nothing crosses or scrolls sideways`, [s.apart, s.wide <= 0, s.headings], [true, true, 1]);
            const full = await page.evaluate(() => { const h = document.querySelector('.horni-lista h1'), p = document.querySelector('.nazev-cely'); return [h.scrollHeight > h.clientHeight + 1, p ? p.textContent.trim() : '', !p || p.scrollWidth <= p.clientWidth]; });
            same(`${at}: a name the bar cuts stands whole in the content, no other does`, [full[1], full[2]], [full[0] && name !== 'request' ? s.whole : '', true]);
            if (name === 'request') { same(`${at}: the whole title is in its details (4.6.1)`, (await page.locator('.zadost-udaje dd').first().textContent()).trim(), longTitle); }
            if (name === 'long' && width <= 860) { same(`${at}: the long name is cut there`, full[0], true); }
            if (width > 860) { same(`${at}: Ask Claude and New request are whole and inside the menu`, await page.locator('.menu-claude-hlava').evaluate((e) => e.scrollWidth <= e.clientWidth && [...e.children].every((a) => a.getBoundingClientRect().height <= 32)), true); }
            if (title) { same(`${at}: the whole heading`, s.whole, title); }
            same(`${at}: the tools`, s.tools, ['claude-stav', 'zvonek', 'tema-prepinac']);
            same(`${at}: lines of the heading`, title === longTitle ? s.lines : s.lines === 1 || width === 1100, title === longTitle ? (width > 860 ? 2 : 1) : true);
            same(`${at}: the menu beside the page or behind its button`, [s.aside, s.menu], [width > 860, width <= 860]);
          }
        }
      }
      await page.setViewportSize({ width: 1440, height: 900 });
      same('the long name is cut, not the menu', await page.locator('.menu-ucet').evaluate((li) => li.getBoundingClientRect().right <= document.querySelector('.menu-obal').getBoundingClientRect().right), true);
      same('the name is whole for a reader', (await page.locator('.menu-ucet').textContent()).includes(longName), true);
    } finally {
      as(admin[1], admin[0]);
      sql(`UPDATE ka_nastaveni SET hodnota = '${siteTitle.replace(/'/g, "''")}' WHERE promenna = 'site_title'`);
    }
  });

  await step('4.5.0 frame: the bar stays while scrolling and covers neither an anchor, nor a field, nor the skip link', async () => {
    for (const [width, height] of [[1440, 700], [390, 844], [720, 450]]) {
      await page.setViewportSize({ width, height });
      await visit('/admin.php?module=business');
      await page.keyboard.press('Tab');
      same(`${width}: the skip link is seen`, await page.evaluate(() => { const e = document.activeElement, b = e.getBoundingClientRect(); return e.matches('.preskocit') && document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2) === e; }), true);
      await page.keyboard.press('Enter');
      same(`${width}: it leads to the content`, await page.evaluate(() => document.activeElement.id), 'obsah');
      await page.evaluate(() => window.scrollTo(0, 600));
      same(`${width}: the bar stays`, await page.evaluate(() => [scrollY > 300, Math.round(document.querySelector('.horni-lista').getBoundingClientRect().top), document.elementFromPoint(innerWidth - 24, 30).closest('.horni-lista') !== null]), [true, 0, true]);
      const free = await page.evaluate(() => { const end = document.querySelector('.horni-lista').getBoundingClientRect().bottom, under = [];
        for (const e of [...document.querySelectorAll('.obsah form :is(input, select, textarea):enabled:not([type="hidden"])')].filter((x) => x.checkVisibility() && x.getBoundingClientRect().width > 0).slice(3, 24).reverse()) { e.focus(); if (e.getBoundingClientRect().top < end) { under.push(e.name); } }
        return under; });
      same(`${width}: no field ends under it going back`, free, []);
    }
  });

  await step('4.5.0 menu: search, Ask Claude and the account – and the counts agree with the list of requests', async () => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await visit(`/admin.php?module=requests&action=detail&id=${review}`);
    const order = await page.locator('.menu-obal > .menu > li').evaluateAll((all) => all.map((li) => li.className.split(' ')[0]));
    same('the order', [order.slice(0, 4), order.slice(-3)], [['menu-prehled', 'menu-moje', 'menu-hledat', 'menu-claude'], ['menu-web', 'menu-ucet', 'menu-logout']]);
    const rows = await page.locator('.menu-pozadavek a').evaluateAll((all) => all.map((a) => [a.textContent.trim(), !!a.querySelector('.menu-tecka-ceka'), a.getAttribute('aria-current')]));
    same('the requests', rows, [['New hourly rate and Christmas closing – Ready for review', true, 'page'], ['Photos from the Brno kitchen – Claude wrote to you', true, null], [`${longTitle} – Waiting for Claude`, false, null], ['A page about the new workshop – Waiting for Claude', false, null]]);
    same('the count', (await page.locator('.menu-claude-hlava a').first().textContent()).replace(/\s+/g, ' ').trim(), 'Ask Claude 2 – 2 waiting for you');
    await page.locator('.menu-hledat button').click();
    await page.locator('dialog#paleta[open]').waitFor();
    await page.keyboard.press('Escape');
    same('the focus comes back to Search', await page.evaluate(() => document.activeElement.closest('li').className), 'menu-hledat');
    await Promise.all([page.waitForNavigation(), page.locator('.menu-novy').click()]);
    same('the account and signing out are in view without scrolling, over a menu longer than the window', await page.evaluate(() => { const menu = document.getElementById('menu');
      return [menu.scrollHeight > menu.clientHeight, menu.scrollTop, ...['.menu-web a', '.menu-ucet a', '.menu-logout button'].map((s) => { const e = document.querySelector(s), r = e.getBoundingClientRect(); return r.bottom <= innerHeight && document.elementFromPoint(r.x + 20, r.y + r.height / 2)?.closest('a, button') === e; })]; }), [true, 0, true, true, true]);
    same('a new request', [await page.locator('h1').textContent(), await page.locator('#menu [aria-current]').count(), await page.locator('.menu-novy').getAttribute('aria-current')], ['New request', 1, 'page']);
    await Promise.all([page.waitForNavigation(), page.locator('.menu-ucet a').click()]);
    same('my account', await page.locator('.menu-obal [aria-current="page"]').textContent(), `My account${admin[0]}`);
  });

  await step('4.5.0 menu on a phone: the focus goes in and stays, Escape, a tap beside it, search and a wider window close it', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await visit('/admin.php?module=pages');
    const at = () => page.evaluate(() => [document.querySelector('.menu-obal').checkVisibility(), document.activeElement.classList[0], document.querySelector('.menu-prepinac').getAttribute('aria-expanded'), document.querySelector('.obsah').inert]);
    same('the button says that something waits', [await page.locator('.menu-prepinac').getAttribute('aria-label'), await page.evaluate(() => getComputedStyle(document.querySelector('.menu-prepinac'), '::after').content)], ['Menu – something is waiting for you', '""']);
    const opened = [true, 'menu-zavrit', 'true', true], closed = [false, 'menu-prepinac', 'false', false];
    await page.locator('.menu-prepinac').focus();
    await page.keyboard.press('Enter');
    same('open', await at(), opened);
    for (let i = 0; i < 60; i++) { await page.keyboard.press('Tab'); const inside = await page.evaluate(() => document.activeElement === document.body || document.activeElement.closest('.menu-obal') !== null); if (!inside) { throw new Error('Tab left the open menu for the page behind it'); } }
    await page.keyboard.press('Escape');
    same('Escape', await at(), closed);
    await page.locator('.menu-prepinac').click();
    await page.locator('.menu-zavrit').click();
    same('its button', await at(), closed);
    await page.locator('.menu-prepinac').click();
    await page.mouse.click(370, 500);
    same('beside it', [await at(), page.url().endsWith('module=pages')], [closed, true]);
    await page.locator('.menu-prepinac').click();
    await page.locator('.menu-hledat button').click();
    await page.locator('dialog#paleta[open]').waitFor();
    same('search closes the sheet', (await at())[0], false);
    await page.keyboard.press('Escape');
    same('and the focus is on the page again', await at(), closed);
    await page.locator('.menu-prepinac').click();
    await page.setViewportSize({ width: 1200, height: 844 });
    await page.waitForFunction(() => !document.body.classList.contains('menu-otevrene'));
    same('a wider window', await page.evaluate(() => document.querySelector('.obsah').inert), false);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('.menu-prepinac').click();
    await page.locator('.menu-logout button').scrollIntoViewIfNeeded();
    same('the sheet scrolls to its last item', await page.locator('.menu-logout button').evaluate((b) => { const r = b.getBoundingClientRect(); return document.elementFromPoint(r.x + 20, r.y + r.height / 2)?.closest('button') === b; }), true);
    same('rows to tap', await page.locator('.menu-obal :is(a, button, summary)').evaluateAll((all) => all.filter((e) => e.checkVisibility() && !e.matches('.znacka') && (e.getBoundingClientRect().height < 44 || e.getBoundingClientRect().right > 300)).map((e) => e.textContent.trim())), []);
    await page.keyboard.press('Escape');
    // what is painted, not what a tap hits: elementFromPoint leaves out the inert page, so it is not inert for this look
    await visit('/admin.php?module=news&action=new');
    await page.locator('.menu-prepinac').click();
    await shoot(page, 'menu-over-save-390');
    same('the sheet covers the bar with Save of a news item', await page.evaluate(() => { const bar = document.querySelector('.formular-clanek .ulozit-pruh'), r = bar.getBoundingClientRect(), page_ = document.querySelector('.obsah'); page_.inert = false;
      const at = [20, 150, 290, 380].map((x) => bar.contains(document.elementFromPoint(x, r.y + r.height / 2))); page_.inert = true; return [getComputedStyle(bar).position, r.bottom, ...at]; }), ['sticky', 844, false, false, false, false]);
    await page.keyboard.press('Escape');
  });

  await step('4.5.0 frame: an editor and a news author; axe at every size in light and dark, the sheet too', async () => {
    const found = [];
    const state = await context.storageState();
    for (const user of ['admin', 'b7610-editor', 'b7610-author']) {
      const ctx = await browser.newContext({ locale: 'en-GB', bypassCSP: true, reducedMotion: 'reduce', ...(user === 'admin' ? { storageState: state } : {}) });
      try {
        const p = await ctx.newPage(); watch(p);
        await p.goto(`${BASE}/admin.php`, { waitUntil: 'networkidle' });
        if (user !== 'admin') {
          await p.fill('input[name="user"]', user);
          await p.fill('input[name="password"]', PASSWORD);
          await Promise.all([p.waitForNavigation(), p.press('input[name="password"]', 'Enter')]);
          same(`${user}: the section`, [await p.locator('.menu-claude').count(), await p.locator('.claude-stav').count(), await p.locator('#menu > .menu-sekce').count()], user === 'b7610-editor' ? [1, 1, 0] : [0, 0, 0]);
        }
        const screen = user === 'admin' ? `?module=requests&action=detail&id=${review}` : user === 'b7610-editor' ? '?module=pages' : '?module=news';
        for (const [width, height] of user === 'admin' ? sizes : [[1440, 900], [390, 844]]) {
          await p.setViewportSize({ width, height });
          for (const colorScheme of ['light', 'dark']) {
            await p.emulateMedia({ colorScheme });
            await p.goto(`${BASE}/admin.php${screen}`, { waitUntil: 'networkidle' });
            await shoot(p, `${user}-${width}-${colorScheme}`);
            found.push(...await axeViolations(p, `${user} ${width} ${colorScheme}`));
            if (width <= 860) { await p.locator('.menu-prepinac').click(); await shoot(p, `${user}-menu-${width}-${colorScheme}`); found.push(...await axeViolations(p, `${user} menu ${width} ${colorScheme}`)); }
          }
        }
        if (user === 'admin') { // the hint of a field that is switched off is read in full contrast (Business details – Open instead)
          await p.setViewportSize({ width: 1440, height: 900 });
          for (const colorScheme of ['light', 'dark']) {
            await p.emulateMedia({ colorScheme });
            await p.goto(`${BASE}/admin.php?module=business`, { waitUntil: 'networkidle' });
            same('a field is switched off there', await p.locator('.neaktivni .napoveda').count() > 0, true);
            found.push(...await axeViolations(p, `business ${colorScheme}`));
          }
        }
      } finally { await ctx.close(); }
    }
    same('axe', found, []);
  });

  await step('4.5.0 frame: the site is as before', async () => {
    sql(`DELETE FROM ka_contacts WHERE id = ${customer}; DELETE FROM ka_requests; INSERT INTO ka_requests SELECT * FROM ka_b7610; INSERT INTO ka_request_messages SELECT * FROM ka_b7610m; DROP TABLE ka_b7610, ka_b7610m;
      DELETE FROM ka_uzivatele_prava WHERE fk_id_user IN (SELECT idu FROM ka_uzivatele WHERE user LIKE 'b7610-%'); DELETE FROM ka_uzivatele WHERE user LIKE 'b7610-%'; ${addons ? `UPDATE ka_nastaveni SET hodnota = '${addons}' WHERE promenna = 'addons_enabled'` : "DELETE FROM ka_nastaveni WHERE promenna = 'addons_enabled'"}`);
    fs.rmSync(`${WEB_DIR}/extensions/hello`, { recursive: true });
    await page.setViewportSize({ width: 1440, height: 900 });
    await visit('/admin.php');
  });
};
