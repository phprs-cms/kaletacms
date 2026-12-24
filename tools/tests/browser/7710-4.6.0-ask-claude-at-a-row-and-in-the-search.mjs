// 4.6.0: "Ask Claude" at a row of Pages, News and collection items and as the last row of the search window (Ctrl/⌘K, the builder
// too) opens a new request that knows the record or the text. What is saved, refused and allowed is in smoke 7700.
export default async (t) => {
  const { page, step, visit, sql, browser, context, watch, axeViolations, builderReady, BASE, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const shoot = (p, name) => (SHOTS ? p.screenshot({ path: `${SHOTS}/a-${name}.png` }) : null);
  const as = (language) => sql(`UPDATE ka_uzivatele SET jazyk = '${language}' WHERE user = 'admin'`);
  const language = sql("SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'").trim();
  const long = 'Kitchens to measure with an island, a dining corner and a pantry behind sliding doors for the family house';
  const build = JSON.stringify({ v: 1, deti: [{ id: 's7710', typ: 'sekce', znacka: 'section', deti: [{ id: 'n7710', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Start 7710' } }] }] });
  const add = (query) => Number(sql(`${query}; SELECT LAST_INSERT_ID()`).trim());
  const built = add(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno, stavba) VALUES ('b7710-built', 'B7710 ${long}', '', 1, 0, NOW(), '${build}')`);
  add("INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno) VALUES ('b7710-plain', 'B7710 Contact', '<p>x</p>', 0, 0, NOW())");
  const news = add(`INSERT INTO ka_novinky (seo_link, titulek, uvod, text, datum, visible, autor, tema) SELECT 'b7710', 'B7710 ${long}', '', '', NOW(), 1, 1, MIN(idt) FROM ka_kategorie`);
  const cars = add("INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('B7710 cars', 'b7710-cars', '[]', 1)");
  const van = add(`INSERT INTO ka_kolekce_polozky (idk, nazev, seo_link, data, zobrazit, datum) VALUES (${cars}, 'B7710 ${long}', 'b7710-van', '{}', 1, NOW())`);
  const lists = [['pages', '/admin.php?module=pages&search=B7710', `page:${built}`], ['news', '/admin.php?module=news&search=B7710', `news:${news}`], ['items', `/admin.php?module=collections&action=items&id=${cars}`, `item:${van}`]];
  const words = { en: ['Ask Claude', (n) => `Ask Claude about ${n}`], cs: ['Zeptejte se Clauda', (n) => `Zeptejte se Clauda na „${n}“`], de: ['Claude fragen', (n) => `Claude fragen zu „${n}“`], es: ['Preguntar a Claude', (n) => `Preguntar a Claude sobre «${n}»`] };
  const field = page.locator('.paleta-pole'), options = page.locator('.paleta-seznam a[role="option"]'), last = options.last();
  const chosen = () => page.locator('.paleta-seznam a[aria-selected="true"]').evaluateAll((as) => as.map((a) => a.querySelector('span')?.textContent ?? a.firstChild.textContent));
  const answered = () => page.waitForFunction(() => { const list = document.getElementById('paleta-seznam'); return list.children.length > 0 && !/Searching…/.test(list.textContent); });
  const openPalette = async () => { await page.keyboard.press('Control+k'); await page.locator('dialog#paleta[open]').waitFor(); };
  const form = async () => { await page.waitForURL(/module=requests&action=new$/); await page.locator('#req-text').waitFor(); return page.locator('#req-text').inputValue(); };

  try {
    await step('4.6.0 rows: one Ask Claude per row – a quiet link beside the action, in the ⋯ menu when it has no room, its icon on a phone – in en, cs, de and es from 1440 to 320 px, the rows as high as before, nothing sideways', async () => {
      try {
        for (const [lang, [label, about]] of Object.entries(words)) {
          as(lang);
          for (const [width, height] of [[1440, 900], [1365, 800], [1100, 800], [390, 844], [360, 740], [320, 640]]) {
            await page.setViewportSize({ width, height });
            for (const [name, url, record] of lists) {
              await visit(url);
              const at = `${lang} ${width} ${name}`, row = page.locator('table.vypis-strucny tbody tr', { has: page.locator(`a[href$="about=${record}"]`) });
              if ((lang === 'en' || lang === 'cs') && [1440, 1100, 390].includes(width)) { await shoot(page, `${name}-${lang}-${width}-light`); }
              const link = row.getByRole('link', { name: about(`B7710 ${long}`), exact: true }), beside = await link.count();
              const inMenu = width === 1100;
              same(`${at}: beside the action`, beside, inMenu ? 0 : 1);
              const box = await row.locator('td.akce').evaluate((td) => { const r = td.getBoundingClientRect(), seen = [...td.children].filter((e) => e.checkVisibility()).map((e) => e.getBoundingClientRect());
                return { inside: seen.every((b) => b.left >= r.left - 1 && b.right <= r.right + 1), line: seen.every((b) => Math.abs(b.top + b.height / 2 - seen[0].top - seen[0].height / 2) < 3), row: Math.round(td.parentElement.getBoundingClientRect().height), name: Math.round(td.parentElement.querySelector('.vypis-nazev > a').getBoundingClientRect().height), wide: document.documentElement.scrollWidth - innerWidth }; });
              same(`${at}: the actions stand on one line inside the row, nothing scrolls sideways`, [box.inside, box.line, box.wide <= 0], [true, true, true]);
              if (!inMenu) { same(`${at}: quiet beside the row's own action`, await link.evaluate((a) => { const s = getComputedStyle(a); return [s.fontWeight, s.color !== getComputedStyle(document.body).color]; }), ['400', true]); }
              if (width <= 640) { const b = await link.boundingBox(); same(`${at}: the icon alone, for a finger`, [Math.round(b.width), b.height >= 40, await link.locator('span').isVisible()], [44, true, false]); }
              if (width === 320 && (lang === 'en' || lang === 'de')) { await shoot(page, `${name}-${lang}-320-light`); }
              if (width <= 640) { same(`${at}: ⋯ is wide enough for a finger`, Math.round((await row.locator('.radek-vice').boundingBox()).width), 44); }
              if (width > 640 && box.row > Math.max(52, box.name + 30)) { throw new Error(`${at}: the row is ${box.row} px high, its name ${box.name}`); }
              await row.locator('.radek-vice').click();
              same(`${at}: once, menu open`, await link.count(), 1);
              same(`${at}: its words`, (await link.textContent()).trim(), label);
              if (inMenu) { same(`${at}: the first of the menu`, await row.locator('.radek-vice-menu').evaluate((m) => [...m.children].find((e) => e.checkVisibility()).classList.contains('zeptat-se')), true); }
              if (lang === 'cs' && inMenu) { await shoot(page, `${name}-menu-${width}-light`); }
              await page.keyboard.press('Escape');
            }
          }
        }
      } finally { as('en'); await page.setViewportSize({ width: 1440, height: 900 }); }
    });

    await step('4.6.0 rows: the words only where a name keeps its room – an icon with a tooltip on a narrower screen and beside the Language column', async () => {
      const keys = "'extensions', 'additional_languages'", quote = (v) => (v || '').replace(/\\/g, '\\\\').replace(/'/g, "''");
      const saved = sql(`SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN (${keys})`).split('\n').filter(Boolean).map((l) => l.split('\t'));
      const set = (key, value) => sql(`INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('${key}', '${quote(value)}') ON DUPLICATE KEY UPDATE hodnota = VALUES(hodnota)`);
      const extensions = (saved.find(([k]) => k === 'extensions') || ['', ''])[1].split(',').filter((x) => x && x !== 'jazyky');
      const hours = add(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno, zmenil, stavba, stavba_koncept) VALUES ('b7710-kitchens', 'B7710 Kitchens to measure and a pantry', '', 1, 0, NOW(), 1, '${build}', '${build.replace('Start', 'Draft')}')`);
      try {
        for (const [languages, width, wordsShown] of [[false, 1440, true], [false, 1366, false], [true, 1440, false], [true, 1366, false]]) {
          set('extensions', [...extensions, ...(languages ? ['jazyky'] : [])].join(','));
          set('additional_languages', languages ? 'de' : '');
          await page.setViewportSize({ width, height: 900 });
          await visit(lists[0][1]);
          const at = `${languages ? 'two languages' : 'one language'} ${width}`, row = page.locator('table.vypis-strucny tbody tr', { has: page.locator(`a[href$="about=page:${hours}"]`) });
          same(`${at}: the Language column`, await row.locator('td.vypis-jazyk').count(), languages ? 1 : 0);
          const link = row.locator('td.akce > .zeptat-se');
          same(`${at}: beside the action, its words, its tooltip`, [await link.isVisible(), await link.locator('span').isVisible(), await link.getAttribute('title')], [true, wordsShown, 'Ask Claude about B7710 Kitchens to measure and a pantry']);
          const tall = Math.round((await row.boundingBox()).height);
          if (width >= 1440 && tall > 52) { throw new Error(`${at}: the row is ${tall} px high, at most 52 expected`); }
        }
      } finally {
        sql(`DELETE FROM ka_nastaveni WHERE promenna IN (${keys}); DELETE FROM ka_stranky WHERE ids = ${hours}`);
        for (const [k, v] of saved) { set(k, v); }
        await page.setViewportSize({ width: 1440, height: 900 });
      }
    });

    await step('4.6.0 rows: axe in light and dark, the lists and the form', async () => {
      const ctx = await browser.newContext({ storageState: await context.storageState(), bypassCSP: true, locale: 'en-GB' }), p = await ctx.newPage(); watch(p);
      try {
        for (const scheme of ['light', 'dark']) {
          await p.emulateMedia({ colorScheme: scheme });
          for (const [width, height] of [[1440, 900], [1100, 800], [390, 844]]) {
            await p.setViewportSize({ width, height });
            for (const [name, url] of [...lists, ['form', `/admin.php?module=requests&action=new&about=page:${built}`]]) {
              await p.goto(BASE + url, { waitUntil: 'networkidle' });
              if (scheme === 'dark' || name === 'form') { await shoot(p, `${name}-en-${width}-${scheme}`); }
              if (name === 'form') { same(`the button for files looks like the others at ${width} px`, await p.locator('input[type="file"]').first().evaluate((i) => { const s = getComputedStyle(i, '::file-selector-button'); return [s.borderRadius, s.minHeight]; }), ['6px', width === 390 ? '44px' : '36px']); await p.locator('input[type="file"]').first().scrollIntoViewIfNeeded(); await shoot(p, `form-files-${width}-${scheme}`); }
              const found = await axeViolations(p, `4.6.0 ${name} ${width} ${scheme}`);
              if (found.length) { throw new Error(found.join(', ')); }
            }
          }
        }
      } finally { await ctx.close(); }
    });

    await step('4.6.0 rows: Enter on Ask Claude opens the form about that page, ready to write; another choice is said above the text', async () => {
      await visit(lists[0][1]);
      await page.getByRole('link', { name: `Ask Claude about B7710 ${long}`, exact: true }).focus();
      await page.keyboard.press('Enter');
      await page.waitForURL(/action=new&about=page:\d+$/);
      const name = page.locator('#req-about-name');
      same('the page is named', await name.innerText(), `It is about: B7710 ${long}`);
      same('the focus', await page.evaluate(() => document.activeElement.id), 'req-text');
      await page.selectOption('#req-about', { label: 'B7710 Contact' });
      same('another page', await name.locator('strong').textContent(), 'B7710 Contact');
      await page.fill('input[name="about_url"]', '/prices');
      same('a pasted address', await name.locator('strong').textContent(), '/prices');
      await page.fill('input[name="about_url"]', '');
      await page.selectOption('#req-about', '');
      same('the site in general: nothing is said', await name.isVisible(), false);
      await page.selectOption('#req-about', { label: 'B7710 Contact' });
      await page.keyboard.press('Tab');
      await page.fill('#req-text', 'B7710 change the phone number. The rest stays.');
      await Promise.all([page.waitForURL(/action=detail/), page.locator('form.formular button[type="submit"]').click()]);
      same('saved', sql("SELECT CONCAT(title, '|', about LIKE 'page:%') FROM ka_requests WHERE title LIKE 'B7710%'").trim(), 'B7710 change the phone number.|1');
    });

    await step('4.6.0 search window: the last row asks Claude; Enter goes there only after an answer that found nothing', async () => {
      await visit('/admin.php');
      const typed = 'b7710 $& new <b>photo</b> in the footer';
      let release; const held = new Promise((done) => { release = done; });
      await page.route(/action=palette_search/, async (route) => { await held; await route.continue(); });
      await openPalette();
      same('nothing typed: no such row', await options.filter({ hasText: 'Ask Claude:' }).count(), 0);
      const place = await page.locator('.paleta-seznam').boundingBox();
      await page.mouse.move(place.x + 80, place.y + 20); await page.mouse.move(place.x + 80, place.y + 50); // the mouse rests where the row will appear
      await field.fill(typed);
      same('still searching: the row is there, not chosen, nothing is announced', [await last.textContent(), await chosen(), await field.getAttribute('aria-activedescendant')], [`Ask Claude: ${typed}`, [], null]);
      await page.keyboard.press('Enter');
      same('Enter while it searches does nothing', [new URL(page.url()).search, await page.locator('dialog#paleta[open]').count()], ['', 1]);
      release();
      await answered();
      await page.unroute(/action=palette_search/);
      same('found nothing: the row is chosen, last and said to a reader', [await chosen(), await options.count(), await field.getAttribute('aria-activedescendant')], [[`Ask Claude: ${typed}`], 1, 'paleta-moznost-0']);
      await shoot(page, 'palette-en-1440-light');
      await page.keyboard.press('Enter');
      same('the form holds the text', await form(), typed);
      same('ready to go on writing', await page.evaluate(() => [document.activeElement.id, document.activeElement.selectionStart === document.activeElement.value.length]), ['req-text', true]);
      same('nothing saved', sql("SELECT COUNT(*) FROM ka_requests WHERE text LIKE '%photo%'").trim(), '0');
      const asked = []; const onDialog = (d) => { asked.push(d.type()); d.accept(); };
      page.on('dialog', onDialog); await visit('/admin.php'); page.off('dialog', onDialog);
      same('leaving the unsaved text asks', asked, ['beforeunload']);
      await openPalette();
      same('not among Recently opened', await options.filter({ hasText: 'photo' }).count(), 0);
      await page.keyboard.press('Escape');
    });

    await step('4.6.0 signed out in another tab: the typed text stays – in the search window of the administration and of the builder and in the form (the box of the Dashboard: 7630)', async () => {
      const ctx = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB', viewport: { width: 1440, height: 900 } }), p = await ctx.newPage(); watch(p);
      p.on('dialog', (d) => d.accept());
      const cookies = await ctx.cookies(), gone = p.locator('dialog[data-signed-out-dialog][open]');
      const refused = async (what, held, text) => { await gone.waitFor(); same(`${what}: the text stays`, await p.locator(held).inputValue(), text); await gone.locator('button').click(); same(`${what}: back at it`, [await p.locator(held).isVisible(), await p.locator(held).inputValue()], [true, text]); await ctx.addCookies(cookies); };
      try {
        for (const [what, url] of [['the administration', '/admin.php?module=pages'], ['the builder', `/admin.php?module=pages&action=builder&id=${built}`]]) {
          const text = `b7710 change the opening hours in ${what}`;
          await p.goto(BASE + url, { waitUntil: 'networkidle' });
          await p.keyboard.press('Control+k');
          await p.locator('.paleta-pole').fill(text);
          await p.locator('.paleta-ask[aria-selected="true"]').waitFor();
          await ctx.clearCookies();
          await p.locator('.paleta-ask').click();
          await refused(what, '.paleta-pole', text);
          await p.locator('.paleta-ask').click(); // signed in again
          await p.waitForURL(/module=requests&action=new$/);
          same(`${what}: signed in again, the text goes on`, await p.locator('#req-text').inputValue(), text);
        }
        await p.fill('#req-text', 'B7710 signed out while writing.');
        await ctx.clearCookies();
        await p.locator('form.formular button[type="submit"]').click();
        await refused('the form', '#req-text', 'B7710 signed out while writing.');
        await Promise.all([p.waitForURL(/action=detail/), p.locator('form.formular button[type="submit"]').click()]);
        same('saved once', sql("SELECT COUNT(*) FROM ka_requests WHERE title = 'B7710 signed out while writing.'").trim(), '1');
      } finally { await ctx.close(); }
    });

    await step('4.6.0 search window: a real result goes first; ↑ from the first row reaches Ask Claude; a long text is cut to the eye only', async () => {
      await visit('/admin.php');
      await openPalette();
      await field.fill('B7710 Contact');
      await options.filter({ hasText: /^B7710 Contact/ }).waitFor();
      same('the page is chosen, Ask Claude is last', [(await chosen())[0], await last.textContent()], ['B7710 Contact', 'Ask Claude: B7710 Contact']);
      await shoot(page, 'palette-found-en-1440-light');
      // under a long list the row stays in sight, and no chosen row hides behind it
      await field.fill('er');
      const over = () => page.evaluate(() => { const list = document.getElementById('paleta-seznam'), box = list.getBoundingClientRect(), ask = list.querySelector('.paleta-ask').getBoundingClientRect(), on = list.querySelector('[aria-selected="true"]').getBoundingClientRect(); return [list.scrollHeight > list.clientHeight, ask.bottom <= box.bottom + 1 && ask.top >= box.top, on.bottom <= ask.top + 1 || on.top === ask.top]; });
      await page.waitForFunction(() => document.querySelectorAll('.paleta-seznam a').length > 8);
      for (let i = 0; i < 9; i++) { same(`a long list, ${i}× ↓`, await over(), [true, true, true]); await page.keyboard.press('ArrowDown'); }
      await shoot(page, 'palette-long-list-en-1440-light');
      await field.fill('B7710 Contact');
      await options.filter({ hasText: /^B7710 Contact/ }).waitFor();
      await page.waitForFunction(() => document.querySelector('.paleta-seznam [aria-selected="true"]')?.textContent.startsWith('B7710 Contact'));
      await page.keyboard.press('ArrowUp');
      same('↑', await chosen(), ['Ask Claude: B7710 Contact']);
      await page.keyboard.press('ArrowDown');
      same('↓', await chosen(), ['B7710 Contact']);
      await Promise.all([page.waitForURL(/module=pages&action=(edit|builder)/), page.keyboard.press('Enter')]);
      const whole = `B7710 ${'a sentence about the kitchen and its island '.repeat(60)}`.trim();
      await page.setViewportSize({ width: 390, height: 844 });
      try {
        await visit('/admin.php');
        await page.evaluate(() => document.querySelector('[data-paleta]').click());
        await field.fill(whole);
        await answered();
        const box = await last.evaluate((a) => [Math.round(a.getBoundingClientRect().height), a.getBoundingClientRect().right <= innerWidth, a.querySelector('span').scrollWidth > a.querySelector('span').clientWidth]);
        if (box[0] > 48 || !box[1] || !box[2]) { throw new Error(`the long row: ${box}`); }
        await shoot(page, 'palette-long-en-390-light');
        await last.click();
        same('the whole text went on', await form(), whole);
      } finally { await page.setViewportSize({ width: 1440, height: 900 }); }
    });

    await step('4.6.0 search window in the builder: the change is saved, then the form opens with the text; axe in light and dark', async () => {
      const dialogs = []; const onDialog = (d) => { dialogs.push(d.type()); d.accept(); };
      page.on('dialog', onDialog);
      try {
        await visit('/admin.php'); // from the unsaved text of the step before
        dialogs.length = 0;
        await visit(`/admin.php?module=pages&action=builder&id=${built}#element=n7710`);
        await builderReady();
        await page.locator('.st-pravy .st-pole', { hasText: 'Text' }).locator('textarea, [contenteditable], input[type="text"]').first().fill('Changed 7710');
        await openPalette();
        await field.fill('b7710 make this page shorter');
        await answered();
        same('chosen', await chosen(), ['Ask Claude: b7710 make this page shorter']);
        await shoot(page, 'palette-builder-en-1440-light');
        await page.keyboard.press('Enter');
        same('the text', await form(), 'b7710 make this page shorter');
        same('the draft is saved, nobody asked', [sql(`SELECT JSON_UNQUOTE(JSON_EXTRACT(stavba_koncept, '$.deti[0].deti[0].obsah.text')) FROM ka_stranky WHERE ids = ${built}`).trim(), dialogs], ['Changed 7710', []]);
        await visit('/admin.php');
      } finally { page.off('dialog', onDialog); }
      const ctx = await browser.newContext({ storageState: await context.storageState(), bypassCSP: true, locale: 'en-GB', viewport: { width: 1440, height: 900 } }), p = await ctx.newPage(); watch(p);
      try {
        for (const scheme of ['light', 'dark']) {
          await p.emulateMedia({ colorScheme: scheme });
          await p.goto(`${BASE}/admin.php`, { waitUntil: 'networkidle' });
          await p.keyboard.press('Control+k');
          await p.locator('.paleta-pole').fill('b7710 nothing');
          await p.locator('.paleta-ask[aria-selected="true"]').waitFor();
          if (scheme === 'dark') { await shoot(p, 'palette-en-1440-dark'); }
          const found = await axeViolations(p, `4.6.0 palette ${scheme}`);
          if (found.length) { throw new Error(found.join(', ')); }
        }
      } finally { await ctx.close(); }
    });
  } finally {
    as(language);
    sql(`DELETE FROM ka_requests WHERE title LIKE 'B7710%'; DELETE FROM ka_stranky WHERE seo_link LIKE 'b7710%'; DELETE FROM ka_novinky WHERE seo_link LIKE 'b7710%'; DELETE FROM ka_kolekce_polozky WHERE idk = ${cars}; DELETE FROM ka_kolekce WHERE idk = ${cars}`);
  }
};
