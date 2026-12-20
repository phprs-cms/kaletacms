// Kaleta browser steps 7081 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.7 – a reply or a note being written stays when another form of the record reloads
// the page (data-keep-text, image/admin.js), goes when it is sent or left on purpose, and no storage keeps it after the sign-out.
export default async (t) => {
  const { BASE, PASSWORD, browser, watch, sql, step } = t;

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
      await p.locator('#nova-poznamka').pressSequentially('Half a note');
      await go(() => p.locator('form[action*="action=triage"] [type="submit"]').first().click());
      await is('#nova-poznamka', 'Half a note', 'after the handling was saved');
      await go(() => p.locator('[data-record-status] button').click());
      await open();
      await is('#nova-poznamka', 'Half a note', 'after the enquiry was resolved');
      if (asked) { throw new Error('the browser asked although the text is kept'); }
      await p.locator('[data-record-bar] > a').click();
      await go(() => p.locator('dialog[data-unsaved-dialog][open] [data-unsaved-leave]').click());
      await open();
      await is('#nova-poznamka', '', 'after leaving without saving');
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
};
