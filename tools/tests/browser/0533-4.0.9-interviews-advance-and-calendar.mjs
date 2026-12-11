// Kaleta browser steps 0533 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.9 – interviews: the calendar entry shows where and offers Change, a past interview
// offers Move to Interview; light, dark and a phone, no sideways scroll, axe on both screens.
export default async (t) => {
  const { BASE, SHOTS, sql, browser, context, page, step, visit, AXE, WCAG } = t;

  await step('4.0.9 interviews: the calendar shows the place and Change, a past interview offers Move to Interview – 1440 and 390 px, light/dark, axe', async () => {
    const extensions = sql("SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'").trim();
    const ahead = new Date(Date.now() + 9 * 86400000).toISOString().slice(0, 10);
    const past = new Date(Date.now() - 2 * 86400000).toISOString().slice(0, 10);
    sql(`REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '${extensions === '' ? 'novinky,poptavky,customers,pipeline,statistika,presmerovani,claude' : extensions},applications');
    INSERT INTO ka_applications (received_at, job_title, form, name, email, data, status, status_at, last_activity_at)
    VALUES (NOW(), 'Forklift Operator B409', 'Job application', 'Maximilian Featherstonehaugh-Abernathy', 'max-b409@example.com', '[]', 'invited', NOW(), NOW())`);
    const id = sql("SELECT MAX(id) FROM ka_applications WHERE email = 'max-b409@example.com'").trim();
    const admin = sql("SELECT MIN(idu) FROM ka_uzivatele WHERE user = 'admin'").trim();
    for (const [day, place, video] of [[past, 'Head office, meeting room 3, second floor', ''], [ahead, '', 'https://meet.example.com/b409']]) {
      sql(`INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, video_url, uid, created_at, updated_at)
        VALUES (${id}, '${day} 10:00:00', '${day} 11:00:00', '${place}', '${video}', LEFT(SHA2(CONCAT('b409', RAND()), 256), 32), NOW(), NOW());
        INSERT INTO ka_interview_people (interview_id, user_id) VALUES (LAST_INSERT_ID(), ${admin})`);
    }
    const detail = `/admin.php?module=applications&action=detail&id=${id}`;
    const week = `/admin.php?module=applications&action=interviews&date=${ahead}`;
    try {
      // the round ahead holds the button back; cancelled, the past one offers it
      await visit(detail);
      if (await page.locator('[data-interview-advance]').count()) { throw new Error('Move to Interview is offered while another round is ahead'); }
      sql(`UPDATE ka_interviews SET status = 'cancelled', sequence = sequence + 1 WHERE application_id = ${id} AND starts_at > NOW()`);
      sql(`INSERT INTO ka_interviews (application_id, starts_at, ends_at, place, video_url, uid, created_at, updated_at)
        VALUES (${id}, '${ahead} 14:00:00', '${ahead} 15:00:00', 'Warehouse gate B', '', LEFT(SHA2(CONCAT('b409', RAND()), 256), 32), NOW(), NOW());
        UPDATE ka_applications SET status = 'invited' WHERE id = ${id}`);
      for (const scheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: scheme });
        for (const [width, height] of [[1440, 900], [390, 844]]) {
          await page.setViewportSize({ width, height });
          await visit(week);
          const entry = page.locator('li[data-interview]').first();
          if (!(await entry.locator('[data-interview-where]').isVisible())) { throw new Error(`calendar at ${width} px (${scheme}): the place is not visible`); }
          if (!(await entry.locator('[data-interview-change]').isVisible())) { throw new Error(`calendar at ${width} px (${scheme}): Change is not visible`); }
          if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) { throw new Error(`the calendar scrolls sideways at ${width} px (${scheme})`); }
          if (SHOTS) { await page.screenshot({ path: `${SHOTS}/interviews-409-week-${width}-${scheme}.png`, fullPage: true }); }
        }
      }
      sql(`DELETE FROM ka_interviews WHERE application_id = ${id} AND starts_at > NOW()`);
      for (const scheme of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: scheme });
        for (const [width, height] of [[1440, 900], [390, 844]]) {
          await page.setViewportSize({ width, height });
          await visit(detail);
          if (!(await page.locator('[data-interview-advance] button').isVisible())) { throw new Error(`detail at ${width} px (${scheme}): Move to Interview is not visible`); }
          if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) { throw new Error(`the application scrolls sideways at ${width} px (${scheme})`); }
          if (SHOTS) { await page.screenshot({ path: `${SHOTS}/interviews-409-advance-${width}-${scheme}.png`, fullPage: true }); }
        }
      }
      const axeContext = await browser.newContext({ storageState: await context.storageState(), bypassCSP: true, viewport: { width: 1440, height: 900 } });
      try {
        const axePage = await axeContext.newPage();
        for (const url of [detail, `/admin.php?module=applications&action=interviews&date=${past}`]) {
          await axePage.goto(BASE + url, { waitUntil: 'networkidle' });
          await axePage.addScriptTag({ path: AXE });
          const found = await axePage.evaluate((tags) => window.axe.run({ include: [['main']] }, { runOnly: { type: 'tag', values: tags }, resultTypes: ['violations'] }), WCAG);
          if (found.violations.length) { throw new Error(`axe ${url}: ` + found.violations.map((v) => `${v.id} ${v.nodes[0].target.join(' ')}`).join(', ')); }
        }
      } finally {
        await axeContext.close();
      }
      await page.emulateMedia({ colorScheme: 'light' });
      await page.setViewportSize({ width: 1440, height: 900 });
      await visit(detail);
      await Promise.all([page.waitForNavigation(), page.locator('[data-interview-advance] button').click()]);
      if (sql(`SELECT status FROM ka_applications WHERE id = ${id}`).trim() !== 'interview') { throw new Error('Move to Interview did not set the status Interview'); }
      if (await page.locator('[data-interview-advance]').count()) { throw new Error('Move to Interview is still offered after the click'); }
    } finally {
      await page.emulateMedia({ colorScheme: 'light' });
      await page.setViewportSize({ width: 1440, height: 900 });
      sql(`DELETE FROM ka_applications WHERE email = 'max-b409@example.com';
      REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '${extensions}'); DELETE FROM ka_nastaveni WHERE promenna = 'extensions' AND hodnota = ''`);
    }
  });
};
