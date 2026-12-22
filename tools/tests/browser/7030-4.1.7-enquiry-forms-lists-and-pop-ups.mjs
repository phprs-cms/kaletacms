// Kaleta browser steps 7030 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.7: the enquiry form with a keyboard, after an error and after Back; the
// borders of form fields on the three starters (WCAG 1.4.11, unit 7022 checks the style presets).
export default async (t) => {
  const { BASE, browser, sql, watch, step, SHOTS, WEB_DIR, CHROME, require, execFileSync, STARTER_SITES } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code} Kaleta\\Core\\PageCache::clear();`], { cwd: WEB_DIR, encoding: 'utf8' });
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  const enquiries = () => parseInt(sql("SELECT COUNT(*) FROM ka_poptavky WHERE data LIKE '%Visitor 7021%'"), 10);
  const cleanUp = () => { sql("DELETE FROM ka_poptavky WHERE data LIKE '%Visitor 7021%'; DELETE FROM ka_kontrola_ip WHERE typ = 'formular'; DELETE FROM ka_stranky WHERE seo_link LIKE 'b7021-%'; DELETE FROM ka_popupy WHERE adresa = 'b7030'");
    php(`foreach ($db->all("SELECT idk FROM {kolekce} WHERE nazev IN ('Branches 7030', 'Stores 7030')") as $r) { Kaleta\\Builder\\Collections::delete($db, (int) $r["idk"]); }`); };
  cleanUp();
  const field = (type, label, required = false, more = '') => `["typ" => "${type}", "popisek" => "${label}", "povinne" => ${required}${more}]`;
  const pages = {
    'b7021-options': [field('text', 'Name', true), field('email', 'Email', true), field('zaskrtnuti', 'Rooms', true, ', "moznosti_zaskrtnuti" => "Kitchen\\nStairs\\nBathroom"')],
    'b7021-steps-required': [field('text', 'Name', true), field('krok', 'Details'), field('textarea', 'Message', true), field('krok', 'Contact'), field('email', 'Email', true)],
    'b7021-steps-optional': [field('text', 'Name', true), field('krok', 'Details'), field('textarea', 'Message')],
  };
  for (const [slug, fields] of Object.entries(pages)) {
    php(`$build = Kaleta\\Builder\\Build::sanitize(["v" => 1, "deti" => [Kaleta\\Builder\\Build::fresh("sekce", [], [["id" => "b7021f"] + Kaleta\\Builder\\Build::fresh("formular", ["nazev" => "Form 7021", "tlacitko" => "Send", "pole" => [${fields.join(', ')}]])])]])[0];
      $db->insert("stranky", ["seo_link" => "${slug}", "titulek" => "Form", "text" => "", "v_menu" => 0, "zobrazit" => 1, "stavba" => Kaleta\\Builder\\Build::toJson($build)]);`);
  }
  const visitor = async (path, fn, from = browser, options = {}) => {
    const ctx = await from.newContext({ viewport: { width: 1280, height: 900 }, locale: 'en-GB', ...options });
    const p = await ctx.newPage(); watch(p);
    try {
      await p.goto(`${BASE}/${path}`, { waitUntil: 'networkidle' });
      if (await p.locator('#cookies-lista:not([hidden]) [data-cookies="nic"]').count()) { await p.locator('#cookies-lista [data-cookies="nic"]').click(); }
      await fn(p);
      await p.waitForTimeout(500);
    } finally { await ctx.close(); }
  };

  try {
    await step('4.1.7 Enquiry form refused for a wrong e-mail: the ticked options stay ticked and the focus is in the e-mail field; a required group says so in its name', async () => {
      await visitor('b7021-options', async (p) => {
        must(await p.locator('fieldset[aria-required]').count() === 0, 'a fieldset has aria-required, which its role does not allow');
        must(/^Rooms \*\s*\((.+)\)$/.test((await p.locator('.ka-pole-zaskrtnuti legend').textContent()).trim()), `the legend is "${await p.locator('.ka-pole-zaskrtnuti legend').textContent()}"`);
        await p.locator('[name="p0"]').fill('Visitor 7021');
        await p.locator('[name="p1"]').fill('jan@example');
        await p.locator('[name="p2[]"][value="Kitchen"]').check();
        await p.locator('[name="p2[]"][value="Stairs"]').check();
        await Promise.all([p.waitForURL(/result=pole/, { timeout: 15000 }), p.locator('form[data-formular] button[type="submit"]').click()]);
        await p.waitForFunction(() => document.activeElement !== document.body, null, { timeout: 5000 }).catch(() => { throw new Error('the focus stayed at the top of the page'); });
        const after = await p.evaluate(() => ({ focus: document.activeElement.name, ticked: [...document.querySelectorAll('[name="p2[]"]:checked')].map((el) => el.value), name: document.querySelector('[name="p0"]').value,
          inView: document.activeElement.getBoundingClientRect().top >= 0 && document.activeElement.getBoundingClientRect().bottom <= innerHeight }));
        must(JSON.stringify(after) === JSON.stringify({ focus: 'p1', ticked: ['Kitchen', 'Stairs'], name: 'Visitor 7021', inView: true }), `after the error: ${JSON.stringify(after)}`);
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7021-form-error.png` }); }
      });
    });

    await step('4.1.7 Form in steps: Enter in the first step goes to the next one – it neither sends an unfinished enquiry nor does nothing', async () => {
      for (const [path, count] of [['b7021-steps-optional', 2], ['b7021-steps-required', 3]]) {
        await visitor(path, async (p) => {
          const at = () => p.evaluate(() => `${document.querySelector('.ka-kroky-navigace span').textContent}, ${document.activeElement.name || document.activeElement.tagName}`);
          await p.locator('[name="p0"]').press('Enter'); // a required field left empty: stays here
          must(await at() === `Step 1 / ${count}, p0`, `${path}: Enter in an empty required field led to ${await at()}`);
          await p.locator('[name="p0"]').fill('Visitor 7021');
          await p.locator('[name="p0"]').press('Enter');
          await p.waitForTimeout(400);
          must(new URL(p.url()).search === '' && await at() === `Step 2 / ${count}, p2`, `${path}: Enter in the first step led to ${p.url()}, ${await at()}`);
          await p.locator('[name="p2"]').fill('One');
          await p.locator('[name="p2"]').press('Enter'); // a line break in a longer text
          must(await p.locator('[name="p2"]').inputValue() === 'One\n' && await at() === `Step 2 / ${count}, p2`, `${path}: Enter in the message does not break the line`);
          must(enquiries() === 0, `${path}: an unfinished enquiry was sent`);
          if (count === 3) { // Enter in the last step sends, as in any form
            await p.locator('.ka-kroky-navigace button', { hasText: 'Next' }).click();
            await p.locator('[name="p4"]').fill('visitor-7021@example.com');
            await p.waitForTimeout(4500);
            await p.locator('[name="p4"]').press('Enter');
            await p.locator('.ka-formular-hotovo').waitFor({ timeout: 10000 });
            must(enquiries() === 1, `${enquiries()} enquiries were saved`);
            sql("DELETE FROM ka_poptavky WHERE data LIKE '%Visitor 7021%'");
          }
        });
      }
    });

    await step('4.1.7 Back after a form sent within seconds of loading: the page comes from the browser\'s memory and its Send button works again', async () => {
      // Playwright switches the back/forward cache off; a browser of its own keeps it, as every visitor's browser does
      const cached = await require('playwright-core').chromium.launch({ executablePath: CHROME, headless: true, ignoreDefaultArgs: ['--disable-back-forward-cache'] });
      try {
        await visitor('b7021-options', async (p) => {
          await p.reload({ waitUntil: 'load' }); // the wait for the bot protection counts from here
          await p.evaluate(() => { window.kept7021 = true; document.querySelector('[name="p0"]').value = 'Visitor 7021'; document.querySelector('[name="p1"]').value = 'visitor-7021@example.com';
            document.querySelector('[name="p2[]"]').checked = true; document.querySelector('form[data-formular] button[type="submit"]').click(); });
          must(await p.locator('form[data-formular] button[type="submit"]').isDisabled(), 'the button is not waiting – the step tests nothing');
          await p.locator('.ka-formular-hotovo').waitFor({ timeout: 15000 });
          await p.goBack({ waitUntil: 'commit' });
          await p.locator('form[data-formular]').waitFor();
          must(await p.evaluate(() => window.kept7021 === true), 'the page did not come from the back/forward cache – the step tests nothing');
          const button = await p.evaluate(() => { const b = document.querySelector('form[data-formular] button[type="submit"]'); return `${b.disabled} ${b.getAttribute('aria-busy')}`; });
          must(button === 'false null', `the Send button is disabled / busy: ${button}`);
        }, cached);
      } finally { await cached.close(); }
    });

    await step('4.1.7 Contact form and search on the three starters, light and dark, 1440 and 390 px: every field has a border of at least 3 : 1', async () => {
      const weak = []; let measured = 0;
      for (const [starter, base] of Object.entries(STARTER_SITES)) {
        for (const [width, scheme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
          const ctx = await browser.newContext({ viewport: { width, height: 900 }, locale: 'en-GB', colorScheme: scheme });
          const p = await ctx.newPage(); watch(p);
          try {
            for (const path of ['/contact', '/search?q=x']) {
              await p.goto(base + path, { waitUntil: 'networkidle' });
              const fields = await p.evaluate(() => {
                const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
                const rgb = (colour, under) => { canvas.fillStyle = under || '#fff'; canvas.fillRect(0, 0, 1, 1); canvas.fillStyle = colour; canvas.fillRect(0, 0, 1, 1); return [...canvas.getImageData(0, 0, 1, 1).data].slice(0, 3); };
                const light = (c) => { const [r, g, b] = c.map((v) => { const x = v / 255; return x <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
                const ground = (el) => { for (let e = el.parentElement; e; e = e.parentElement) { const c = getComputedStyle(e).backgroundColor; if (!/(?:, 0\)|\/ 0\)|^transparent)$/.test(c)) { return rgb(c); } } return [255, 255, 255]; };
                return [...document.querySelectorAll('main input, main textarea, main select')].filter((el) => el.checkVisibility() && !['checkbox', 'radio', 'file', 'hidden', 'submit'].includes(el.type) && el.tabIndex >= 0).map((el) => {
                  const [a, b] = [light(rgb(getComputedStyle(el).borderTopColor)), light(ground(el))].sort((x, y) => y - x);
                  return [el.name || el.id, Math.round((a + 0.05) / (b + 0.05) * 100) / 100];
                });
              });
              measured += fields.length;
              for (const [name, ratio] of fields) { if (ratio < 3) { weak.push(`${starter} ${path} ${scheme} ${width} ${name} ${ratio}`); } }
              if (SHOTS && path === '/contact') { await p.screenshot({ path: `${SHOTS}/7022-${starter}-${scheme}-${width}.png` }); }
            }
          } finally { await ctx.close(); }
        }
      }
      if (measured < 24) { throw new Error(`only ${measured} fields were measured`); }
      if (weak.length) { throw new Error(`weak borders: ${weak.join('; ')}`); }
    });

    await step('4.1.7 Store locator: "zlin" typed without accents finds Zlín and "lodz" Łódź; accents and capitals still work', async () => {
      php(`$idk = Kaleta\\Builder\\Presets::createWithPage($app, "branches", "Branches 7030", false)[0];
        $db->run("DELETE FROM {kolekce_polozky} WHERE idk = ?", [$idk]);
        foreach (["Zlín", "Brno", "Łódź"] as $i => $name) { $db->insert("kolekce_polozky", ["idk" => $idk, "nazev" => $name, "seo_link" => "b7030-" . $i, "data" => json_encode(["address" => "Nábřežní " . $i]), "poradi" => $i, "zobrazit" => 1, "jazyk" => "", "datum" => date("Y-m-d H:i:s")]); }
        $build = Kaleta\\Builder\\Build::sanitize(["v" => 1, "deti" => [Kaleta\\Builder\\Build::fresh("sekce", [], [Kaleta\\Builder\\Build::fresh("pobocky", ["kolekce" => (string) $db->value("SELECT seo_link FROM {kolekce} WHERE idk = ?", [$idk])])])]])[0];
        $db->insert("stranky", ["seo_link" => "b7021-branches", "titulek" => "Branches", "text" => "", "v_menu" => 0, "zobrazit" => 1, "stavba" => Kaleta\\Builder\\Build::toJson($build)]);`);
      await visitor('b7021-branches', async (p) => {
        const found = {};
        for (const typed of ['zlin', 'ZLÍN', 'lodz', 'nabrezni', 'praha']) {
          await p.locator('[data-hledat]').fill(typed);
          found[typed] = await p.evaluate(() => [...document.querySelectorAll('.ka-pobocky-seznam > li:not([hidden])')].map((li) => li.textContent.match(/Zlín|Brno|Łódź/)[0]).join());
        }
        must(JSON.stringify(found) === JSON.stringify({ zlin: 'Zlín', 'ZLÍN': 'Zlín', lodz: 'Łódź', nabrezni: 'Zlín,Brno,Łódź', praha: '' }), `found ${JSON.stringify(found)}`);
      });
    });

    await step('4.1.7 Collection list: Back to the first address brings the first items back, in both lists of a page, and the focus stays in the pager or the filter that was used', async () => {
      php(`$idk = $db->insert("kolekce", ["nazev" => "Stores 7030", "seo_link" => "stores-7030", "detail" => 0, "pole" => json_encode([["klic" => "district", "popisek" => "District", "typ" => "text"]])]);
        foreach (["Alpha" => "North", "Beta" => "North", "Gamma" => "South", "Delta" => "North"] as $name => $district) { $db->insert("kolekce_polozky", ["idk" => $idk, "nazev" => $name, "seo_link" => strtolower($name) . "-7030", "data" => json_encode(["district" => $district]), "poradi" => array_search($name, ["Alpha", "Beta", "Gamma", "Delta"]), "zobrazit" => 1, "jazyk" => "", "datum" => date("Y-m-d H:i:s")]); }
        $list = fn (string $id, array $more): array => ["id" => $id] + Kaleta\\Builder\\Build::fresh("kolekce", $more + ["kolekce" => "stores-7030", "razeni" => "poradi", "pocet" => 1, "strankovani" => true], [Kaleta\\Builder\\Build::fresh("text", ["html" => "<p>{{nazev}}</p>"])]);
        $build = Kaleta\\Builder\\Build::sanitize(["v" => 1, "deti" => [Kaleta\\Builder\\Build::fresh("sekce", [], [$list("k7030a", ["filtry" => true, "filtr_pole" => "district"]), $list("k7030b", [])])]])[0];
        $db->insert("stranky", ["seo_link" => "b7021-lists", "titulek" => "Lists", "text" => "", "v_menu" => 0, "zobrazit" => 1, "stavba" => Kaleta\\Builder\\Build::toJson($build)]);`);
      await visitor('b7021-lists', async (p) => {
        const shown = () => p.evaluate(() => [...document.querySelectorAll('[data-kolekce]')].map((el) => el.textContent.match(/Alpha|Beta|Gamma|Delta/)?.[0]).join());
        const until = async (items, query, what) => {
          await p.waitForFunction(([i, q]) => [...document.querySelectorAll('[data-kolekce]')].map((el) => el.textContent.match(/Alpha|Beta|Gamma|Delta/)?.[0]).join() === i && location.search === q && !document.querySelector('[data-kolekce][aria-busy]'), [items, query], { timeout: 5000 })
            .catch(async () => { throw new Error(`${what}: shows ${await shown()} at ${new URL(p.url()).search || 'the first address'}, expected ${items}`); });
        };
        const focus = () => p.evaluate(() => `${document.activeElement.closest('ul')?.className} ${document.activeElement.closest('[data-kolekce]')?.getAttribute('data-kolekce')} ${document.activeElement.textContent.trim().slice(0, 9)}`);
        await p.evaluate(() => { window.same7030 = true; });
        await p.locator('[data-kolekce="k7030a"] .ka-kolekce-strany a', { hasText: '2' }).click();
        await p.waitForFunction(() => location.search !== '');
        const second = new URL(p.url()).search;
        await until('Beta,Alpha', second, 'page 2 of the first list');
        must(await focus() === 'ka-kolekce-strany k7030a 2', `after the pager the focus is at ${await focus()}`);
        await p.locator('[data-kolekce="k7030b"] .ka-kolekce-strany a', { hasText: '3' }).click();
        await p.waitForFunction((q) => location.search !== q, second);
        const both = new URL(p.url()).search;
        await until(await shown(), both, 'page 3 of the second list');
        await p.goBack(); await until('Beta,Alpha', second, 'the first Back');
        await p.goBack(); await until('Alpha,Alpha', '', 'the second Back');
        await p.goForward(); await until('Beta,Alpha', second, 'Forward');
        await p.locator('[data-kolekce="k7030a"] .ka-kolekce-filtry a', { hasText: 'South' }).click();
        await p.waitForFunction(() => /South/.test(location.search));
        await p.waitForFunction(() => document.querySelector('[data-kolekce="k7030a"]').textContent.includes('Gamma'));
        must(await focus() === 'ka-kolekce-filtry k7030a South', `after the filter the focus is at ${await focus()}`);
        must(await p.evaluate(() => window.same7030 === true), 'the page was loaded again – the step tests nothing');
      });
    });

    await step('4.1.7 Pop-up window: Tab and Shift+Tab stay inside it, Escape closes it and returns the focus – never from where the visitor has gone meanwhile; a panel lets Tab go on', async () => {
      php(`$content = Kaleta\\Builder\\Build::sanitize(["v" => 1, "deti" => [Kaleta\\Builder\\Build::fresh("sekce", [], [Kaleta\\Builder\\Build::fresh("nadpis", ["text" => "Window 7030"]), Kaleta\\Builder\\Build::fresh("text", ["html" => "<p><a href=\\"/contact\\">First link</a> <a href=\\"/news\\">Last link</a></p>"])])]])[0];
        $db->insert("popupy", ["nazev" => "Window 7030", "adresa" => "b7030", "typ" => "okno", "spoustec" => "odkaz", "pravidla" => json_encode(Kaleta\\Builder\\Popups::defaultRules()), "cetnost" => "vzdy", "aktivni" => 1, "stavba" => Kaleta\\Builder\\Build::toJson($content)]);
        $build = Kaleta\\Builder\\Build::sanitize(["v" => 1, "deti" => [Kaleta\\Builder\\Build::fresh("sekce", [], [Kaleta\\Builder\\Build::fresh("text", ["html" => "<p><a href=\\"#popup-b7030\\">Open the window</a> <a href=\\"/news\\">Behind it</a></p>"])])]])[0];
        $db->insert("stranky", ["seo_link" => "b7021-window", "titulek" => "Window", "text" => "", "v_menu" => 0, "zobrazit" => 1, "stavba" => Kaleta\\Builder\\Build::toJson($build)]);`);
      const at = (p) => p.evaluate(() => document.activeElement.getAttribute('aria-label') || document.activeElement.textContent.trim().slice(0, 20));
      const walk = async (p, key, times) => { const path = []; for (let i = 0; i < times; i++) { await p.keyboard.press(key); path.push(await at(p)); } return path.join(', '); };
      await visitor('b7021-window', async (p) => {
        await p.getByRole('link', { name: 'Open the window' }).press('Enter');
        must(await at(p) === 'Window 7030', `the opened window has the focus at ${await at(p)}`);
        const forward = await walk(p, 'Tab', 5);
        must(forward === 'First link, Last link, Close, First link, Last link', `Tab goes ${forward}`);
        const back = await walk(p, 'Shift+Tab', 4);
        must(back === 'First link, Close, Last link, First link', `Shift+Tab goes ${back}`);
        await p.keyboard.press('Escape');
        must(await p.locator('#popup-b7030').isHidden() && await at(p) === 'Open the window', `after Escape the focus is at ${await at(p)}`);
        must(await walk(p, 'Tab', 1) === 'Behind it', 'Tab does not go on after the window was closed');
        // 4.2: the browser reports the closing ("toggle") a moment later. A key can never be pressed reliably inside that moment, so
        // the page moves the focus itself: closed and gone on in one task, then the late event – whoever has moved on is not pulled back
        const late = (goOn) => p.evaluate(async (move) => {
          const modal = document.querySelector('#popup-b7030'), link = [...document.querySelectorAll('a')].find((a) => a.textContent === 'Open the window');
          link.focus(); link.click();
          const closed = new Promise((done) => modal.addEventListener('toggle', (e) => { if (e.newState === 'closed') { setTimeout(done); } }));
          await new Promise((done) => setTimeout(done, 100)); // the event of the opening is behind us
          modal.hidePopover();
          if (move) { link.nextElementSibling.focus(); } else { document.activeElement.blur(); }
          await closed;
        }, goOn);
        await late(true);
        must(await at(p) === 'Behind it', `the late event of the closed window takes the focus back to ${await at(p)}`);
        await late(false);
        must(await at(p) === 'Open the window', `a focus lost with the window does not return, it is at ${await at(p)}`);
      });
      php('$db->update("popupy", ["typ" => "panel"], ["adresa" => "b7030"]);');
      await visitor('b7021-window', async (p) => {
        await p.getByRole('link', { name: 'Open the window' }).press('Enter');
        await p.getByRole('link', { name: 'Last link' }).focus();
        must(await walk(p, 'Tab', 1) !== 'Close', 'a panel, which does not cover the page, keeps the focus inside');
      });
    });
  } finally { cleanUp(); }
};
