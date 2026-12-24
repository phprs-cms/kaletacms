// 4.6.1: a form with something typed in it keeps it when the person was signed out in another tab; Send reply stands in the
// window; rows of Pages keep to the lines of their names; a low window shows the enquiries in the menu; 320 px scrolls
// nowhere sideways. What the server does with a request without a result is in smoke 7740.
export default async (t) => {
  const { BASE, SHOTS, browser, context, watch, sql, step, axeViolations } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const add = (query) => Number(sql(`SET NAMES utf8mb4; ${query}; SELECT LAST_INSERT_ID()`).trim());
  const admin = Number(sql("SELECT idu FROM ka_uzivatele WHERE user = 'admin'").trim()), language = sql("SELECT jazyk FROM ka_uzivatele WHERE user = 'admin'").trim();
  const speak = (code) => sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE idu = ${admin}`);
  const shoot = (name) => (SHOTS ? p.screenshot({ path: `${SHOTS}/c-${name}.png` }) : null);
  const mailKeys = "'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from'";
  let ctx, p, mail = [];
  const open = (query) => p.goto(`${BASE}/admin.php${query}`, { waitUntil: 'networkidle' });
  const long = 'References and realised projects of the joinery workshop from 2024 to 2026';
  const build = JSON.stringify({ v: 1, deti: [{ id: 's7750', typ: 'sekce', znacka: 'section', deti: [{ id: 'n7750', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Start 7750' } }] }] });

  await step('4.6.1: a site with long names, drafts, an enquiry and six requests', async () => {
    speak('en');
    mail = sql(`SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN (${mailKeys})`).split('\n').filter(Boolean).map((l) => l.split('\t'));
    sql("REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '9'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web7750@example.com')");
    for (const [slug, name, draft] of [['references-and-realised-projects-of-the-joinery-workshop', long, false], ['kitchens-made-to-measure-with-an-island', 'Kitchens made to measure', true], ['how-we-work-step-by-step-from-the-first-visit', 'How we work, step by step', true]]) {
      const id = add(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno, zmenil, stavba, stavba_koncept) VALUES ('b7750-${slug}', 'B7750 ${name}', '', 1, 0, NOW(), ${admin}, '${build}', ${draft ? `'${build.replace('Start', 'Draft')}'` : 'NULL'})`);
      if (draft) { sql(`INSERT INTO ka_protokol (cas, kdo, jmeno, via, modul, akce, popis) VALUES (NOW() + INTERVAL 1 SECOND, ${admin}, '${slug.startsWith('how') ? 'Petr Dub' : 'Maximiliana Oberhauser-Schwarzenbergerova'}', 'Claude', 'pages', 'draft edited', '#${id} B7750')`); }
    }
    add(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, zmeneno, zmenil, show_on_publish, stavba_koncept) VALUES ('b7750-waiting', 'B7750 Kitchens and wardrobes', '', 0, 1, NOW(), ${admin}, 1, '${build}')`); // the longest status, in German most of all
    for (let i = 1; i <= 6; i++) {
      add(`INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status, done_at) VALUES (NOW(), NOW() - INTERVAL ${i} MINUTE, ${admin}, 'B7750 request ${i} about the photographs of the workshop', 'x', 'done', NOW())`);
      sql(`INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) SELECT MAX(id), 'finished', 'Claude', '', NOW() FROM ka_requests`);
    }
    ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 900 }, locale: 'en-GB', bypassCSP: true }); // only so axe can be injected
    p = await ctx.newPage(); watch(p);
  });
  const enquiry = add(`INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES (NOW(), 'B7750', 'b7750@example.com', '[["Name","Alena Horova"],["Message","We need office furniture for 8 people by the end of February. Can you send a quote?"]]', 0)`);

  try {
    await step('4.6.1: signed out in another tab – an enquiry reply, a new customer, a page and a news item stay typed and are saved after the sign-in', async () => {
      const gone = p.locator('dialog[data-signed-out-dialog][open]');
      const forms = [['reply', `?module=enquiries&action=detail&id=${enquiry}`, '#odpoved-text', '[data-reply-form]'], ['customer', '?module=contacts&action=new', '#kontakt-jmeno', 'form:has(#kontakt-jmeno)'],
        ['drafted reply', `?module=enquiries&action=detail&id=${enquiry}`, '#navrh-odpovedi', 'form:has(#navrh-odpovedi)'], ['task', `?module=enquiries&action=detail&id=${enquiry}`, '[data-task-add] input[name="title"]', '[data-task-add]'],
        ['page', '?module=pages&action=new', 'input[name="titulek"]', 'form:has(input[name="titulek"])'], ['news item', '?module=news&action=new', 'input[name="titulek"]', 'form:has(input[name="titulek"])']];
      for (const [name, query, field, form] of forms) {
        await open(query);
        if (name === 'page' && !(await p.locator(field).count())) { throw new Error(`no form at ${p.url()}`); }
        const typed = `B7750 typed ${name}`;
        await p.locator(form).first().evaluate((f) => { for (let d = f.closest('details'); d; d = d.parentElement.closest('details')) { d.open = true; } });
        await p.locator(field).first().fill(typed);
        const press = async () => { await p.locator(form).first().locator('button[type="submit"].tl').first().click(); if (name === 'reply') { await p.click('dialog.potvrzeni [data-ano]'); } };
        const cookies = await ctx.cookies();
        await ctx.clearCookies();
        const at = p.url();
        await press();
        await gone.waitFor();
        if (name === 'reply') { await shoot('signed-out-reply'); }
        await gone.locator('button').first().click();
        same(`${name}: still there`, [p.url(), await p.locator(field).first().inputValue()], [at, typed]);
        await ctx.clearCookies(); await ctx.addCookies(cookies);
        await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), press()]);
        const saved = { 'drafted reply': `SELECT COUNT(*) FROM ka_poptavky WHERE idp = ${enquiry} AND navrh_odpovedi = '${typed}'`, task: `SELECT COUNT(*) FROM ka_tasks WHERE title = '${typed}'`, reply: `SELECT COUNT(*) FROM ka_poptavky WHERE idp = ${enquiry} AND replies LIKE '%${typed}%'`, customer: `SELECT COUNT(*) FROM ka_contacts WHERE name = '${typed}'`, page: `SELECT COUNT(*) FROM ka_stranky WHERE titulek = '${typed}'`, 'news item': `SELECT COUNT(*) FROM ka_novinky WHERE titulek = '${typed}'` }[name];
        same(`${name}: saved after the sign-in`, sql(saved).trim(), '1');
      }
      sql(`UPDATE ka_poptavky SET replies = NULL, stav = 0 WHERE idp = ${enquiry}`);
    });

    await step('4.6.1 enquiry: Send reply stands under the text, in the window of a computer – en, cs, de, es; its options below', async () => {
      for (const code of ['en', 'cs', 'de', 'es']) {
        speak(code);
        for (const [width, height] of [[1440, 900], [1366, 768]]) {
          await p.setViewportSize({ width, height });
          await open(`?module=enquiries&action=detail&id=${enquiry}`);
          const at = await p.evaluate(() => { const b = (s) => document.querySelector(s).getBoundingClientRect(); const send = b('[data-reply-form] .tl[type="submit"]'); return { bottom: Math.round(send.bottom), under: send.top >= b('#odpoved-text').bottom, options: b('.odpoved-moznosti').top >= send.bottom }; });
          if ((height === 900 && at.bottom > height) || !at.under || !at.options) { throw new Error(`${code} ${width}×${height}: ${JSON.stringify(at)}`); }
        }
      }
      speak('en');
    });

    await step('4.6.1 Pages: the address and the note about a draft take one line – a row is as high as its name and labels, at most two lines where the name fits one, and the actions stay in view', async () => {
      for (const code of ['en', 'cs', 'de', 'es']) {
        speak(code);
        for (const width of [1720, 1440, 1280, 1024]) {
          await p.setViewportSize({ width, height: 900 });
          await open('?module=pages');
          const rows = await p.locator('table.vypis-strucny tbody tr').evaluateAll((list) => list.map((r) => {
            const lines = (e) => { const range = document.createRange(); range.selectNodeContents(e); return Math.round(range.getBoundingClientRect().height); };
            const note = r.querySelector('[data-draft-by]'), address = r.querySelector('td.vypis-adresa > a');
            return { name: r.querySelector('.vypis-nazev a').textContent.trim(), nameLines: new Set([...r.querySelector('.vypis-nazev a').getClientRects()].map((b) => Math.round(b.top))).size, tall: Math.round(r.getBoundingClientRect().height), title: lines(r.querySelector('.vypis-nazev')), address: address ? address.getBoundingClientRect().height : 0, note: note ? note.getBoundingClientRect().height : 0, whole: !address || address.title.includes(address.textContent.trim()), told: !note || note.closest('td').title.includes(note.textContent.split(' · ').pop()) };
          }));
          const over = await p.locator('table.vypis-strucny').evaluate((t) => { const b = t.closest('.tab-obal'); return b.scrollWidth - b.clientWidth; });
          const [said, cut] = await p.locator('tr', { hasText: 'How we work' }).locator('[data-draft-by]').evaluate((e) => [e.textContent, e.scrollWidth - e.clientWidth]);
          if (!said.endsWith(': Claude · Petr Dub') || (width >= 1440 && cut > 0)) { throw new Error(`${code} ${width}: the note says “${said}”, ${cut} px of it cut`); }
          if (width >= 1440 && over > 0) { throw new Error(`${code} ${width}: the actions are ${over} px out of the table`); }
          for (const r of rows) {
            if (r.address > 26 || r.note > 24 || !r.whole || !r.told || r.tall > Math.max(52, r.title + 20)) { throw new Error(`${code} ${width}: ${JSON.stringify(r)}`); }
            if (r.nameLines === 1 && r.tall > 52) { throw new Error(`${code} ${width}: three lines – ${JSON.stringify(r)}`); }
          }
          if (code === 'de') { await shoot(`pages-de-${width}`); }
        }
      }
      speak('en');
    });

    await step('4.6.1 menu: with six waiting requests a low window shows three and the enquiries, a tall one five; the open request always', async () => {
      const seen = () => p.evaluate(() => { const last = document.querySelector('.menu a[href$="module=enquiries"]')?.closest('ul, li'), head = [...document.querySelectorAll('.menu-sekce')].find((e) => e.nextElementSibling && e.querySelector('.menu-pocet') && !e.classList.contains('menu-claude'));
        const area = document.querySelector('.menu-obal').getBoundingClientRect(), badge = (head?.querySelector('.menu-pocet') ?? last).getBoundingClientRect();
        return [[...document.querySelectorAll('.menu-pozadavek')].filter((e) => e.checkVisibility()).length, badge.bottom <= area.bottom + 1]; });
      await p.setViewportSize({ width: 1440, height: 900 }); await open('?module=pages'); await shoot('menu-900');
      same('1440×900', await seen(), [3, true]);
      await p.setViewportSize({ width: 1440, height: 1100 }); same('1440×1100', await seen(), [5, true]);
      await p.setViewportSize({ width: 1440, height: 900 });
      sql(`INSERT INTO ka_poptavky (datum, formular, email, data, stav) VALUES (NOW(), 'B7750', 'b7750@example.com', '[["Name","Petra Novakova"],["Message","Do you repair chairs?"]]', 0)`);
      for (const code of ['en', 'cs', 'de', 'es']) { // the closed group with the count stays at the edge of the menu, whatever is above it
        speak(code);
        for (const [width, height] of [[1366, 768], [1280, 720], [390, 844], [390, 640]]) {
          await p.setViewportSize({ width, height }); await open('?module=pages');
          await p.evaluate(() => { document.querySelector('[data-menu-skupina="workspace"]').open = false; });
          if (width < 861) { await p.locator('.menu-prepinac').click(); }
          const at = await p.evaluate(() => { const group = document.querySelector('[data-menu-skupina="workspace"]'), count = group.querySelector('.menu-pocet').getBoundingClientRect(), foot = document.querySelector('.menu-pata').getBoundingClientRect(), top = document.elementFromPoint(count.left + count.width / 2, count.top + count.height / 2);
            return [count.bottom <= foot.top, group.contains(top)]; });
          same(`${code} ${width}×${height}: the count of new enquiries is in view`, at, [true, true]);
          if (code === 'de') { await shoot(`menu-${width}-${height}`); }
        }
      }
      speak('en');
      await p.setViewportSize({ width: 1440, height: 900 }); await open('?module=pages');
      const fifth = await p.locator('.menu-pozadavek a').nth(4).getAttribute('href');
      await p.goto(new URL(fifth, BASE).href, { waitUntil: 'networkidle' });
      same('the open one stays', [(await seen())[0], await p.locator('.menu-pozadavek.aktivni').isVisible()], [4, true]);
    });

    await step('4.6.1: one request starts right under the bar, its title once; 320 px scrolls nowhere sideways in en, cs, de and es', async () => {
      const id = sql("SELECT MAX(id) FROM ka_requests WHERE title LIKE 'B7750%'").trim();
      await p.setViewportSize({ width: 390, height: 844 });
      await open(`?module=requests&action=detail&id=${id}`); await shoot('request-390');
      same('no tabs, no second title', [await p.locator('.obsah .zalozky').count(), await p.locator('.nazev-cely').count()], [0, 0]);
      await p.setViewportSize({ width: 320, height: 640 });
      for (const code of ['en', 'cs', 'de', 'es']) {
        speak(code);
        for (const query of ['?module=requests', `?module=requests&action=detail&id=${id}`, '?module=requests&action=new', '?module=menu', '?module=status', '?module=pages', '?module=news', `?module=enquiries&action=detail&id=${enquiry}`]) {
          await open(query);
          const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
          if (over > 0) { throw new Error(`${code} ${query}: ${over} px wider than the screen`); }
        }
      }
      speak('en');
    });

    await step('4.6.1: a request that was taken back – its reply box on a computer and a phone, light and dark, axe', async () => {
      const id = sql("SELECT MAX(id) FROM ka_requests WHERE title LIKE 'B7750%'").trim();
      sql(`UPDATE ka_requests SET status = 'declined' WHERE id = ${id}; INSERT INTO ka_request_messages (request_id, sender, sender_name, text, created_at) VALUES (${id}, 'undo', 'Tester', 'Taken back.', NOW())`);
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await p.setViewportSize({ width, height });
        for (const colorScheme of ['light', 'dark']) {
          await p.emulateMedia({ colorScheme });
          await open(`?module=requests&action=detail&id=${id}`); await shoot(`taken-back-${width}-${colorScheme}`);
          const again = p.getByRole('button', { name: 'Send to Claude again' });
          same(`${width} ${colorScheme}`, [await again.count(), await p.getByRole('button', { name: 'Close the request' }).count(), await again.evaluate((b) => { const r = b.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.bottom <= innerHeight; })], [1, 1, true]);
          const found = await axeViolations(p, `taken back ${width} ${colorScheme}`);
          if (found.length) { throw new Error(found.join('; ')); }
        }
      }
      await p.fill('#req-reply', 'B7750 keep it serious');
      await Promise.all([p.waitForNavigation(), p.getByRole('button', { name: 'Send to Claude again' }).click()]);
      same('sent with the reply', sql(`SELECT CONCAT(status, '|', (SELECT COUNT(*) FROM ka_request_messages WHERE request_id = ${id} AND sender = 'person' AND text = 'B7750 keep it serious')) FROM ka_requests WHERE id = ${id}`).trim(), 'new|1');
    });
  } finally {
    await ctx?.close();
    speak(language);
    sql(`DELETE FROM ka_nastaveni WHERE promenna IN (${mailKeys})`);
    for (const [k, v = ''] of mail) { sql(`REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('${k}', '${v.replace(/'/g, "''")}')`); }
    sql(`DELETE FROM ka_poptavky WHERE formular = 'B7750'; DELETE FROM ka_tasks WHERE title LIKE 'B7750%'; DELETE FROM ka_contacts WHERE name LIKE 'B7750%' OR email = 'b7750@example.com'; DELETE FROM ka_novinky WHERE titulek LIKE 'B7750%'; DELETE FROM ka_protokol WHERE popis LIKE '#% B7750'; DELETE FROM ka_stranky WHERE titulek LIKE 'B7750%';
      DELETE FROM ka_request_messages WHERE request_id IN (SELECT id FROM ka_requests WHERE title LIKE 'B7750%'); DELETE FROM ka_requests WHERE title LIKE 'B7750%'; DELETE FROM ka_posta WHERE komu = 'b7750@example.com'`);
  }
};
