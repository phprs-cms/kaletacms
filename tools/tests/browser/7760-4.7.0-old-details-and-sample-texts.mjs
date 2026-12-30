// 4.7.0: Business details saved with a new phone say where the old one still stands, with a button that opens a filled-in
// request; the dashboard says that sample texts are online. What is found and who sees what is in smoke 7760.
export default async (t) => {
  const { BASE, SHOTS, browser, context, watch, sql, step, axeViolations } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const SIZES = [[1440, 900], [1024, 768], [390, 844], [320, 640]];
  const language = sql("SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'").trim(), keys = "'company_phone', 'company_street', 'company_city', 'company_postcode'";
  const speak = (code) => sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE user = 'admin'`);
  const old = () => sql("REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('company_phone', '+44 1736 555 010'), ('company_street', 'Harbour Road 12'), ('company_city', 'Penzance'), ('company_postcode', 'TR18 4AB')");
  const shoot = (name) => (SHOTS ? p.screenshot({ path: `${SHOTS}/a-${name}.png` }) : null);
  let ctx, p;
  const open = (query) => p.goto(`${BASE}/admin.php${query}`, { waitUntil: 'networkidle' });
  const message = () => p.locator('.stare-udaje');
  // what is wrong with the message: it runs out of the window, a link is too low, two links touch
  const faults = (phone) => p.evaluate((phone) => {
    const out = [], box = document.querySelector('.stare-udaje').getBoundingClientRect(), least = phone ? 44 : 24;
    if (document.documentElement.scrollWidth > innerWidth) { out.push(`scrolls ${document.documentElement.scrollWidth - innerWidth} px sideways`); }
    let bottom = -Infinity;
    for (const el of document.querySelectorAll('.stare-udaje :is(a, summary, button)')) {
      const r = el.getBoundingClientRect();
      if (!el.checkVisibility()) { continue; }
      if (r.height < least || r.top < bottom - 0.5 || r.right > box.right) { out.push(`${el.textContent.trim().slice(0, 40)}: ${Math.round(r.width)}×${r.height}, ${Math.round(r.top - bottom)} px below the one before`); }
      bottom = r.bottom;
    }
    return out;
  }, phone);
  const save = async (phone, street) => {
    old(); await open('?module=business');
    await p.fill('#company_phone', phone); await p.fill('#company_street', street);
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.click('button[data-save-shortcut]')]);
  };

  await step('4.7.0: a site that says its phone and address in the texts too', async () => {
    speak('en');
    sql(`DROP TABLE IF EXISTS ka_b7760_s; CREATE TABLE ka_b7760_s AS SELECT * FROM ka_nastaveni WHERE promenna IN (${keys});
      INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('b7760-contact', 'Contact and directions', '<p>Call 01736 555 010.</p><p>Harbour Road 12<br>TR18 4AB Penzance</p>', 1, 0), ('b7760-careers', 'Careers', '<p>Call <a href="tel:+441736555010">our office</a>.</p>', 1, 0),
        ('b7760-privacy', 'Privacy policy', '<p>Harbour Bakery Ltd, Harbour Road 12, TR18 4AB Penzance, +44 1736 555 010</p>', 1, 0), ('b7760-delivery', 'Delivery to Penzance, Newlyn, Mousehole, Marazion and to the villages around them on Saturdays', '<p>Order at 01736 555 010.</p>', 1, 0), ('b7760-sample', 'B7760 sample', '<p>Write to [your e-mail].</p>', 1, 0);
      INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba) VALUES ('b7760-built', 'B7760 built', '', 1, 0, '{"v":1,"deti":[{"id":"b7760a","typ":"sekce","znacka":"section","deti":[{"id":"b7760b","typ":"nadpis","znacka":"h1","obsah":{"text":"Since [year]"}}]}]}');
      INSERT INTO ka_novinky (titulek, seo_link, uvod, text, tema, autor, datum, visible) SELECT 'Christmas opening hours', 'b7760-christmas', '', '<p>Order by phone: 01736 555 010</p>', COALESCE(MIN(idt), 0), 1, NOW(), 1 FROM ka_kategorie`);
    for (let i = 1; i <= 9; i++) { sql(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu) VALUES ('b7760-shop-${i}', 'Our shop ${i}', '<p>01736 555 010</p>', 1, 0)`); }
    ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 900 }, locale: 'en-GB', bypassCSP: true }); // only so axe can be injected
    p = await ctx.newPage(); watch(p);
  });

  try {
    await step('4.7.0 old details: the message after a save fits four windows in light and dark, passes axe, and is gone with the next visit', async () => {
      for (const [width, height] of SIZES) {
        for (const colorScheme of ['light', 'dark']) {
          await p.setViewportSize({ width, height }); await p.emulateMedia({ colorScheme });
          await save('+44 1736 555 099', 'Market Square 3');
          same(`${width} ${colorScheme}`, [await message().count(), await message().locator('[data-old-detail]').count(), await faults(width < 500)], [1, 2, []]);
          await shoot(`old-details-${width}-${colorScheme}`);
          if (width === 1440 || width === 390) { same(`axe ${width} ${colorScheme}`, await axeViolations(p, `old details ${width}`), []); }
        }
      }
      await message().locator('summary').first().click();
      same('Show more opens the rest', [await message().locator('details li').last().isVisible(), await faults(true)], [true, []]);
      await open('?module=business'); same('the next visit', await message().count(), 0);
      await p.setViewportSize({ width: 1440, height: 900 }); await p.emulateMedia({ colorScheme: 'light' });
      for (const code of ['cs', 'de', 'es']) { speak(code); await p.setViewportSize({ width: 390, height: 844 }); await save('+44 1736 555 099', 'Market Square 3'); same(code, await faults(true), []); await shoot(`old-details-390-${code}`); }
      speak('en'); await p.setViewportSize({ width: 1440, height: 900 });
    });

    await step('4.7.0 old details: Ask Claude to correct it opens the form with the text, the address stays clean; a place opens from the keyboard', async () => {
      await save('+44 1736 555 099', 'Harbour Road 12');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), message().locator('button').click()]);
      const text = await p.locator('textarea[name="text"]').inputValue();
      same('the request', [new URL(p.url()).search, text.split('\n')[0], text.includes('- Page: Careers')], ['?module=requests&action=new', 'In the texts of the website, change the old phone number +44 1736 555 010 to +44 1736 555 099.', true]);
      await shoot('request-1440-light');
      await save('+44 1736 555 099', 'Harbour Road 12');
      await message().locator('a').first().focus();
      await Promise.all([p.waitForNavigation(), p.keyboard.press('Enter')]);
      if (!/module=pages&action=edit&id=\d+/.test(p.url())) { throw new Error(`a place leads to ${p.url()}`); }
    });

    await step('4.7.0 dashboard: the row about sample texts leads to the pages that have them', async () => {
      for (const [width, height] of SIZES) {
        for (const colorScheme of ['light', 'dark']) {
          await p.setViewportSize({ width, height }); await p.emulateMedia({ colorScheme }); await open('');
          same(`sideways ${width}`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
          if (width === 1440 || width === 390) { await shoot(`dashboard-${width}-${colorScheme}`); }
        }
      }
      await p.setViewportSize({ width: 1440, height: 900 }); await p.emulateMedia({ colorScheme: 'light' }); await open('');
      same('Ask Claude stays first', await p.evaluate(() => { const box = document.querySelector('.ask-claude'); return !box || !!(box.compareDocumentPosition(document.querySelector('[data-kind="samples"]')) & Node.DOCUMENT_POSITION_FOLLOWING); }), true);
      const count = (await p.locator('[data-kind="samples"] strong').textContent()).trim();
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('[data-kind="samples"] a').click()]);
      same('the list', [(await p.locator('.zalozky [aria-current="true"]').textContent()).replace(/\s+/g, ' ').trim(), await p.locator('table.vypis tbody tr', { hasText: 'B7760 sample' }).count(), await p.locator('table.vypis tbody tr', { hasText: 'Careers' }).count()], [`Sample texts (${count})`, 1, 0]);
      const tells = p.getByText('lists the sample texts of a page');
      same('what to do, on a computer', await tells.isVisible(), true);
      const built = p.locator('table.vypis tbody tr', { hasText: 'B7760 built' });
      same('a page of the builder leads to its texts first, on a computer too', (await built.locator('td.akce a:visible').allInnerTexts()).slice(-2), ['Change the texts', 'Builder']);
      await shoot('pages-sample-1440-light');
      await p.setViewportSize({ width: 390, height: 844 }); same('a phone has "Change the texts" in the row', await tells.isVisible(), false);
      speak('es');
      for (const width of [1280, 900]) {
        await p.setViewportSize({ width, height: 900 }); await open('?module=pages&status=sample');
        same(`both links fit at ${width}`, await p.locator('.tab-obal:has(table.vypis)').evaluate((box) => box.scrollWidth - box.clientWidth), 0);
      }
      speak('en');
      await p.setViewportSize({ width: 1440, height: 900 });
    });
  } finally {
    await ctx.close();
    sql(`DELETE FROM ka_stranky WHERE seo_link LIKE 'b7760-%'; DELETE FROM ka_novinky WHERE seo_link LIKE 'b7760-%'; DELETE FROM ka_nastaveni WHERE promenna IN (${keys}); INSERT INTO ka_nastaveni SELECT * FROM ka_b7760_s; DROP TABLE ka_b7760_s`);
    speak(language);
  }
};
