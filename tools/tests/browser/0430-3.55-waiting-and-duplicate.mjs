// Kaleta browser steps 0430 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 3.55 – waiting for the customer: the reply form's "After sending" choice puts the
// enquiry in the Waiting for the customer tab with the chip and "Customer answered" on the enquiry, and that button sends it
// back to To do (A2, A5); "Duplicate as a new quote" opens a page with the customer preselected and makes a draft (B2). The
// changed screens at 1440 and 390 px in light and dark: no sideways scroll, axe. The browser site is installed in English.
export default async (t) => {
  const { BASE, SHOTS, sql, browser, context, page, watch, step, visit, axeViolations, SMTP_PORT, WEB_DIR, execFileSync } = t;

  // settings a step changes, put back exactly as they were (a missing row stays missing)
  const remember = (keys) => {
    const list = keys.map((k) => `'${k}'`).join(', ');
    const rows = sql(`SELECT promenna, hodnota FROM ka_nastaveni WHERE promenna IN (${list})`).split('\n').filter(Boolean).map((l) => l.split('\t'));
    return () => {
      sql(`DELETE FROM ka_nastaveni WHERE promenna IN (${list})`);
      for (const [k, v] of rows) { sql(`INSERT INTO ka_nastaveni (promenna, hodnota) VALUES ('${k}', '${(v || '').replace(/\\/g, '\\\\').replace(/'/g, "''")}')`); }
    };
  };
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $app->applyTimezone(); $db = $app->db(); ${code}`], { cwd: WEB_DIR, encoding: 'utf8' });
  // a screen at 1440 and 390 px in light and dark, in a context that lets axe in past the CSP: no sideways scroll, no violation
  const screens = async (url, label, prepare = async () => {}) => {
    const state = await context.storageState();
    const problems = [];
    for (const [scheme, width, height] of [['light', 1440, 900], ['dark', 1440, 900], ['light', 390, 844], ['dark', 390, 844]]) {
      const other = await browser.newContext({ viewport: { width, height }, locale: 'en-GB', colorScheme: scheme, storageState: state, bypassCSP: true, ...(width < 500 ? { isMobile: true, hasTouch: true } : {}) });
      const p2 = await other.newPage(); watch(p2);
      try {
        await p2.goto(BASE + url, { waitUntil: 'networkidle' });
        await prepare(p2);
        const wide = await p2.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        if (wide > 1) { problems.push(`${label}: ${wide} px of sideways scroll (${width}, ${scheme})`); }
        problems.push(...await axeViolations(p2, `${label} ${width} ${scheme}`));
        if (SHOTS) { await p2.screenshot({ path: `${SHOTS}/430-${label.replace(/[^a-z0-9]+/gi, '-')}-${width}-${scheme}.png`, fullPage: true }); }
      } finally {
        await other.close();
      }
    }
    if (problems.length) { throw new Error(problems.join('; ')); }
  };

  await step('3.55 A: the reply form\'s After sending → Waiting puts the enquiry in its tab with the chip; Customer answered sends it back to To do; 1440/390 px light/dark, axe', async () => {
    if (!SMTP_PORT || !WEB_DIR) { throw new Error('SMTP_PORT and WEB_DIR are not set (tools/test-browser.sh)'); }
    const back = remember(['mail_mode', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from']);
    sql(`REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('mail_mode', 'smtp'), ('smtp_host', '127.0.0.1'), ('smtp_port', '${Number(SMTP_PORT)}'), ('smtp_encryption', 'zadne'), ('smtp_user', ''), ('mail_from', 'web@browser.example')`);
    sql("DELETE FROM ka_poptavky WHERE email = 'wait355@example.com'");
    sql("INSERT INTO ka_poptavky (datum, formular, stranka, tema, email, data, stav) VALUES (NOW(), 'Enquiry B355', '/contact', 'Garden shed', 'wait355@example.com', '[[\"Name\",\"Petra Wait\"],[\"Message\",\"How long does delivery take?\"]]', 0)");
    const id = sql("SELECT MAX(idp) FROM ka_poptavky WHERE email = 'wait355@example.com'").trim();
    try {
      await page.setViewportSize({ width: 1440, height: 900 });
      await visit(`/admin.php?module=enquiries&action=detail&id=${id}`);
      const choice = page.locator('[data-reply-after]');
      if ((await choice.locator('input[name="after"]').count()) !== 3) { throw new Error('the reply form has no three-way After sending choice'); }
      if (!(await choice.locator('input[name="after"][value="resolved"]').isChecked())) { throw new Error('Resolved is not the default of After sending'); }
      if (!/does not read your mailbox/.test(await choice.innerText())) { throw new Error('the mailbox sentence is not under the choice'); }
      if ((await page.locator('[data-record-waiting]').count()) !== 0) { throw new Error('a new enquiry already shows the waiting chip'); }
      await screens(`/admin.php?module=enquiries&action=detail&id=${id}`, 'reply choice', async (p2) => { await p2.locator('#reply').scrollIntoViewIfNeeded(); });

      // the reply with Waiting (a confirmation, when the form asks for one, is accepted)
      const form = page.locator('form[data-reply-form]');
      await form.locator('textarea[name="text"]').fill('Hello Petra,\ndelivery takes two weeks – shall we book it?');
      await choice.locator('input[name="after"][value="waiting"]').check();
      const navigation = page.waitForNavigation();
      await form.locator('button[type="submit"]', { hasText: 'Send reply' }).click();
      const dialog = page.locator('dialog.potvrzeni[open]');
      if (await dialog.waitFor({ timeout: 1500 }).then(() => true, () => false)) { await dialog.locator('[data-ano]').click(); }
      await navigation;
      await page.locator('.hlaska-ok', { hasText: 'waits for the customer' }).waitFor();
      const stored = sql(`SELECT CONCAT_WS('|', stav, waiting_since IS NOT NULL) FROM ka_poptavky WHERE idp = ${id}`).trim();
      if (stored !== '1|1') { throw new Error(`after the waiting reply the enquiry is "${stored}" (state|waiting), 1|1 expected`); }
      const chip = page.locator('[data-record-waiting]');
      if (!(await chip.isVisible()) || !/waiting for the customer since today/.test(await chip.innerText())) { throw new Error('the enquiry shows no "waiting for the customer since today" chip'); }
      if (!(await page.locator('form[data-record-answered] button').isVisible())) { throw new Error('the enquiry offers no Customer answered'); }
      if (!(await page.locator('input[name="after"][value="waiting"]').isChecked())) { throw new Error('the reply form does not preselect Waiting on a waiting enquiry'); }
      await screens(`/admin.php?module=enquiries&action=detail&id=${id}`, 'waiting enquiry');

      // the Waiting for the customer tab: its count and the badge; To do no longer lists it
      await visit('/admin.php?module=enquiries&status=waiting');
      const tab = page.locator('[data-tab-waiting]');
      const count = sql("SELECT COUNT(*) FROM ka_poptavky WHERE stav < 2 AND waiting_since IS NOT NULL AND kategorie <> 'spam'").trim();
      if (!(await tab.innerText()).includes(`(${count})`)) { throw new Error(`the Waiting for the customer tab does not show (${count}): "${await tab.innerText()}"`); }
      const row = page.locator('tr', { has: page.locator(`a[href*="action=detail&id=${id}"]`) });
      if ((await row.locator('[data-enquiry-waiting]').count()) !== 1) { throw new Error('the waiting enquiry has no badge in the Waiting tab'); }
      await screens('/admin.php?module=enquiries&status=waiting', 'waiting tab');
      await visit('/admin.php?module=enquiries&status=otevrene');
      if ((await page.locator(`a[href*="action=detail&id=${id}"]`).count()) !== 0) { throw new Error('To do still lists the enquiry that waits for the customer'); }

      // Customer answered: back in To do, the chip gone, the enquiry still open
      await visit(`/admin.php?module=enquiries&action=detail&id=${id}`);
      await Promise.all([page.waitForNavigation(), page.locator('form[data-record-answered] button').click()]);
      await page.locator('.hlaska-ok', { hasText: 'back in To do' }).waitFor();
      if (sql(`SELECT CONCAT_WS('|', stav, waiting_since IS NULL) FROM ka_poptavky WHERE idp = ${id}`).trim() !== '1|1') { throw new Error('Customer answered did not end the waiting of the open enquiry'); }
      if ((await page.locator('[data-record-waiting]').count()) !== 0) { throw new Error('the chip stays after Customer answered'); }
      // Wait for the customer in More, by hand (answered from one's own mail program)
      await page.locator('[data-record-more] > summary').click();
      await Promise.all([page.waitForNavigation(), page.locator('form[data-record-wait] button').click()]);
      if (!(await page.locator('[data-record-waiting]').isVisible())) { throw new Error('Wait for the customer in More did not mark the enquiry'); }
      await visit('/admin.php?module=enquiries&status=otevrene');
      if ((await page.locator(`a[href*="action=detail&id=${id}"]`).count()) !== 0) { throw new Error('To do lists the enquiry marked by hand'); }
    } finally {
      await page.setViewportSize({ width: 1440, height: 900 });
      sql("DELETE FROM ka_posta WHERE komu = 'wait355@example.com'; DELETE FROM ka_poptavky WHERE email = 'wait355@example.com'");
      back();
    }
  });

  await step('3.55 B: Duplicate as a new quote in More opens the page with the customer preselected; Create draft makes a draft for that customer, the source unchanged; 1440/390 px light/dark, axe', async () => {
    const back = remember(['extensions']);
    const features = sql("SELECT IFNULL((SELECT hodnota FROM ka_nastaveni WHERE promenna = 'extensions'), '')").trim().split(',').filter(Boolean);
    for (const f of ['customers', 'quotes']) { if (!features.includes(f)) { features.push(f); } }
    sql(`REPLACE INTO ka_nastaveni (promenna, hodnota) VALUES ('extensions', '${features.join(',')}')`);
    sql("DELETE FROM ka_quote_lines WHERE quote_id IN (SELECT id FROM ka_quotes WHERE customer_email = 'dup355@example.com'); DELETE FROM ka_quotes WHERE customer_email = 'dup355@example.com'; DELETE FROM ka_contacts WHERE email = 'dup355@example.com'");
    const [contact, source] = php(`$now = date("Y-m-d H:i:s");
      $c = $db->insert("contacts", ["email" => "dup355@example.com", "email_norm" => "dup355@example.com", "name" => "Dana Dup355", "source" => "manual", "created_at" => $now, "updated_at" => $now]);
      $u = (int) $db->value("SELECT idu FROM {uzivatele} WHERE user = 'admin'");
      $q = Kaleta\\Core\\Quotes::save($app, null, ["contact_id" => $c, "title" => "Sheds B355", "customer" => ["name" => "Dana Dup355", "email" => "dup355@example.com"],
        "lines" => [["name" => "Garden shed B355", "quantity" => "1", "unit" => "pc", "unit_price" => "2000", "vat_rate" => "21"]]], $u)["id"];
      echo $c, " ", $q;`).trim().split(' ').map(Number);
    try {
      if (!contact || !source) { throw new Error(`no contact (${contact}) or source quote (${source}) to work with`); }
      const before = sql(`SELECT CONCAT_WS('|', status, IFNULL(number, '-'), updated_at, total_net) FROM ka_quotes WHERE id = ${source}`).trim();
      await page.setViewportSize({ width: 1440, height: 900 });
      await visit(`/admin.php?module=quotes&action=detail&id=${source}`);
      const more = page.locator('details', { has: page.locator('[data-quote-duplicate]') }).first();
      if (!(await more.evaluate((d) => d.open))) { await more.locator('> summary').click(); }
      await Promise.all([page.waitForNavigation(), page.locator('[data-quote-duplicate]').click()]);
      if (!page.url().includes('action=duplicate')) { throw new Error(`Duplicate as a new quote opened ${page.url()}`); }
      if (!(await page.locator('[data-quote-duplicate-source]').innerText()).includes('Dana Dup355')) { throw new Error('the duplicate page does not name the source\'s customer'); }
      if (await page.locator('select[name="contact_id"]').inputValue() !== String(contact)) { throw new Error('the duplicate page does not preselect the source\'s customer'); }
      if (!/priced from the chosen customer’s price list/.test(await page.locator('form[data-quote-duplicate-form]').innerText())) { throw new Error('the page does not say where the prices come from'); }
      await screens(`/admin.php?module=quotes&action=duplicate&id=${source}`, 'duplicate page');

      const last = Number(sql('SELECT IFNULL(MAX(id), 0) FROM ka_quotes').trim());
      await Promise.all([page.waitForNavigation(), page.locator('[data-quote-duplicate-create]').click()]);
      const copy = Number(sql(`SELECT IFNULL(MAX(id), 0) FROM ka_quotes WHERE id > ${last} AND customer_email = 'dup355@example.com'`).trim());
      if (!copy) { throw new Error(`Create draft made no copy: ${(await page.locator('.hlaska').allInnerTexts()).join(' / ')}`); }
      if (!page.url().includes('action=edit') || !page.url().includes(`id=${copy}`)) { throw new Error(`Create draft did not open the new draft in the editor (${page.url()})`); }
      if (!(await page.locator('.hlaska-ok', { hasText: 'A new draft made as a copy of' }).first().isVisible())) { throw new Error('the editor shows no "A new draft made as a copy of" message'); }
      const made = sql(`SELECT CONCAT_WS('|', status, IFNULL(number, '-'), contact_id, IFNULL(revision_of, '-'), title) FROM ka_quotes WHERE id = ${copy}`).trim();
      if (made !== `draft|-|${contact}|-|Sheds B355`) { throw new Error(`the copy is "${made}", draft|-|${contact}|-|Sheds B355 expected`); }
      if (sql(`SELECT CONCAT_WS('|', status, IFNULL(number, '-'), updated_at, total_net) FROM ka_quotes WHERE id = ${source}`).trim() !== before) { throw new Error('duplicating changed the source quote'); }
      await visit(`/admin.php?module=quotes&action=detail&id=${copy}`);
      if ((await page.getByText('Made as a copy of').count()) < 1) { throw new Error('the copy\'s history does not say "Made as a copy of"'); }
    } finally {
      await page.setViewportSize({ width: 1440, height: 900 });
      sql("DELETE FROM ka_quote_lines WHERE quote_id IN (SELECT id FROM ka_quotes WHERE customer_email = 'dup355@example.com'); DELETE FROM ka_quotes WHERE customer_email = 'dup355@example.com'; DELETE FROM ka_contacts WHERE email = 'dup355@example.com'");
      back();
    }
  });
};
