// Kaleta browser steps 7800 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.7.0 – planning an interview: in person or online, the time of day always 24-hour
// (typed, or chosen from the list with the mouse, a finger and the keyboard), in a browser in American English and in
// Czech; the same field with a date in News, a page, a collection item and a newsletter; light, dark, 1440–320 px, axe, and without JavaScript.
export default async (t) => {
  const { BASE, SHOTS, sql, browser, context, step, AXE, WCAG } = t;
  const day = new Date(Date.now() + 9 * 86400000).toISOString().slice(0, 10);
  const fail = (text) => { throw new Error(text); };
  const is = (what, got, wanted) => { if (got !== wanted) { fail(`${what}: ${JSON.stringify(got)}, not ${JSON.stringify(wanted)}`); } };

  await step('4.7.0 an interview is in person or online and its time is 24-hour – en-US, cs-CZ, a phone, no JavaScript, axe', async () => {
    const extensions = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'").trim();
    sql(`DROP TABLE IF EXISTS ka_b7800_set; CREATE TABLE ka_b7800_set AS SELECT * FROM ka_nastaveni WHERE promenna LIKE 'company_%' OR promenna IN ('extensions', 'mail_mode', 'smtp_host', 'tasks_last_run');
      REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '${extensions || 'novinky,poptavky,customers,pipeline,statistika,presmerovani,claude'},applications,newsletter'), ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('tasks_last_run', UNIX_TIMESTAMP()),
        ('company_street', 'Example Street 12'), ('company_postcode', '760 01'), ('company_city', 'Exampleton');
      INSERT INTO ka_applications (received_at, job_title, form, name, email, data, status, status_at, last_activity_at)
        VALUES (NOW(), 'Warehouse coordinator', 'Job application', 'Dana Example', 'dana-b7800@example.com', '[]', 'reviewed', NOW(), NOW())`);
    const id = sql("SELECT MAX(id) FROM ka_applications WHERE email = 'dana-b7800@example.com'").trim();
    const planUrl = `${BASE}/admin.php?module=applications&action=interview&application=${id}`;
    const stored = () => sql(`SELECT CONCAT_WS('|', DATE_FORMAT(starts_at, '%H:%i'), place, video_url) FROM ka_interviews WHERE application_id = ${id} ORDER BY id DESC LIMIT 1`).trim();
    const state = await context.storageState();
    const contexts = [];
    const open = async (options) => { const c = await browser.newContext({ storageState: state, viewport: { width: 1440, height: 900 }, ...options }); contexts.push(c); return c.newPage(); };
    const shot = async (p, name, fullPage = false) => { if (SHOTS) { await p.screenshot({ path: `${SHOTS}/470e-${name}.png`, fullPage }); } };
    const save = (p) => Promise.all([p.waitForNavigation(), p.locator('[data-interview-form] button[type="submit"]').click()]);
    try {
      // ---------- a browser in American English: the field of the browser would show AM and PM ----------
      const p = await open({ locale: 'en-US' });
      await p.goto(planUrl, { waitUntil: 'networkidle' });
      const time = p.locator('#pohovor-cas'), rows = p.locator('.vyber-casy:popover-open li'), marked = p.locator('.vyber-casy li[aria-selected="true"]');
      is('native time fields', await p.locator('input[type="time"], input[type="datetime-local"]').count(), 0);
      is('in person: the address and no link', `${await p.locator('#pohovor-misto').isVisible()} ${await p.locator('#pohovor-video').isVisible()}`, 'true false');
      is('two types', await p.locator('input[name="where"]').count(), 2);

      // the loose forms, all times stay in the list, the typed time wins
      for (const [typed, wanted] of [['1430', '14:30'], ['14.30', '14:30'], ['930', '09:30'], ['9', '09:00'], [' 9:10 ', '09:10'], ['0', '00:00']]) {
        await time.fill('');
        await time.pressSequentially(typed);
        is(`the list while typing "${typed}"`, await rows.count(), 96);
        await time.press('Tab');
        is(`"${typed}"`, await time.inputValue(), wanted);
        is('the list after leaving the field', await rows.count(), 0);
      }
      // the list opens at the present value; between two quarters the arrows go to the next one
      await time.fill('09:10');
      await time.press('Tab');
      await time.click();
      await rows.first().waitFor();
      const seen = await p.evaluate(() => { const l = document.querySelector('.vyber-casy:popover-open'), b = l.getBoundingClientRect(); return [...l.children].filter((li) => { const r = li.getBoundingClientRect(); return r.top >= b.top - 1 && r.bottom <= b.bottom + 1; }).map((li) => li.textContent); });
      if (!seen.includes('09:00') || !seen.includes('09:15')) { fail(`the list does not open at the present value: ${seen}`); }
      await time.press('ArrowDown');
      is('arrow down from 09:10', await marked.textContent(), '09:15');
      is('the marked row is announced', await time.getAttribute('aria-activedescendant'), await marked.getAttribute('id'));
      await time.press('ArrowUp'); await time.press('ArrowUp');
      is('two arrows up', await marked.textContent(), '08:45');
      await time.press('Escape');
      is('Escape keeps the value', `${await time.inputValue()} ${await rows.count()}`, '09:10 0');
      await time.press('ArrowDown'); await time.press('ArrowDown'); await time.press('Enter');
      is('Enter takes the row and sends nothing', `${await time.inputValue()} ${p.url() === planUrl}`, '09:15 true');
      await time.click();
      await rows.filter({ hasText: '14:30' }).click();
      is('a click in the list', `${await time.inputValue()} ${await rows.count()}`, '14:30 0');
      is('the end in words', await p.locator('[data-interview-end]').textContent(), 'ends at 15:30');
      await p.selectOption('#pohovor-delka', '45');
      is('the end follows the length', await p.locator('[data-interview-end]').textContent(), 'ends at 15:15');
      // nonsense is not sent and says why
      await p.fill('#pohovor-den', day);
      await time.fill('25:00');
      await p.locator('[data-interview-form] button[type="submit"]').click();
      is('25:00 is not sent', `${p.url() === planUrl} ${await time.evaluate((f) => f.validationMessage)}`, 'true Write the time like 14:30, or choose it from the list.');

      // the type: by keyboard, nothing typed is lost, only the chosen one is stored
      await time.fill('14:30');
      await p.fill('#pohovor-misto', 'Meeting room 2, Example Street 12');
      await p.locator('input[name="where"][value="in_person"]').focus();
      await p.keyboard.press('ArrowRight');
      is('online: the link and no address', `${await p.locator('#pohovor-misto').isVisible()} ${await p.locator('#pohovor-video').isVisible()}`, 'false true');
      await p.locator('[data-interview-form] button[type="submit"]').click();
      is('online without a link is not sent', p.url(), planUrl);
      await p.fill('#pohovor-video', 'https://meet.example.com/abc-defg');
      await p.locator('label', { hasText: 'In person' }).click();
      is('back in person: the address as typed', await p.locator('#pohovor-misto').inputValue(), 'Meeting room 2, Example Street 12');
      await p.locator('label', { hasText: 'Online meeting' }).click();
      is('online again: the link as typed', await p.locator('#pohovor-video').inputValue(), 'https://meet.example.com/abc-defg');
      await shot(p, 'interview-online-1440-light');
      await save(p);
      is('stored', stored(), '14:30||https://meet.example.com/abc-defg');
      const where = p.locator('.pohovor-souhrn');
      if (!/Online meeting · Video call/.test(await where.textContent()) || /Example Street/.test(await p.locator('.pohovor-email').textContent())) { fail(`the e-mail screen: ${await where.textContent()}`); }
      is('the link opens the call', await where.locator('a').getAttribute('href'), 'https://meet.example.com/abc-defg');
      await shot(p, 'interview-mail-online-1440-light');
      await p.goto(`${BASE}/admin.php?module=applications&action=detail&id=${id}`, { waitUntil: 'networkidle' });
      await shot(p, 'application-online-1440-light', true);
      const interview = sql(`SELECT MAX(id) FROM ka_interviews WHERE application_id = ${id}`).trim();

      // ---------- every width, light and dark: no sideways scroll, big enough, the list inside the window ----------
      for (const colorScheme of ['light', 'dark']) {
        for (const [width, height] of [[1440, 900], [1024, 768], [390, 844], [320, 640]]) {
          const phone = width < 641;
          const q = await open({ locale: 'en-US', colorScheme, viewport: { width, height }, hasTouch: phone, isMobile: phone });
          await q.goto(planUrl, { waitUntil: 'networkidle' });
          await q.fill('#pohovor-den', day);
          await q.fill('#pohovor-cas', '14:30');
          if (phone) { await q.locator('#pohovor-cas').tap(); } else { await q.locator('#pohovor-cas').click(); }
          await q.locator('.vyber-casy:popover-open').waitFor();
          await q.waitForTimeout(200);
          const m = await q.evaluate(() => {
            const box = (s) => document.querySelector(s).getBoundingClientRect(), list = box('.vyber-casy:popover-open');
            return { wide: document.documentElement.scrollWidth > innerWidth + 1, row: box('.vyber-casy li').height, inside: list.top >= 0 && list.left >= 0 && list.right <= innerWidth && list.bottom <= innerHeight,
              radio: box('.pohovor-typ label').height, field: box('#pohovor-cas').height, oneLine: Math.abs(box('#pohovor-den').top - box('#pohovor-delka').top) < 8 };
          });
          if (m.wide || !m.inside || m.radio < 44 || m.field < 40 || m.row < (phone ? 44 : 40) || (!phone && !m.oneLine)) { fail(`${width} px ${colorScheme}: ${JSON.stringify(m)}`); }
          await shot(q, `interview-${width}-${colorScheme}`);
          if (phone) {
            await q.locator('.vyber-casy:popover-open li', { hasText: '14:45' }).tap();
            is(`a tap in the list at ${width} px`, await q.locator('#pohovor-cas').inputValue(), '14:45');
          }
        }
      }

      // ---------- Czech: the same field; an interview with both keeps both; the change form ----------
      sql(`UPDATE ka_interviews SET place = 'Example Street 12' WHERE id = ${interview}`);
      const cs = await open({ locale: 'cs-CZ' });
      const me = sql("SELECT idu, jazyk FROM ka_uzivatele WHERE user = 'admin'").trim().split('\t');
      sql(`UPDATE ka_uzivatele SET jazyk = 'cs' WHERE idu = ${me[0]}`);
      try {
        await cs.goto(`${BASE}/admin.php?module=applications&action=interview&id=${interview}`, { waitUntil: 'networkidle' });
        is('both: three types, the third chosen', `${await cs.locator('input[name="where"]').count()} ${await cs.locator('input[name="where"]:checked').getAttribute('value')}`, '3 both');
        is('both fields', `${await cs.locator('#pohovor-misto').isVisible()} ${await cs.locator('#pohovor-video').isVisible()}`, 'true true');
        is('the end in Czech', await cs.locator('[data-interview-end]').textContent(), 'končí v 15:15');
        await shot(cs, 'interview-both-cs-1440-light');
        await cs.locator('#pohovor-cas').fill('8.5');
        await cs.locator('#pohovor-cas').blur();
        is('nonsense in Czech', await cs.locator('#pohovor-cas').evaluate((f) => f.validationMessage), 'Napište čas například jako 14:30, nebo ho vyberte ze seznamu.');
        await cs.locator('#pohovor-cas').fill('16');
        await save(cs);
        is('both stay', stored(), '16:00|Example Street 12|https://meet.example.com/abc-defg');
      } finally {
        sql(`UPDATE ka_uzivatele SET jazyk = '${me[1] || ''}' WHERE idu = ${me[0]}`);
      }

      // ---------- without JavaScript: the server reads the same forms and saves the chosen type ----------
      const plain = await open({ locale: 'en-US', javaScriptEnabled: false });
      await plain.goto(planUrl);
      await plain.fill('#pohovor-den', day);
      await plain.fill('#pohovor-cas', '7:x');
      await save(plain);
      is('the refused form', `${await plain.locator('.hlaska-chyba').textContent().then((x) => /“7:x” is not understood/.test(x))} ${await plain.inputValue('#pohovor-cas')} ${await plain.inputValue('#pohovor-den')}`, `true 7:x ${day}`);
      await plain.fill('#pohovor-cas', '745');
      await plain.locator('label', { hasText: 'Online meeting' }).click();
      await plain.fill('#pohovor-video', 'https://meet.example.com/plain');
      await save(plain);
      is('stored without JavaScript', stored(), '07:45||https://meet.example.com/plain');

      // ---------- a date with a time (News), the new fields under axe ----------
      const axePage = await open({ locale: 'en-US', bypassCSP: true });
      for (const url of [planUrl, `${BASE}/admin.php?module=news&action=new`, `${BASE}/admin.php?module=my_work`]) {
        await axePage.goto(url, { waitUntil: 'networkidle' });
        const field = axePage.locator('input[data-time]:visible').first();
        if (url.includes('my_work')) { await axePage.locator('[data-new-task] > summary').click(); }
        await field.click();
        await axePage.locator('.vyber-casy:popover-open').waitFor();
        await axePage.addScriptTag({ path: AXE });
        const found = await axePage.evaluate((tags) => axe.run(document, { runOnly: tags }).then((r) => r.violations.map((v) => `${v.id}: ${v.nodes.slice(0, 3).map((n) => n.target).join(', ')}`)), [...WCAG, 'wcag22aa']);
        if (found.length) { fail(`axe on ${url}: ${found.join('; ')}`); }
        await shot(axePage, url.includes('news') ? 'news-1440-light' : url.includes('my_work') ? 'task-1440-light' : 'interview-axe');
      }
      // the date and its time side by side in every form that has them (at 320 px they may take two lines), without a sideways scroll on a phone, light and dark
      sql(`INSERT INTO ka_kolekce (nazev, seo_link, pole, detail) VALUES ('B7800 events', 'b7800', '[{"klic":"starts","popisek":"Starts","typ":"termin"}]', 0);
        INSERT INTO ka_newsletters (subject, intro, status, created) VALUES ('B7800 letter', '', 'draft', NOW())`);
      const forms = { news: 'module=news&action=new', page: 'module=pages&action=new', schedule: 'module=schedules&action=edit',
        item: `module=collections&action=item&id=${sql("SELECT idk FROM ka_kolekce WHERE seo_link = 'b7800'").trim()}`,
        newsletter: `module=newsletters&action=edit&id=${sql("SELECT id FROM ka_newsletters WHERE subject = 'B7800 letter'").trim()}` };
      for (const [width, height, colorScheme] of [[1440, 900, 'dark'], [390, 844, 'light'], [320, 640, 'light']]) {
        const f = await open({ locale: 'en-US', colorScheme, viewport: { width, height } });
        for (const [name, query] of Object.entries(forms)) {
          await f.goto(`${BASE}/admin.php?${query}`, { waitUntil: 'networkidle' });
          await f.evaluate(() => document.querySelectorAll('details').forEach((d) => { if (d.querySelector('input[data-time]')) { d.open = true; } }));
          const m = await f.evaluate(() => ({ wide: document.documentElement.scrollWidth > innerWidth + 1, fields: document.querySelectorAll('input[data-time]').length,
            apart: [...document.querySelectorAll('.datum-cas')].filter((x) => x.offsetParent && Math.abs(x.firstElementChild.getBoundingClientRect().top - x.querySelector('[data-time]').getBoundingClientRect().top) > 6).length }));
          if (m.wide || (width > 320 && m.apart) || !m.fields) { fail(`${name} at ${width} px: ${JSON.stringify(m)}`); }
          await f.locator('input[data-time]:visible').first().scrollIntoViewIfNeeded();
          await shot(f, `form-${name}-${width}-${colorScheme}`);
        }
      }
    } finally {
      for (const c of contexts) { await c.close(); }
      sql(`DELETE FROM ka_kolekce WHERE seo_link = 'b7800'; DELETE FROM ka_newsletters WHERE subject = 'B7800 letter'; DELETE FROM ka_interview_people WHERE interview_id IN (SELECT id FROM ka_interviews WHERE application_id = ${id}); DELETE FROM ka_interviews WHERE application_id = ${id}; DELETE FROM ka_applications WHERE id = ${id};
        DELETE FROM ka_nastaveni WHERE promenna LIKE 'company_%' OR promenna IN ('extensions', 'mail_mode', 'smtp_host', 'tasks_last_run'); INSERT INTO ka_nastaveni SELECT * FROM ka_b7800_set; DROP TABLE ka_b7800_set`);
    }
  });

  // a draft kept before 4.7.0 has the date and the time in one value – Restore it puts each into its own field
  await step('4.7.0 a draft kept before the update keeps its publish date and time (news, a page); a new draft too', async () => {
    const c = await browser.newContext({ storageState: await context.storageState(), locale: 'en-US', viewport: { width: 1440, height: 900 } });
    try {
      const p = await c.newPage();
      for (const [module, draft, name] of [['news', 'novinka-0', 'datum'], ['pages', 'stranka-0', 'zverejnit_od']]) {
        for (const [what, kept, wanted] of [['an old draft', { [name]: '2027-03-04T10:20' }, '2027-03-04 10:20'], ['a new draft', { [name]: '2027-03-05', [`${name}_time`]: '09:10' }, '2027-03-05 09:10']]) {
          await p.goto(`${BASE}/admin.php?module=${module}&action=new`, { waitUntil: 'networkidle' });
          await p.evaluate(([key, pole]) => localStorage.setItem(key, JSON.stringify({ cas: Date.now(), pole })), [`kaleta-koncept:${draft}`, { titulek: 'B7800 kept draft', ...kept }]);
          await p.reload({ waitUntil: 'networkidle' });
          await p.locator('.hlaska button', { hasText: 'Restore it' }).click();
          is(`${module}: ${what}`, await p.evaluate((n) => ['titulek', n, `${n}_time`].map((x) => document.querySelector(`form[data-koncept] [name="${x}"]`).value).join(' '), name), `B7800 kept draft ${wanted}`);
          await p.evaluate((key) => localStorage.removeItem(key), `kaleta-koncept:${draft}`);
        }
      }
    } finally {
      await c.close();
    }
  });

  // ---------- the corrections of the final review ----------
  await step('4.7.0 the arrows write the time at once, Escape gives it back, a click selects it; a reset, a restored draft and a new item without a text', async () => {
    sql(`INSERT INTO ka_contacts (email, name, created_at, updated_at) VALUES ('b7800@example.com', 'B7800 Dana Example', NOW(), NOW());
      INSERT INTO ka_applications (received_at, job_title, form, name, email, data, status, status_at, last_activity_at) VALUES (NOW(), 'B7800', 'Job application', 'Dana Example', 'dana-b7800@example.com', '[]', 'reviewed', NOW(), NOW())`);
    const id = sql("SELECT MAX(id) FROM ka_applications WHERE job_title = 'B7800'").trim(), extensions = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'").trim();
    sql(`UPDATE ka_nastaveni SET hodnota = CONCAT(hodnota, ',applications') WHERE promenna = 'extensions'`);
    const c = await browser.newContext({ storageState: await context.storageState(), locale: 'en-US', viewport: { width: 1440, height: 900 } });
    try {
      const p = await c.newPage();
      const stored = () => sql(`SELECT DATE_FORMAT(starts_at, '%H:%i') FROM ka_interviews WHERE application_id = ${id} ORDER BY id DESC LIMIT 1`).trim();
      const time = p.locator('#pohovor-cas'), end = p.locator('[data-interview-end]');
      await p.goto(`${BASE}/admin.php?module=applications&action=interview&application=${id}`, { waitUntil: 'networkidle' });
      await p.fill('#pohovor-den', day);
      await p.fill('#pohovor-misto', 'Example Street 12');
      await time.fill('9:10');
      await time.press('Tab');
      await time.click();
      await p.keyboard.type('1005');
      is('a click selects the old time', await time.inputValue(), '1005');
      await time.press('ArrowDown'); await time.press('ArrowDown');
      is('the arrows write the marked time', `${await time.inputValue()} ${await end.textContent()}`, '10:30 ends at 11:30');
      await time.press('Escape');
      is('Escape gives back what was there before the arrows', await time.inputValue(), '1005');
      await time.press('ArrowDown'); await time.press('ArrowDown');
      is('… and the arrows go on from it', await time.inputValue(), '10:15');
      await Promise.all([p.waitForNavigation(), p.locator('[data-interview-form] button[type="submit"]').click()]);
      is('saved with the mouse: the marked time', stored(), '10:15');
      await p.goto(`${BASE}/admin.php?module=applications&action=interview&application=${id}`, { waitUntil: 'networkidle' });
      await time.fill('10:00'); await time.fill('25:00');
      await p.evaluate(() => document.querySelector('[data-interview-form]').reset());
      await p.waitForTimeout(50);
      is('a reset form: no message, no end', `${await time.inputValue()}|${await time.evaluate((f) => f.validationMessage === 'Write the time like 14:30, or choose it from the list.')}|${await end.textContent()}`, '|false|');

      // the name of the time in the log of a contact does not change with the list
      await p.goto(`${BASE}/admin.php?module=contacts&action=detail&id=${sql("SELECT id FROM ka_contacts WHERE email = 'b7800@example.com'").trim()}`, { waitUntil: 'networkidle' });
      await p.locator('[data-activity-form] input[name="time"]').click();
      await p.keyboard.press('ArrowDown');
      is('the name of the time field', await p.locator('[data-activity-form]').getByRole('combobox', { name: 'Time', exact: true }).count(), 1);

      // Restore it over a time that was refused; a kept copy that differs only in the time is not offered
      const news = `${BASE}/admin.php?module=news&action=new`, key = 'kaleta-koncept:novinka-0';
      const keep = (pole) => p.evaluate(([k, v]) => localStorage.setItem(k, JSON.stringify({ cas: Date.now(), pole: v })), [key, pole]);
      await p.goto(news, { waitUntil: 'networkidle' });
      await keep({ titulek: 'B7800 kept', datum: day, datum_time: '09:10' });
      await p.reload({ waitUntil: 'networkidle' });
      const at = p.locator('form[data-koncept] [name="datum_time"]');
      await at.fill('25:00');
      await p.locator('.hlaska button', { hasText: 'Restore it' }).click();
      is('a restored time is a good one', `${await at.inputValue()} ${await at.evaluate((f) => f.validationMessage)}`, '09:10 ');
      for (const module of ['news', 'pages']) {
        const k = module === 'news' ? key : 'kaleta-koncept:stranka-0';
        await p.goto(`${BASE}/admin.php?module=${module}&action=new`, { waitUntil: 'networkidle' });
        await p.evaluate(([name, field]) => localStorage.setItem(name, JSON.stringify({ cas: Date.now(), pole: { titulek: '', [field]: '00:01' } })), [k, module === 'news' ? 'datum_time' : 'zverejnit_od_time']);
        await p.reload({ waitUntil: 'networkidle' });
        is(`${module}: nothing was written, nothing is offered`, await p.locator('.hlaska button', { hasText: 'Restore it' }).count(), 0);
      }
    } finally {
      await c.close();
      sql(`UPDATE ka_nastaveni SET hodnota = '${extensions}' WHERE promenna = 'extensions'; DELETE FROM ka_contacts WHERE email = 'b7800@example.com'; DELETE FROM ka_novinky_koncepty WHERE idc = 0;
        DELETE FROM ka_interview_people WHERE interview_id IN (SELECT id FROM ka_interviews WHERE application_id = ${id}); DELETE FROM ka_interviews WHERE application_id = ${id}; DELETE FROM ka_applications WHERE id = ${id}`);
    }
  });

  await step('4.7.0 the builder takes a time as it is typed; one it does not understand is named and stops saving and publishing', async () => {
    const build = JSON.stringify({ v: 1, deti: [{ id: 'b7800s', typ: 'sekce', znacka: 'section', obsah: {}, deti: [{ id: 'b7800h', typ: 'nadpis', znacka: 'h1', obsah: { text: 'B7800' } }, { id: 'b7800o', typ: 'odpocet', znacka: 'div', obsah: { cil: '2031-02-02 09:10', konec: '' } }] }] });
    sql(`INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, stavba) VALUES ('b7800-countdown', 'B7800 countdown', '', 0, '${build}')`);
    const id = sql("SELECT ids FROM ka_stranky WHERE seo_link = 'b7800-countdown'").trim();
    const goal = (column) => (/"cil":"([^"]*)"/.exec(sql(`SELECT COALESCE(${column}, '') FROM ka_stranky WHERE ids = ${id}`)) || ['', ''])[1];
    const c = await browser.newContext({ storageState: await context.storageState(), locale: 'en-US', viewport: { width: 1440, height: 900 } });
    await c.addInitScript(() => { try { localStorage.setItem('ka-st-prohlidka', '1'); } catch (e) { /* ignore */ } });
    try {
      const p = await c.newPage();
      const bar = p.locator('.st-lista .st-stav'), date = p.locator('.st-panel .datum-cas input[type="date"]'), time = p.locator('.st-panel .datum-cas input[role="combobox"]'), note = p.locator('.st-panel .datum-cas .st-chyba-pole');
      const says = (text) => p.waitForFunction((x) => document.querySelector('.st-lista .st-stav').textContent.includes(x), text, { timeout: 15000 }).catch(async () => fail(`the bar says "${await bar.textContent()}", not "${text}"`));
      const select = (x) => p.locator('.st-platno iframe').last().contentFrame().locator(x).first().click({ position: { x: 4, y: 4 } });
      await p.goto(`${BASE}/admin.php?module=pages&action=builder&id=${id}#element=b7800o`, { waitUntil: 'networkidle' });
      await time.waitFor();
      // Ctrl+S with the list open
      await time.click();
      await p.keyboard.type('1015');
      await p.keyboard.press('Control+s');
      await says('Draft saved');
      is('typed and saved with the keyboard', goal('stavba_koncept'), '2031-02-02 10:15');
      // no time: named at the field and in the bar, another change waits with it, nothing is published
      await time.fill('25:00');
      await p.locator('.st-panel [data-pole="konec"] input').fill('Over');
      await says('Not saved – Countdown: check the time');
      is('named at the field', await note.textContent(), 'Write the time like 14:30, or choose it from the list.');
      if (SHOTS) { await p.screenshot({ path: `${SHOTS}/470f-builder-wrong-time.png` }); }
      await p.locator('.st-lista .st-tl-hlavni').click();
      await p.waitForTimeout(1200);
      is('nothing is published and nothing saved', `${await p.locator('dialog[open]').count()} ${goal('stavba')} ${sql(`SELECT stavba_koncept LIKE '%Over%' FROM ka_stranky WHERE ids = ${id}`).trim()}`, '0 2031-02-02 09:10 0');
      await says('Not saved');
      // another element and back: the time is still there with its message
      await select('h1');
      await time.waitFor({ state: 'detached' });
      await p.keyboard.press('Control+s');
      await says('Not saved – Countdown');
      await select('.ka-odpocet');
      is('back at the element', `${await time.inputValue()} ${await note.textContent()}`, '25:00 Write the time like 14:30, or choose it from the list.');
      // leaving asks
      let asked = 0;
      p.once('dialog', (d) => { asked++; d.dismiss(); });
      await p.evaluate(() => { location.href = 'admin.php'; });
      await p.waitForTimeout(500);
      is('leaving asks', asked, 1);
      // corrected: everything that waited is saved, and published
      await time.click();
      await p.keyboard.type('1130');
      await says('Draft saved');
      is('corrected', `${goal('stavba_koncept')} ${sql(`SELECT stavba_koncept LIKE '%Over%' FROM ka_stranky WHERE ids = ${id}`).trim()} ${await note.textContent()}`, '2031-02-02 11:30 1 ');
      // the date cleared = no countdown date; a time alone asks for the date
      await date.fill('');
      await says('Draft saved');
      is('cleared', goal('stavba_koncept'), '');
      await time.fill('12:00');
      await time.press('Tab');
      await says('Not saved – Countdown: check the time');
      is('the date is asked for at the field', await note.textContent(), 'Fill in the date as well, not only the time.');
      await date.fill('2031-03-04');
      await says('Draft saved');
      is('the date is there', goal('stavba_koncept'), '2031-03-04 12:00');
      await time.click();
      await p.keyboard.type('1345');
      await p.locator('.st-lista .st-tl-hlavni').click();
      const anyway = p.locator('dialog[open] .st-tl-hlavni');
      await anyway.or(bar.filter({ hasText: /^Published/ })).first().waitFor();
      if (await anyway.count()) { await anyway.click(); }
      await says('Published');
      is('published right after typing', goal('stavba'), '2031-03-04 13:45');

      // a refused time never leaves its first digits ("2" = 02:00) in the build: leaving, a copy, Undo, publishing
      const drafts = () => sql(`SELECT COALESCE(stavba_koncept, '') FROM ka_stranky WHERE ids = ${id}`).match(/"cil":"[^"]*"/g) || [];
      const open = () => p.goto(`${BASE}/admin.php?module=pages&action=builder&id=${id}#element=b7800o`, { waitUntil: 'networkidle' });
      const undo = p.getByRole('button', { name: 'Undo (Ctrl+Z)' });
      const leave = async () => {
        p.once('dialog', (d) => d.accept());
        await p.goto(`${BASE}/admin.php?module=pages`, { waitUntil: 'networkidle' });
        await p.waitForTimeout(400);
      };
      await open();
      await time.click();
      await p.keyboard.type('25:00');
      await p.keyboard.press('Tab');
      await says('Not saved – Countdown: check the time');
      await leave();
      is('left with a refused time: no draft', drafts().join(), '');
      await open();
      is('… and the old time is back', await time.inputValue(), '13:45');
      await time.click();
      await p.keyboard.type('2');
      await says('Draft saved'); // a pause after the first digit
      await p.keyboard.type('5:00');
      await p.keyboard.press('Tab');
      await says('Not saved');
      const covered = () => p.evaluate(() => { // what of the page name lies under the buttons beside it
        const next = document.querySelector('.st-lista .st-nazev').nextElementSibling.getBoundingClientRect().left;
        return [...document.querySelectorAll('.st-lista .st-nazev *')].filter((x) => x.getBoundingClientRect().right > next).map((x) => x.className).join();
      });
      for (const width of [1440, 1280, 1024]) {
        await p.setViewportSize({ width, height: 900 });
        is(`the name of the page at ${width} px`, await covered(), '');
      }
      await p.setViewportSize({ width: 1440, height: 900 });
      await leave();
      is('left after a pause: the old time', drafts().join(), '"cil":"2031-03-04 13:45"');
      await open();
      await time.click();
      await p.keyboard.type('25:00');
      await p.keyboard.press('Tab');
      await select('.ka-odpocet');
      await p.keyboard.press('Control+d');
      await p.waitForFunction(() => document.querySelector('.st-panel .datum-cas input[role="combobox"]').value === '13:45');
      is('a copy has the old time', await note.textContent(), '');
      await says('Not saved');
      await undo.click();
      await says('Draft saved');
      is('the first Undo clears only the refused time', drafts().join(), '"cil":"2031-03-04 13:45","cil":"2031-03-04 13:45"');
      await undo.click();
      await p.waitForTimeout(1200);
      is('the second one takes back the copy', drafts().join(), '"cil":"2031-03-04 13:45"');
      is('nothing more to undo', await undo.isDisabled(), true);
      await select('.ka-odpocet');
      is('the stored time stands there', `${await time.inputValue()}|${await note.textContent()}`, '13:45|');
      // a time saved with Ctrl+S is the one that comes back; 99 was never a time
      await time.click();
      await p.keyboard.type('1015');
      await p.keyboard.press('Control+s');
      await says('Draft saved');
      await p.keyboard.type('9');
      await p.keyboard.press('Tab');
      await says('Not saved');
      await undo.click();
      await says('Draft saved');
      is('the time saved on purpose stays', `${await time.inputValue()} ${drafts().join()}`, '10:15 "cil":"2031-03-04 10:15"');
      await p.locator('.st-lista .st-tl-hlavni').click();
      await anyway.or(bar.filter({ hasText: /^Published/ })).first().waitFor();
      if (await anyway.count()) { await anyway.click(); }
      await says('Published');
      is('published after Undo', goal('stavba'), '2031-03-04 10:15');
    } finally {
      await c.close();
      sql(`DELETE FROM ka_stavba_revize WHERE ids = ${id}; DELETE FROM ka_stranky WHERE ids = ${id}`);
    }
  });
};
