// Kaleta browser steps 7080 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.7, the screens of daily work: a reply or a note being written stays when another
// form of the record reloads the page (data-keep-text, image/admin.js), goes when it is sent or left on purpose, and no storage
// keeps it after the sign-out; the enquiries on a phone are short cards; a missing required field lands below the sticky header.
export default async (t) => {
  const { BASE, PASSWORD, browser, context, watch, sql, step, SHOTS } = t;

  await step('4.1.7: a typed note comes back after another form of the enquiry and of the customer, and is forgotten when it should be', async () => {
    const enquiry = sql(`INSERT INTO ka_poptavky (datum, formular, stranka, email, data, stav) VALUES (NOW(), 'B7081', '/', 'b7081@example.com', '[["Name","Jane B7081"]]', 1); SELECT LAST_INSERT_ID();`).trim();
    const contact = sql(`INSERT INTO ka_contacts (email, email_norm, name, source, created_at, updated_at) VALUES ('b7081@example.com', 'b7081@example.com', 'Jane B7081', 'manual', NOW(), NOW()); SELECT LAST_INSERT_ID();`).trim();
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    let asked = 0;
    p.on('dialog', (d) => { asked++; d.accept(); });
    const go = (action) => Promise.all([p.waitForNavigation({ waitUntil: 'load' }), action()]);
    const open = () => p.goto(`${BASE}/admin.php?module=enquiries&action=detail&id=${enquiry}`);
    const is = async (selector, expected, when) => { const v = await p.inputValue(selector); if (v !== expected) { throw new Error(`${when}: "${v}", not "${expected}"`); } };
    try {
      await p.goto(`${BASE}/admin.php`);
      await p.fill('input[name="user"]', 'admin');
      await p.fill('input[name="password"]', PASSWORD);
      await go(() => p.keyboard.press('Enter'));
      await open();
      await p.locator('summary', { hasText: 'Add an internal note' }).click();
      await p.locator('#nova-poznamka').pressSequentially('Half a note');
      await go(() => p.locator('form[action*="action=triage"] [type="submit"]').first().click());
      await is('#nova-poznamka', 'Half a note', 'after the handling was saved');
      if (!(await p.locator('#nova-poznamka').isVisible())) { throw new Error('the half-written note came back hidden in its closed block'); }
      await go(() => p.locator('[data-record-status] button').click());
      await open();
      await is('#nova-poznamka', 'Half a note', 'after the enquiry was resolved');
      if (asked) { throw new Error('the browser asked although the text is kept'); }
      await p.locator('[data-record-bar] > a').click();
      await go(() => p.locator('dialog[data-unsaved-dialog][open] [data-unsaved-leave]').click());
      await open();
      await is('#nova-poznamka', '', 'after leaving without saving');
      await p.locator('summary', { hasText: 'Add an internal note' }).click();
      await p.locator('#nova-poznamka').pressSequentially('A whole note');
      await go(() => p.locator('[data-note-form] button').click());
      await is('#nova-poznamka', '', 'after the note was sent');
      if (!(await p.locator('[data-thread]').textContent()).includes('A whole note')) { throw new Error('the note is not in the conversation'); }

      await p.goto(`${BASE}/admin.php?module=contacts&action=detail&id=${contact}`);
      await p.locator('#zapis-text').pressSequentially('Called about the');
      await go(() => p.locator('[data-contact-owner] [type="submit"]').click());
      await is('#zapis-text', 'Called about the', 'after the responsible person was saved');
      await go(() => p.evaluate(() => document.querySelector('form[action*="logout"]').requestSubmit()));
      if (await p.evaluate(() => JSON.stringify([{ ...localStorage }, { ...sessionStorage }]).includes('Called about'))) { throw new Error('the text stays in the browser after the sign-out'); }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_poptavky WHERE idp = ${enquiry || 0}; DELETE FROM ka_contacts WHERE id = ${contact || 0}`);
    }
  });

  await step('4.1.7: an enquiry on a phone is a short card with its text, its status and the tick in the corner', async () => {
    const text = 'Good morning, we would like an offer for a fitted kitchen of about three by two metres, when could you come to measure it? '.repeat(2).trim();
    const id = sql(`INSERT INTO ka_poptavky (datum, formular, stranka, email, data, stav) VALUES (NOW(), 'Contact form', '/contact', 'b7083@example.com', '[["Name","Jane B7083"],["E-mail","b7083@example.com"],["Message","${text}"]]', 0); SELECT LAST_INSERT_ID();`).trim();
    const ctx = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 390, height: 844 }, locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const colorScheme of ['light', 'dark']) {
        await p.emulateMedia({ colorScheme });
        await p.goto(`${BASE}/admin.php?module=enquiries&search=b7083`, { waitUntil: 'load' });
        const row = p.locator(`tr:has(input[value="${id}"])`);
        const card = await row.evaluate((tr) => {
          const box = (el) => el.getBoundingClientRect();
          const content = tr.querySelector('[data-enquiry-text]'), tick = tr.querySelector('input[type="checkbox"]');
          const center = [box(tick).left + box(tick).width / 2, box(tick).top + box(tick).height / 2];
          return { height: box(tr).height, text: content.textContent, textHeight: box(content).height, corner: box(tr).right - box(tick).right < 30 && box(tick).top - box(tr).top < 30,
            hit: document.elementFromPoint(...center) === tick, wide: document.documentElement.scrollWidth > window.innerWidth + 1, status: !!tr.querySelector('.stitek') };
        });
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7083-${colorScheme}.png` }); }
        if (card.height > 180 || card.textHeight > 60) { throw new Error(`${colorScheme}: the card is ${card.height} px high, its text ${card.textHeight} px`); }
        if (!card.text.startsWith('Good morning')) { throw new Error(`the text starts with what the row shows already: ${card.text.slice(0, 60)}`); }
        if (!card.corner || !card.hit || !card.status || card.wide) { throw new Error(`${colorScheme}: ${JSON.stringify(card)}`); }
      }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_poptavky WHERE idp = ${id || 0}`);
    }
  });

  await step('4.1.7: a missing required field of a long form lands below the header, at 390 and 1440 px', async () => {
    const ctx = await browser.newContext({ storageState: await context.storageState(), locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      for (const [width, height] of [[390, 844], [1440, 600]]) {
        await p.setViewportSize({ width, height });
        await p.goto(`${BASE}/admin.php?module=bookings&action=new`, { waitUntil: 'load' });
        await p.locator('form.formular [type="submit"]').last().click();
        await p.waitForTimeout(400);
        const [field, header] = await p.evaluate(() => [document.activeElement, document.elementFromPoint(5, 5).closest('header, .hlavicka, .loginprouzek') || document.querySelector('.hlavicka')]
          .map((el) => { const box = el.getBoundingClientRect(); return { name: el.name || el.className, top: box.top, bottom: box.bottom }; }));
        if (field.name !== 'sluzba') { throw new Error(`${width}: the focus is on ${field.name}`); }
        const bar = width === 390 ? header.bottom : 64;
        if (field.top < bar || field.bottom > height) { throw new Error(`${width}: the field is at ${field.top}–${field.bottom} px, the header ends at ${bar} px`); }
      }
    } finally {
      await ctx.close();
    }
  });
};
