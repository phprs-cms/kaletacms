// 4.7.0: a news item behaves like a page – the bar with Save is in view all the way down and covers no field, Save stays and
// its message leads to the site, one item goes to the trash from its ⋯ menu and from its form with a question, and Undo brings
// it back; the list of Pages fits a narrow window without a sideways scroll. What the server refuses is in smoke 7780.
export default async (t) => {
  const { BASE, SHOTS, browser, context, watch, sql, step, axeViolations } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const add = (query) => Number(sql(`SET NAMES utf8mb4; ${query}; SELECT LAST_INSERT_ID()`).trim());
  const admin = Number(sql("SELECT idu FROM ka_uzivatele WHERE user = 'admin'").trim()), language = sql("SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'").trim();
  const speak = (code) => sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE idu = ${admin}`);
  const features = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'").trim(), languages = sql("SELECT COALESCE(MAX(hodnota), '') FROM ka_nastaveni WHERE promenna = 'additional_languages'").trim();
  const build = JSON.stringify({ v: 1, deti: [{ id: 's7780', typ: 'sekce', znacka: 'section', deti: [{ id: 'n7780', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Kitchens' } }] }] });
  const row = (id) => sql(`SELECT CONCAT(visible, '|', smazano IS NOT NULL) FROM ka_novinky WHERE idc = ${id}`).trim();
  let ctx, p;
  const shoot = (name) => (SHOTS ? p.screenshot({ path: `${SHOTS}/7780-${name}.png` }) : null);
  const open = (query) => p.goto(`${BASE}/admin.php${query}`, { waitUntil: 'networkidle' });
  const message = async () => (await p.locator('.hlaska').first().textContent()).replace(/\s+/g, ' ').trim();
  speak('en');
  const category = add("INSERT INTO ka_kategorie (nazev, seo_link, popis) VALUES ('B7780 Workshop', 'b7780', '')");
  const news = (slug, title, visible) => add(`INSERT INTO ka_novinky (seo_link, titulek, uvod, text, tema, autor, datum, visible, zmeneno) VALUES ('b7780-${slug}', '${title}', '<p>Visit the workshop on Saturday morning.</p>', '${'<p>We open the workshop, show how a kitchen is made and answer questions.</p>'.repeat(30)}', ${category}, ${admin}, NOW() - INTERVAL 1 DAY, ${visible}, NOW())`);
  const live = news('open-day', 'Open day in the joinery workshop', 1), draft = news('new-colours', 'New colours of kitchen doors for the spring', 0);

  try {
    ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 900 }, locale: 'en-GB', bypassCSP: true }); // only so axe can be injected
    p = await ctx.newPage(); watch(p);

    await step('4.7.0 news form: Save is in view all the way down on a computer and a phone, light and dark, covers no field in focus and the last of the settings; axe', async () => {
      for (const [width, height] of [[1440, 900], [1024, 768], [390, 844], [320, 640]]) {
        await p.setViewportSize({ width, height });
        for (const colorScheme of ['light', 'dark']) {
          await p.emulateMedia({ colorScheme });
          await open(`?module=news&action=edit&id=${live}`);
          await shoot(`form-${width}-${colorScheme}`);
          const wrong = await p.evaluate(async () => {
            const bar = document.querySelector('.formular-clanek > .ulozit-pruh'), form = bar.closest('form'), save = bar.querySelector('[data-save-shortcut]'), out = [];
            const settle = () => new Promise((r) => { setTimeout(r, 40); });
            document.querySelectorAll('.formular-clanek details').forEach((d) => { d.open = true; });
            const end = form.getBoundingClientRect().bottom + scrollY - innerHeight;
            for (const part of [0, 0.3, 0.6, 1]) {
              scrollTo(0, end * part); await settle();
              const box = save.getBoundingClientRect();
              if (box.top < 0 || box.bottom > innerHeight || document.elementFromPoint(box.left + 9, box.top + 9)?.closest('button') !== save) { out.push(`Save is not in view at ${part}`); }
            }
            scrollTo(0, 0);
            for (const field of form.querySelectorAll('input, select, textarea, .editor-plocha')) {
              if (field.disabled || field.offsetParent === null || field.type === 'hidden' || field.tabIndex < 0) { continue; }
              field.focus(); await settle();
              const covered = Math.min(field.getBoundingClientRect().bottom, field.getBoundingClientRect().top + 40) - bar.getBoundingClientRect().top;
              if (document.activeElement === field && covered > 1) { out.push(`${field.name || field.className} is ${Math.round(covered)} px under the bar`); }
            }
            if (document.documentElement.scrollWidth > innerWidth) { out.push(`the page scrolls sideways: ${[...document.querySelectorAll('main *')].filter((e) => e.checkVisibility() && e.getBoundingClientRect().right > innerWidth).slice(0, 6).map((e) => `${e.tagName}.${e.className} “${e.textContent.trim().slice(0, 30)}” ${Math.round(e.getBoundingClientRect().right)}`).join(', ')}`); }
            return out;
          });
          same(`${width} ${colorScheme}`, wrong, []);
          const found = await axeViolations(p); if (found.length) { throw new Error(`axe ${width} ${colorScheme}: ${JSON.stringify(found)}`); }
        }
      }
      await p.emulateMedia({ colorScheme: 'light' });
    });

    await step('4.7.0 news form: Enter in the title and Save stay in the form, the message leads to the site; Save and close returns to the list', async () => {
      await p.setViewportSize({ width: 1440, height: 900 });
      await open(`?module=news&action=edit&id=${live}`);
      same('the buttons', await p.locator('.ulozit-pruh button').allTextContents(), ['Save', 'Save and close']);
      await p.fill('#titulek', 'Open day in the joinery workshop 2027');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.press('#titulek', 'Enter')]);
      same('stays', [p.url().includes(`action=edit&id=${live}`), await message()], [true, 'Saved. The news item is on the site. View on site']);
      const link = p.locator('.hlaska a');
      same('the link', [await link.getAttribute('target'), (await link.getAttribute('href')).endsWith('/b7780-open-day')], ['_blank', true]);
      const page = await ctx.request.get(new URL(await link.getAttribute('href'), BASE).href);
      same('the item is there', [page.status(), (await page.text()).includes('Open day in the joinery workshop 2027')], [200, true]);
      await shoot('saved');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.getByRole('button', { name: 'Save and close' }).click()]);
      same('the list', [p.url().endsWith('module=news'), await message()], [true, 'Saved. The news item is on the site. View on site']);
    });

    await step('4.7.0: one news item to the trash from its ⋯ menu – the question, Cancel, Undo; from its form too; axe, light and dark', async () => {
      const list = `?module=news&category=${category}`;
      for (const [width, height, colorScheme] of [[1440, 900, 'light'], [390, 844, 'dark'], [1440, 900, 'dark'], [390, 844, 'light']]) {
        await p.setViewportSize({ width, height }); await p.emulateMedia({ colorScheme });
        sql(`UPDATE ka_novinky SET visible = 1 WHERE idc = ${live}`);
        await open(list);
        const more = p.locator(`[popovertarget="vice-novinka-${live}"]`);
        await more.click(); await shoot(`menu-${width}-${colorScheme}`);
        await p.locator(`#vice-novinka-${live}`).getByRole('button', { name: 'Move to trash' }).click();
        const dialog = p.locator('dialog.potvrzeni[open]'); await dialog.waitFor(); await shoot(`question-${width}-${colorScheme}`);
        same('the question', await dialog.locator('p').textContent(), 'Move the news item to the trash? It disappears from the site; you can restore it for 30 days, as a draft.');
        await dialog.getByRole('button', { name: 'Cancel' }).click();
        same('Cancel', [row(live), await more.evaluate((e) => e === document.activeElement)], ['1|0', true]);
        await more.click(); await p.locator(`#vice-novinka-${live}`).getByRole('button', { name: 'Move to trash' }).click();
        await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), dialog.getByRole('button', { name: 'Move to trash' }).click()]);
        same('in the trash', [row(live), row(draft), await message()], ['0|1', '0|0', 'The news item is in the trash. You can restore it for 30 days; it comes back as a draft. Undo']);
        await shoot(`undo-${width}-${colorScheme}`);
        const undo = p.locator('.hlaska').getByRole('button', { name: 'Undo' });
        const tall = (await undo.boundingBox()).height; if (tall < (width < 500 ? 44 : 24)) { throw new Error(`Undo is ${tall} px tall at ${width}`); }
        const found = await axeViolations(p); if (found.length) { throw new Error(`axe ${width} ${colorScheme}: ${JSON.stringify(found)}`); }
        await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), undo.click()]);
        same('Undo', [row(live), await message()], ['0|0', 'The news item is back as a draft. Visitors see it once it is published.']);
      }
      await p.setViewportSize({ width: 1440, height: 900 }); await p.emulateMedia({ colorScheme: 'light' });
      await open(`?module=news&action=edit&id=${draft}`);
      await p.locator('.akce-dole').getByRole('button', { name: 'Move to trash' }).click();
      same('a draft does not disappear from the site', await p.locator('dialog.potvrzeni[open] p').textContent(), 'Move the news item to the trash? You can restore it for 30 days, as a draft.');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('dialog.potvrzeni[open]').getByRole('button', { name: 'Move to trash' }).click()]);
      same('from the form', [row(draft), p.url().endsWith('module=news')], ['0|1', true]);
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('.hlaska').getByRole('button', { name: 'Undo' }).click()]);
      // the ticked rows: one way to the trash, and it asks
      await open(list);
      await p.locator('[data-vybrat-vse]').check(); await p.locator('select[name="provest"]').selectOption('kos');
      await p.locator('#hromadne').getByRole('button', { name: 'Apply' }).click(); await p.locator('dialog.potvrzeni[open]').waitFor(); await shoot('bulk');
      same('the ticked rows', [await p.locator('dialog.potvrzeni p').textContent(), row(draft)], ['Move the selected news items to the trash? They disappear from the site; you can restore them for 30 days, as drafts.', '0|0']);
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('dialog.potvrzeni').getByRole('button', { name: 'Move to trash' }).click()]);
      same('both', [row(live), row(draft)], ['0|1', '0|1']);
    });

    await step('4.7.0: a page to the trash from its ⋯ menu and back with Undo, hidden', async () => {
      const id = add("INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('b7780-back', 'B7780 back', '<p>x</p>', 1, 0)"), state = () => sql(`SELECT CONCAT(zobrazit, '|', smazano IS NOT NULL) FROM ka_stranky WHERE ids = ${id}`).trim();
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await p.setViewportSize({ width, height });
        await open('?module=pages');
        await p.locator(`[popovertarget="vice-stranka-${id}"]`).click();
        await p.locator(`#vice-stranka-${id}`).getByRole('button', { name: 'Move to trash' }).click();
        await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('dialog.potvrzeni[open]').getByRole('button', { name: 'Move to trash' }).click()]);
        same('in the trash', [state(), await message()], ['0|1', 'The page is in the trash. You can restore it for 30 days; it comes back hidden. Undo']);
        await shoot(`page-undo-${width}`);
        await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('.hlaska').getByRole('button', { name: 'Undo' }).click()]);
        same('Undo', [state(), await message()], ['0|0', 'The page has been restored as hidden – publish it in its settings.']);
      }
      await p.setViewportSize({ width: 1440, height: 900 });
    });

    await step('4.7.0 Pages: no sideways scroll in a narrow window, with a page hidden until published, drafts and a name of one long word, in en, cs, de and es, with a column of languages too', async () => {
      for (const [slug, name, state] of [['references-and-realised-projects', 'References and realised projects of the workshop from 2024 to 2026', "1, 1, 0, NULL"], ['kitchens-made-to-measure', 'Kitchens made to measure', '1, 1, 0, @d'], ['wardrobes', 'Wardrobes and built-in furniture', '0, 1, 1, @d'], ['prices', 'Prices', '0, 0, 0, NULL'],
        ['privacy', 'Datenschutzbestimmungen', '1, 1, 0, NULL'], ['company', 'Donaudampfschifffahrtsgesellschaftskapitän', '1, 1, 0, @d']]) {
        const id = add(`SET @d = '${build}'; INSERT INTO ka_stranky (seo_link, titulek, text, zmeneno, zmenil, stavba, zobrazit, v_menu, show_on_publish, stavba_koncept) VALUES ('b7780-${slug}', 'B7780 ${name}', '', NOW(), ${admin}, ${state.startsWith('1') ? '@d' : 'NULL'}, ${state})`);
        if (state.includes('@d')) { sql(`INSERT INTO ka_protokol (cas, kdo, jmeno, via, modul, akce, popis) VALUES (NOW() + INTERVAL 1 SECOND, ${admin}, 'Petr Dub', 'Claude', 'pages', 'draft edited', '#${id} B7780')`); }
      }
      const wide = []; // 861: the menu appears beside the list, which is the narrowest there
      for (const more of [false, true]) {
        if (more) { sql(`UPDATE ka_nastaveni SET hodnota = '${features},jazyky' WHERE promenna = 'extensions'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', 'de')`); }
        for (const code of ['en', 'cs', 'de', 'es']) {
          speak(code);
          await open('?module=pages');
          same(`${code}: the languages`, await p.locator('table.vypis thead th').count(), more ? 8 : 7);
          for (const width of [641, 700, 768, 860, 861, 880, 900, 960, 1024, 1080, 1100, 1200, 1220, 1280]) {
            await p.setViewportSize({ width, height: 900 });
            const [over, page, nav, name] = await p.locator('table.vypis-strucny').evaluate((e) => { const box = e.closest('.tab-obal'); return [box.scrollWidth - box.clientWidth, document.documentElement.scrollWidth - innerWidth, e.querySelector('td.vypis-navic').checkVisibility(), Math.round(Math.min(...[...e.querySelectorAll('td.vypis-nazev')].map((n) => n.clientWidth)))]; });
            if (over > 0 || page > 0) { wide.push(`${code}${more ? ' + language' : ''} ${width}: ${over}/${page} nav ${nav} name ${name}`); }
            if (!more && (code === 'de' || code === 'cs')) { await shoot(`pages-${code}-${width}`); }
          }
        }
      }
      if (wide.length) { throw new Error(`wider than the window: ${wide.join('; ')}`); }
      sql(`UPDATE ka_nastaveni SET hodnota = '${features}' WHERE promenna = 'extensions'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '${languages}')`);
      speak('cs'); await p.setViewportSize({ width: 1024, height: 800 });
      for (const colorScheme of ['light', 'dark']) {
        await p.emulateMedia({ colorScheme }); await open('?module=pages'); await shoot(`pages-1024-${colorScheme}`);
        const found = await axeViolations(p); if (found.length) { throw new Error(`axe ${colorScheme}: ${JSON.stringify(found)}`); }
      }
    });
  } finally {
    speak(language); await ctx?.close();
    sql(`UPDATE ka_nastaveni SET hodnota = '${features}' WHERE promenna = 'extensions'; REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('additional_languages', '${languages}');
      DELETE FROM ka_novinky WHERE tema = ${category}; DELETE FROM ka_kategorie WHERE idt = ${category}; DELETE FROM ka_protokol WHERE popis LIKE '%B7780'; DELETE FROM ka_stranky WHERE seo_link LIKE 'b7780-%'`);
  }
};
