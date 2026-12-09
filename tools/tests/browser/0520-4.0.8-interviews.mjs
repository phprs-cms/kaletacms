// Kaleta browser steps 0520 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.8 – interviews of job applications: plan one from the application, send the
// invitation through the confirmation, see it in the calendar (week and month) and on the board; light, dark and a phone,
// no sideways scroll, axe on every screen.
export default async (t) => {
  const { BASE, SHOTS, sql, browser, context, page, step, visit, AXE, WCAG, SMTP_DIR, SMTP_PORT, latestMail } = t;

  await step('4.0.8 interviews: plan from the application, send the invitation, the calendar and the board – 1440, 768 and 390 px, light/dark, axe', async () => {
    if (!SMTP_DIR || !SMTP_PORT) { throw new Error('SMTP_DIR and SMTP_PORT are not set (tools/test-browser.sh)'); }
    const extensions = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'").trim();
    const day = new Date(Date.now() + 9 * 86400000).toISOString().slice(0, 10); // nine days ahead: never past, never the clocks' night
    sql(`DROP TABLE IF EXISTS ka_b408_set; CREATE TABLE ka_b408_set AS SELECT * FROM ka_nastaveni WHERE promenna IN ('mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from');
    REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '${extensions === '' ? 'novinky,poptavky,customers,pipeline,statistika,presmerovani,claude' : extensions},applications'),
      ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '${Number(SMTP_PORT)}'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@browser.example');
    INSERT INTO ka_applications (received_at, job_title, form, name, email, data, status, status_at, last_activity_at)
    VALUES (NOW(), 'Warehouse Shift Coordinator B408', 'Job application', 'Alexandra Konstantinopoulou-Whitfield', 'alexandra-b408@example.com', '[]', 'reviewed', NOW(), NOW())`);
    const id = sql("SELECT MAX(id) FROM ka_applications WHERE email = 'alexandra-b408@example.com'").trim();
    const screens = { detail: `/admin.php?module=applications&action=detail&id=${id}`, week: `/admin.php?module=applications&action=interviews&date=${day}`,
      month: `/admin.php?module=applications&action=interviews&view=month&date=${day}`, board: '/admin.php?module=applications&action=board&job=none' };
    try {
      // plan from the record bar: one tap, the native pickers, Save – then the e-mail, sent after the confirmation
      await visit(screens.detail);
      await Promise.all([page.waitForNavigation(), page.locator('[data-record-interview]').click()]);
      await page.fill('#pohovor-den', day);
      await page.fill('#pohovor-cas', '10:00');
      await page.fill('#pohovor-misto', 'Meeting room 2'); // this site has no address in Business details to start from
      await Promise.all([page.waitForNavigation(), page.locator('[data-interview-form] button[type="submit"]').click()]);
      if (!(await page.locator('[data-interview-mail="invitation"]').count())) { throw new Error(`saving did not lead to the invitation: ${page.url()}`); }
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await page.setViewportSize({ width, height });
        await page.reload({ waitUntil: 'networkidle' });
        if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) { throw new Error(`the e-mail screen scrolls sideways at ${width} px`); }
      }
      await page.setViewportSize({ width: 1440, height: 900 });
      if (SHOTS) { await page.screenshot({ path: `${SHOTS}/interviews-408-mail-1440-light.png`, fullPage: true }); }
      const mailUrl = page.url();
      await page.locator('[data-interview-send] button[type="submit"]').click();
      const dialog = page.locator('dialog.potvrzeni[open]');
      await dialog.waitFor();
      if (!(await dialog.textContent() || '').includes('alexandra-b408@example.com')) { throw new Error('the confirmation does not name the recipient'); }
      await Promise.all([page.waitForNavigation(), dialog.locator('[data-ano]').click()]);
      if (!(latestMail('alexandra-b408@example.com') || '').includes('interview.ics')) { throw new Error('the invitation with interview.ics did not reach the mail sink'); }
      if (sql(`SELECT status FROM ka_applications WHERE id = ${id}`).trim() !== 'invited') { throw new Error('the application is not Invited to interview after sending'); }
      if (!(await page.locator('[data-interview-state="planned"]').count())) { throw new Error('the panel does not show the planned interview'); }
      await page.goto(mailUrl, { waitUntil: 'networkidle' }); // a full address – visit() takes a path
      if (!page.url().includes(`action=detail&id=${id}`)) { throw new Error('the e-mail screen opens again after the invitation went'); }

      // every screen: light and dark, laptop, tablet and phone – no sideways scroll, the interview visible
      for (const scheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: scheme });
        for (const [width, height] of [[1440, 900], [768, 1024], [390, 844]]) {
          await page.setViewportSize({ width, height });
          for (const [name, url] of Object.entries(screens)) {
            await visit(url);
            const shown = await page.locator(name === 'board' ? '[data-board-interview]' : name === 'detail' ? '[data-interview]' : 'li[data-interview]').first().isVisible();
            if (!shown) { throw new Error(`${name} at ${width} px (${scheme}): the interview is not visible`); }
            if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) { throw new Error(`${name} scrolls sideways at ${width} px (${scheme})`); }
            if (SHOTS) { await page.screenshot({ path: `${SHOTS}/interviews-408-${name}-${width}-${scheme}.png`, fullPage: true }); }
          }
        }
      }
      // the tab Interviews is reachable in one tap from the list, also on a phone
      await page.setViewportSize({ width: 390, height: 844 });
      await visit('/admin.php?module=applications');
      const tab = page.locator('[data-applications-admin-tabs] a[href*="action=interviews"]');
      await tab.scrollIntoViewIfNeeded();
      if (!(await tab.isVisible())) { throw new Error('the tab Interviews is not visible on a phone'); }
      await Promise.all([page.waitForNavigation(), tab.click()]);
      if (!(await page.locator('[data-interviews-calendar]').count())) { throw new Error('the tab Interviews does not open the calendar'); }

      const axeContext = await browser.newContext({ storageState: await context.storageState(), bypassCSP: true, viewport: { width: 1440, height: 900 } });
      try {
        const axePage = await axeContext.newPage();
        const interview = sql(`SELECT id FROM ka_interviews WHERE application_id = ${id}`).trim();
        for (const url of [...Object.values(screens), `/admin.php?module=applications&action=interview&id=${interview}`]) {
          await axePage.goto(BASE + url, { waitUntil: 'networkidle' });
          await axePage.addScriptTag({ path: AXE });
          const found = await axePage.evaluate((tags) => window.axe.run({ include: [['main']] }, { runOnly: { type: 'tag', values: tags }, resultTypes: ['violations'] }), WCAG);
          if (found.violations.length) { throw new Error(`axe ${url}: ` + found.violations.map((v) => `${v.id} ${v.nodes[0].target.join(' ')}`).join(', ')); }
        }
      } finally {
        await axeContext.close();
      }
    } finally {
      await page.emulateMedia({ colorScheme: 'light' });
      await page.setViewportSize({ width: 1440, height: 900 });
      sql(`DELETE FROM ka_applications WHERE email = 'alexandra-b408@example.com'; DELETE FROM ka_nastaveni WHERE promenna IN ('mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from');
      INSERT INTO ka_nastaveni SELECT * FROM ka_b408_set; DROP TABLE ka_b408_set;
      REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '${extensions}'); DELETE FROM ka_nastaveni WHERE promenna = 'extensions' AND hodnota = ''`);
    }
  });
};
