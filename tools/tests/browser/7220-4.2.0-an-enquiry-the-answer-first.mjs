// Kaleta browser steps 7220 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.2.0, an enquiry – the answer first: the first message is shown once, the reply box
// is near the top on a phone with its options folded into a line that says what will happen, on a wide screen the options are
// in view without a click, sending with the options closed keeps their defaults; the note is folded below and its @mention
// list works; the Edit form in the side panel of a deal keeps its fields at full width.
export default async (t) => {
  const { BASE, PASSWORD, browser, watch, sql, step, SHOTS } = t;
  const keys = "'mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from'";

  await step('4.2.0: an enquiry with its first message only – once, the reply first, options folded on a phone and in view on a wide screen', async () => {
    const had = sql(`SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN (${keys})`).split('\n').filter(Boolean).map((l) => l.split('\t'));
    sql(`REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '9'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web7220@example.com')`);
    const id = sql(`INSERT INTO ka_poptavky (datum, formular, stranka, email, data, stav) VALUES (NOW(), 'B7220', '/', 'b7220@example.com', '[["Name","Jane B7220"],["Message","Could you quote for an oak staircase B7220?"]]', 1); SELECT LAST_INSERT_ID();`).trim();
    const deal = sql(`INSERT INTO ka_deals (title, stage, created_at, updated_at) VALUES ('Deal B7220', 'new', NOW(), NOW()); SELECT LAST_INSERT_ID();`).trim();
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-GB' });
    const p = await ctx.newPage();
    watch(p);
    try {
      await p.goto(`${BASE}/admin.php`);
      await p.fill('input[name="user"]', 'admin');
      await p.fill('input[name="password"]', PASSWORD);
      await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.keyboard.press('Enter')]);
      await p.goto(`${BASE}/admin.php?module=enquiries&action=detail&id=${id}`);
      const once = await p.locator('.zaznam-hlavni').evaluate((el) => el.textContent.split('Could you quote for an oak staircase B7220?').length - 1);
      const top = await p.locator('#odpoved-text').evaluate((el) => el.getBoundingClientRect().top + window.scrollY);
      const sideways = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      const folded = await p.locator('[data-reply-options]').evaluate((el) => el.open);
      const line = await p.locator('[data-reply-summary]').textContent();
      if (once !== 2) { throw new Error(`the message is in the main column ${once} times (the fields and the subject line only)`); }
      if (top > 900) { throw new Error(`the reply box starts ${Math.round(top)} px from the top on a phone`); }
      if (sideways > 0) { throw new Error(`${sideways} px of sideways scroll at 390 px`); }
      if (folded || !/Re: Could you quote/.test(line) || !/Resolved/.test(line)) { throw new Error(`the options are not folded into the line: ${folded} "${line}"`); }
      if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7220-enquiry-390.png`, fullPage: true }); }
      // the subject changed in the folded options shows in the line; a choice of After sending too
      await p.locator('[data-reply-options] > summary').click();
      await p.fill('input[name="subject"]', 'Re: Staircase B7220');
      await p.locator('input[name="after"][value="open"]').check();
      const changed = await p.locator('[data-reply-summary]').textContent();
      if (!/Re: Staircase B7220/.test(changed) || !/Still open/.test(changed)) { throw new Error(`the line does not follow the options: "${changed}"`); }
      // the note: folded, opens with a click, the @mention list works in it
      if (await p.locator('#nova-poznamka').isVisible()) { throw new Error('the note is open before it is asked for'); }
      await p.locator('summary', { hasText: 'Add an internal note' }).click();
      const people = JSON.parse(await p.locator('#nova-poznamka').getAttribute('data-mentions') || '[]');
      if (people.length) {
        await p.locator('#nova-poznamka').pressSequentially('@' + people[0].user.slice(0, 2));
        await p.locator('.zminky-navrhy [role="option"]').first().waitFor({ timeout: 3000 }).catch(() => { throw new Error('the @mention list does not open in the folded note'); });
        await p.locator('#nova-poznamka').fill('');
      }
      // a wide screen: subject, attachments and After sending in view without a click
      await p.setViewportSize({ width: 1440, height: 900 });
      await p.goto(`${BASE}/admin.php?module=enquiries&action=detail&id=${id}`);
      const shown = await p.evaluate(() => ['input[name="subject"]', 'input[name="after"]'].every((s) => document.querySelector(s).checkVisibility()));
      if (!shown) { throw new Error('the reply options are hidden at 1440 px'); }
      if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7220-enquiry-1440.png`, fullPage: true }); }
      // the deal's Edit form in the side panel: the fields keep their width
      await p.goto(`${BASE}/admin.php?module=pipeline&action=detail&id=${deal}`);
      await p.locator('.zaznam-bok details summary', { hasText: 'Edit' }).first().click();
      const width = await p.locator('.zakaznik-upravit input[name="title"]').first().evaluate((el) => el.getBoundingClientRect().width);
      if (width < 200) { throw new Error(`the deal name field in the side panel is ${Math.round(width)} px wide`); }
    } finally {
      await ctx.close();
      sql(`DELETE FROM ka_poptavky WHERE idp = ${Number(id)}; DELETE FROM ka_deals WHERE id = ${Number(deal)}; DELETE FROM ka_nastaveni WHERE promenna IN (${keys})`);
      for (const [k, v] of had) { sql(`INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('${k}', '${(v || '').replace(/'/g, "''")}')`); }
    }
  });
};
