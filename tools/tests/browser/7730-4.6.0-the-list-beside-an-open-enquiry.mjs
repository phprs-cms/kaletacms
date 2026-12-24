// 4.6.0: an open enquiry with its list on the left – from about 1200 px of the window; on a smaller screen the detail alone.
// What stands in the list (filter, order, rights, 25 rows) is in smoke 7720.
export default async (t) => {
  const { BASE, SHOTS, browser, context, watch, sql, step, axeViolations } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const keys = "'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from'";
  const detail = (id) => `${BASE}/admin.php?module=enquiries&action=detail&id=${id}`;
  const list = '[data-enquiries-beside]';
  let mail = [], ctx, p;
  const shoot = (name) => (SHOTS ? p.screenshot({ path: `${SHOTS}/b-${name}.png` }) : null);
  const look = () => p.evaluate((sel) => {
    const nav = document.querySelector(sel), box = (e) => { const b = e.getBoundingClientRect(); return { left: b.left, right: b.right, top: b.top, bottom: b.bottom }; };
    const ul = nav.querySelector('ul'), open = nav.querySelector('[aria-current]'), shown = nav.checkVisibility();
    const o = box(open), u = box(ul), reply = box(document.querySelector('[data-reply-form]')), side = box(document.querySelector('.zaznam-bok')), main = box(document.querySelector('.poptavka-otevrena'));
    return { shown, page: window.scrollY, wide: document.documentElement.scrollWidth - innerWidth, inList: o.top >= u.top - 1 && o.bottom <= u.bottom + 1, at: Math.round(o.top - u.top), room: innerHeight - box(nav).bottom, inner: ul.scrollWidth - ul.clientWidth,
      beside: shown && box(nav).right <= main.left, columns: side.left >= reply.right, replyFirst: side.left >= reply.right || side.top >= reply.bottom, cut: [...document.querySelectorAll('.zaznam-akce > *, .zaznam-akce button')].filter((e) => e.checkVisibility() && box(e).right > main.right + 1).length };
  }, list);
  const go = (what) => Promise.all([p.waitForNavigation({ waitUntil: 'load' }), what()]);

  await step('4.6.0 enquiries: thirty enquiries to go through', async () => {
    mail = sql(`SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN (${keys})`).split('\n').filter(Boolean).map((l) => l.split('\t'));
    sql("REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '9'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web7730@example.com')");
    sql('DROP TABLE IF EXISTS ka_b7730; CREATE TABLE ka_b7730 AS SELECT * FROM ka_poptavky; DELETE FROM ka_poptavky');
    const people = ['Ivana Zemanová', 'Radek Šimek', 'Alexandra Montgomery-Wolfeschlegelsteinhausen', 'Alena Horová', 'Tom Reed', 'Olivia Hart'];
    const texts = ['Can I order the installation only? I already have a kitchen from another supplier, it is a flat in Zlin, third floor, no lift.', 'Office furniture for 8 people', 'Thank you, I accept the quote', 'How long does an oak staircase take?'];
    for (let i = 1; i <= 30; i++) {
      sql(`SET NAMES utf8mb4; INSERT INTO ka_poptavky (idp, datum, formular, stranka, zdroj, tema, email, data, stav) VALUES (${i}, NOW() - INTERVAL ${31 - i} HOUR, 'Contact', '/contact', 'stranka:1', 'Contact', 'p${i}@example.com', '${JSON.stringify([['Name', people[i % 6]], ['E-mail', `p${i}@example.com`], ['Phone', '+420 604 734 000'], ['Message', texts[i % 4]]])}', ${i % 7 === 3 ? 0 : 1})`);
    }
    ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 900 }, locale: 'en-GB', bypassCSP: true });
    p = await ctx.newPage(); watch(p);
    // 14 was answered, 15 has a person
    sql(`SET NAMES utf8mb4; UPDATE ka_poptavky SET poznamka = 'Offer sent on Monday', replies = '${JSON.stringify([{ at: '2026-12-01 10:00:00', by: 'Tester', by_id: 1, to: 'p14@example.com', subject: 'Re: Contact', text: 'Yes, we can.', via: 'admin', status: 'sent', files: [] }])}' WHERE idp = 14; UPDATE ka_poptavky SET prirazeno = 1 WHERE idp = 15`);
  });
  try {
    await step('4.6.0 enquiries: the list beside the enquiry at 1440 and 1280 px, the detail alone at 1100, 390 and 320 px – light, dark, cs, de, axe', async () => {
      await p.goto(`${BASE}/admin.php?module=enquiries&status=otevrene`);
      for (const [width, height] of [[1440, 900], [1920, 1080], [1280, 800], [1200, 800], [1100, 800], [390, 844], [320, 640]]) {
        const both = width >= 1200;
        await p.setViewportSize({ width, height });
        for (const colorScheme of ['light', 'dark']) {
          await p.emulateMedia({ colorScheme });
          await p.goto(detail(15));
          await shoot(`${width}-${colorScheme}`);
          const s = await look();
          same(`${width} ${colorScheme}`, [s.shown, s.beside, s.wide <= 0, s.page, s.replyFirst, s.cut], [both, both, true, 0, true, 0]);
          if (width === 1920) { same('1920: handling and customer beside the conversation', s.columns, true); }
          // beside the list the bar names the responsible person instead of a second way back to the list
          same(`${width} ${colorScheme}: way back, responsible person`, [await p.locator('[data-record-bar] > a').first().isVisible(), await p.locator('[data-record-responsible]').isVisible()], [!both, both]);
          if (both) { same(`${width} ${colorScheme}: the open one is in view, the column ends in the window`, [s.inList, s.room >= 0, s.inner <= 0], [true, true, true]); }
          same(`${width} ${colorScheme}: in the accessibility tree`, await p.getByRole('navigation', { name: 'To do (30)' }).count(), both ? 1 : 0);
          const found = await axeViolations(p, `an enquiry ${width} ${colorScheme}`);
          if (found.length) { throw new Error(found.join('\n')); }
        }
      }
      await p.emulateMedia({ colorScheme: 'light' });
      for (const language of ['cs', 'de']) {
        sql(`UPDATE ka_uzivatele SET jazyk = '${language}' WHERE user = 'admin'`);
        for (const width of [1440, 1200, 390]) {
          await p.setViewportSize({ width, height: 900 }); await p.goto(detail(15)); await shoot(`${language}-${width}`);
          const s = await look(); same(`${language} ${width}`, [s.wide <= 0, s.cut, s.inner <= 0], [true, 0, true]);
        }
      }
      sql("UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'");
    });

    await step('4.6.1 enquiries: the bar with every button – a known customer with a phone, waiting for them – takes two lines beside the list', async () => {
      const contact = Number(sql("INSERT INTO ka_contacts (name, email, phone, created_at, updated_at) VALUES ('B7730 customer', 'p13@example.com', '+420 604 734 013', NOW(), NOW()); SELECT LAST_INSERT_ID()").trim());
      sql(`UPDATE ka_poptavky SET contact_id = ${contact}, waiting_since = NOW() - INTERVAL 2 DAY, stav = 1 WHERE idp = 13`);
      try {
        for (const code of ['en', 'cs', 'de', 'es']) {
          sql(`UPDATE ka_uzivatele SET jazyk = '${code}' WHERE user = 'admin'`);
          await p.setViewportSize({ width: 1440, height: 900 });
          await p.goto(detail(13));
          const bar = await p.locator('[data-record-bar]').evaluate((b) => { const seen = [...b.querySelectorAll('a, button, summary, .stitek')].filter((e) => e.checkVisibility()).map((e) => e.getBoundingClientRect()), area = b.getBoundingClientRect();
            return { tall: Math.round(area.height), call: !!b.querySelector('[data-record-call]'), inside: seen.every((r) => r.left >= area.left - 1 && r.right <= area.right + 1) }; });
          await shoot(`bar-${code}-1440`);
          same(`${code}: the call button, inside the bar`, [bar.call, bar.inside], [true, true]);
          if (bar.tall > 112) { throw new Error(`${code}: the bar is ${bar.tall} px high – more than two lines`); }
        }
      } finally { sql(`UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'; UPDATE ka_poptavky SET contact_id = NULL, waiting_since = NULL, stav = 0 WHERE idp = 13; DELETE FROM ka_contacts WHERE id = ${contact}`); }
    });

    await step('4.6.0 enquiries: the person in the bar leads to Handling below the conversation', async () => {
      await p.setViewportSize({ width: 1280, height: 800 });
      await p.goto(detail(14));
      const person = p.locator('[data-record-responsible]');
      same('nobody', (await person.textContent()).trim(), 'Nobody is responsible');
      await p.goto(detail(15));
      const name = sql("SELECT IF(jmeno = '', user, jmeno) FROM ka_uzivatele WHERE idu = 1").trim();
      same('somebody', [(await person.textContent()).trim(), await person.getAttribute('aria-label')], [name, `Responsible person: ${name}`]);
      await person.click();
      await p.waitForFunction(() => { const bar = document.querySelector('[data-record-bar]').getBoundingClientRect(), select = document.getElementById('prirazeno').getBoundingClientRect(), head = document.getElementById('enquiry-handling').getBoundingClientRect(); return head.top >= bar.bottom && select.bottom <= innerHeight; });
      await shoot('handling-1280');
    });

    await step('4.6.0 enquiries: going through the list – the clicked row stays where it was, one that is done stands first, only a click opens one', async () => {
      await p.setViewportSize({ width: 1440, height: 700 });
      await p.goto(detail(15));
      const unread = Number(sql('SELECT COUNT(*) FROM ka_poptavky WHERE stav = 0'));
      await p.locator(`${list} ul`).evaluate((ul) => { ul.scrollTop += 90; });
      await p.locator(`${list} a[href$="id=10"]`).scrollIntoViewIfNeeded(); // as a person would; a row cut by a few pixels comes back whole
      const before = await p.locator(`${list} a[href$="id=10"]`).evaluate((a) => Math.round(a.getBoundingClientRect().top - a.closest('ul').getBoundingClientRect().top));
      await go(() => p.locator(`${list} a[href$="id=10"]`).click());
      let s = await look();
      same(`the clicked row (${before} -> ${s.at})`, [/id=10$/.test(p.url()), s.page, Math.abs(s.at - before) <= 8], [true, 0, true]);
      same('10 was new, nothing else was opened', Number(sql('SELECT COUNT(*) FROM ka_poptavky WHERE stav = 0')), unread - 1);
      await go(() => p.locator('[data-record-status] button').click());
      same('resolved: still the same enquiry, it can be reopened', [/action=detail&id=10$/.test(p.url()), await p.locator('.hlaska[role="status"]').first().textContent().then((m) => m.includes('The enquiry is resolved.')), (await p.locator('[data-record-status] button').textContent()).trim()], [true, true, 'Reopen']);
      s = await look();
      same('resolved: first in the list, in view', [await p.locator(`${list} li a`).first().getAttribute('aria-current'), s.inList, await p.locator(`${list} h2`).textContent()], ['page', true, 'To do (29)']);
      await shoot('resolved-1440');
      // the keyboard: the enquiry first, then the list; Enter opens
      await p.goto(detail(15));
      await p.locator('#obsah, main, .obsah').first().focus();
      await p.keyboard.press('Tab');
      same('Tab from the top of the content', await p.evaluate(() => !!document.activeElement.closest('[data-record-bar]')), true);
      await p.locator(`${list} [aria-current]`).focus(); await p.keyboard.press('Tab'); await shoot('keyboard-1440');
      await go(() => p.keyboard.press('Enter'));
      same('Enter on the next row', /id=14$/.test(p.url()), true);
    });

    await step('4.6.0 enquiries: a reply that was not sent is asked about, a new tab is not; print has the enquiry only; without a script the rows are links', async () => {
      await p.goto(detail(15));
      await p.locator('#odpoved-text').fill('Half a reply');
      await p.locator(`${list} a[href$="id=14"]`).click();
      await p.locator('dialog[data-unsaved-dialog][open] [data-unsaved-stay]').click();
      same('stayed with the text', [/id=15$/.test(p.url()), await p.locator('#odpoved-text').inputValue()], [true, 'Half a reply']);
      const [tab] = await Promise.all([ctx.waitForEvent('page'), p.locator(`${list} a[href$="id=14"]`).click({ button: 'middle' })]);
      await tab.waitForLoadState(); same('a new tab', [/id=14$/.test(tab.url()), await p.locator('dialog[open]').count()], [true, 0]); await tab.close();
      await p.locator(`${list} a[href$="id=14"]`).click();
      await go(() => p.locator('dialog[data-unsaved-dialog][open] [data-unsaved-leave]').click());
      same('left', /id=14$/.test(p.url()), true);
      await p.emulateMedia({ media: 'print' });
      same('print', await p.evaluate(() => ['[data-enquiries-beside]', '[data-record-bar]', '[data-reply-form]', '[data-note-form]', '.zaznam-bok', '[data-enquiry-fields]'].map((q) => document.querySelector(q).checkVisibility())), [false, false, false, false, false, true]);
      same('print: the text of a sent reply, folded on the screen, and the internal summary; no page furniture', await p.evaluate(() => ['[data-thread-item="reply"] .odpoved-text', '[data-thread-item="summary"]', '.menu-prepinac', '.navod-odkaz', '.verze', '.hlaska', '.reference-zadost'].map((q) => [...document.querySelectorAll(q)].some((e) => e.checkVisibility({ contentVisibilityAuto: true })))), [true, true, false, false, false, false, false]);
      same('… folded on the screen', await p.locator('[data-thread-item="reply"] details').evaluate((d) => d.open), false);
      for (const [colorScheme, chosen] of [['dark', null], ['dark', 'tmavy'], ['light', 'tmavy']]) {
        await p.emulateMedia({ media: 'print', colorScheme });
        await p.evaluate((c) => (c ? document.documentElement.setAttribute('data-tema', c) : document.documentElement.removeAttribute('data-tema')), chosen);
        same(`print from the dark mode (${colorScheme}, ${chosen})`, await p.evaluate(() => { const lum = (c) => c.match(/[\d.]+/g).slice(0, 3).reduce((a, b) => a + Number(b), 0) / 3; return [lum(getComputedStyle(document.querySelector('[data-enquiry-fields] dd')).color) < 80, lum(getComputedStyle(document.querySelector('[data-enquiry-fields] dt')).color) < 130, getComputedStyle(document.documentElement).colorScheme]; }), [true, true, 'light']);
      }
      await shoot('print-from-dark');
      if (SHOTS) { await p.pdf({ path: `${SHOTS}/b-print.pdf`, format: 'A4' }); }
      await p.emulateMedia({ media: 'print', colorScheme: 'light' }); await p.evaluate(() => document.documentElement.removeAttribute('data-tema'));
      await shoot('print'); await p.emulateMedia({ media: null });
      const plain = await browser.newContext({ storageState: await ctx.storageState(), viewport: { width: 1440, height: 900 }, javaScriptEnabled: false });
      try {
        const q = await plain.newPage(); await q.goto(detail(28));
        await Promise.all([q.waitForNavigation(), q.locator(`${list} a[href$="id=27"]`).click()]);
        same('without a script', [/id=27$/.test(q.url()), await q.locator(`${list} [aria-current="page"]`).count()], [true, 1]);
      } finally { await plain.close(); }
    });
  } finally {
    if (ctx) { await ctx.close(); }
    sql(`UPDATE ka_uzivatele SET jazyk = 'en' WHERE user = 'admin'; DELETE FROM ka_poptavky; INSERT INTO ka_poptavky SELECT * FROM ka_b7730; DROP TABLE ka_b7730; DELETE FROM ka_nastaveni WHERE promenna IN (${keys})`);
    for (const [k, v] of mail) { sql(`INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('${k}', '${(v || '').replace(/'/g, "''")}')`); }
  }
};
