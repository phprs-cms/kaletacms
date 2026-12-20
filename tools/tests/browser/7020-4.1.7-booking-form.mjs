// Kaleta browser steps 7020 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.1.7: the booking form with two services, none preselected – what a visitor does with
// the keyboard, and what stays in the form when the server refuses the booking.
export default async (t) => {
  const { BASE, browser, sql, watch, step, SHOTS, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code} Kaleta\\Core\\PageCache::clear();`], { cwd: WEB_DIR, encoding: 'utf8' });
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  const bookings = () => parseInt(sql('SELECT COUNT(*) FROM ka_bookings WHERE staff_id = 7020'), 10);
  const cleanUp = () => {
    sql(`DELETE FROM ka_bookings WHERE staff_id = 7020; DELETE FROM ka_booking_hours WHERE staff_id = 7020; DELETE FROM ka_booking_staff_services WHERE staff_id = 7020;
      DELETE FROM ka_booking_staff WHERE id = 7020; DELETE FROM ka_booking_services WHERE id IN (7020, 7021); DELETE FROM ka_stranky WHERE seo_link = 'b7020-booking';
      DELETE FROM ka_kontrola_ip WHERE typ = 'rezervace'`); // the bookings an earlier step counted for this address
    php('');
  };
  cleanUp();
  sql(`INSERT INTO ka_booking_services (id, name, duration_min) VALUES (7020, 'First visit', 60), (7021, 'Check-up', 30);
    INSERT INTO ka_booking_staff (id, name) VALUES (7020, 'Keyboard Staff'); INSERT INTO ka_booking_staff_services VALUES (7020, 7020), (7020, 7021);
    INSERT INTO ka_booking_hours (staff_id, weekday, time_from, time_to) VALUES ${[1, 2, 3, 4, 5, 6, 7].map((d) => `(7020,${d},'09:00','17:00')`).join(',')}`);
  php(`$build = Kaleta\\Builder\\Build::sanitize(["v" => 1, "deti" => [Kaleta\\Builder\\Build::fresh("sekce", [], [["id" => "b7020r"] + Kaleta\\Builder\\Build::fresh("rezervace", ["osoba" => 7020])])]])[0];
    $db->insert("stranky", ["seo_link" => "b7020-booking", "titulek" => "Book", "text" => "", "v_menu" => 0, "zobrazit" => 1, "stavba" => Kaleta\\Builder\\Build::toJson($build)]);`);

  // a visitor on the page, the cookie bar answered; options of the context (JavaScript off) on request
  const visitor = async (options, fn) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'en-GB', ...options });
    const p = await ctx.newPage(); watch(p);
    try {
      await p.goto(`${BASE}/b7020-booking`, { waitUntil: 'networkidle' });
      if (await p.locator('#cookies-lista:not([hidden]) [data-cookies="nic"]').count()) { await p.locator('#cookies-lista [data-cookies="nic"]').click(); }
      await fn(p);
      await p.waitForTimeout(800); // a page transition still running would be cut off by closing the window
    } finally { await ctx.close(); }
  };
  // the service, the first free day of next month (never the rest of today) and its first time
  const pickTime = async (p) => {
    await p.locator('input[name="service"][value="7020"]').check();
    await p.locator('.ka-rezervace-mesic button[aria-label="Next month"]').click();
    const next = new Date(); next.setDate(1); next.setMonth(next.getMonth() + 1);
    const month = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`;
    await p.locator(`.ka-rezervace-dny button[data-den^="${month}"]:not(:disabled)`).first().click();
    await p.locator('.ka-rezervace-casy button').first().click();
  };
  const fillContact = async (p) => {
    await p.locator('input[name="jmeno"]').fill('Jan Novak');
    await p.locator('input[name="telefon"]').fill('+420777123456');
    await p.locator('textarea[name="poznamka"]').fill('A private note');
    await p.locator('input[name="souhlas"]').check();
    await p.locator('input[name="email"]').fill('jan@example.com');
  };

  try {
    await step('4.1.7 Booking with two services: Enter in the e-mail field books the appointment and nothing of the visitor is in the address', async () => {
      await visitor({}, async (p) => {
        const addresses = [];
        p.on('request', (r) => { if (r.isNavigationRequest()) { addresses.push(`${r.method()} ${r.url()}`); } });
        await pickTime(p);
        await fillContact(p);
        await p.waitForTimeout(4500); // the bot protection wants a few seconds between loading and sending
        await p.locator('input[name="email"]').press('Enter');
        await p.locator('.ka-rezervace-hotovo').waitFor({ timeout: 10000 }).catch(() => { throw new Error(`nothing was booked: ${addresses.join(', ')}`); });
        must(addresses[0] === `POST ${BASE}/_booking`, `the form went out as ${addresses[0]}`);
        must(!addresses.some((a) => /jan|777123456|private/i.test(a)), `the visitor's data are in an address: ${addresses.join(', ')}`);
        must(bookings() === 1, `${bookings()} bookings were saved`);
      });
      sql('DELETE FROM ka_bookings WHERE staff_id = 7020');
    });

    await step('4.1.7 Booking without JavaScript: the details can be filled in only once a service is chosen, so "Show free times" cannot send them in the address', async () => {
      await visitor({ javaScriptEnabled: false }, async (p) => {
        must(await p.locator('input[name="jmeno"]').isDisabled(), 'the name can be filled in before the free times are shown');
        await p.locator('input[name="service"][value="7021"]').check();
        await p.locator('[data-bez-skriptu] button').click();
        await p.locator('select[name="slot"] option').nth(1).waitFor({ state: 'attached' });
        must(/service=7021/.test(p.url()) && !/jmeno|email|poznamka/.test(p.url()), `the address is ${p.url()}`);
        must(await p.locator('input[name="jmeno"]').isEnabled(), 'the details stay closed although the free times are shown');
      });
    });

    await step('4.1.7 Booking refused because the time was just taken: the service and the details are back, the consent is not, and the calendar is drawn at once', async () => {
      await visitor({}, async (p) => {
        const kept = () => p.evaluate(() => sessionStorage.getItem('ka-formular-rezervace-b7020r'));
        await p.locator('input[name="service"][value="7020"]').check();
        await fillContact(p);
        await p.locator('input[name="email"]').press('Enter'); // no time chosen yet: nothing is sent and nothing kept
        must(await kept() === null && new URL(p.url()).search === '', 'the form without a time was kept or sent');
        await pickTime(p);
        const slot = await p.locator('select[name="slot"]').inputValue();
        sql(`INSERT INTO ka_bookings (service_id, staff_id, starts_at, ends_at, name, email, token_hash, status, created_at)
          VALUES (7020, 7020, '${slot}:00', DATE_ADD('${slot}:00', INTERVAL 1 HOUR), 'Faster', 'faster@example.com', 'b7020-faster', 'confirmed', NOW())`);
        await Promise.all([p.waitForURL(/result=obsazeno/, { timeout: 15000 }), p.locator('form[data-rezervace] button[type="submit"]').click()]);
        await p.locator('.ka-rezervace-mesic').waitFor({ timeout: 5000 }).catch(() => { throw new Error('the calendar of the kept service is not drawn'); });
        const values = await p.evaluate(() => ['jmeno', 'email', 'telefon', 'poznamka'].map((n) => document.querySelector(`form[data-rezervace] [name="${n}"]`).value)
          .concat([(document.querySelector('[name="service"]:checked') || {}).value, document.querySelector('[name="souhlas"]').checked]));
        must(JSON.stringify(values) === JSON.stringify(['Jan Novak', 'jan@example.com', '+420777123456', 'A private note', '7020', false]), `after the refusal the form has ${JSON.stringify(values)}`);
        await p.waitForFunction(() => document.activeElement.matches('.ka-rezervace-chyba'), null, { timeout: 5000 }).catch(() => { throw new Error('the focus is not at the message about the taken time'); });
        must(!/slot|souhlas/.test(await kept()), `the kept values have the time or the consent: ${await kept()}`);
        if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7020-booking-taken.png`, fullPage: true }); }
        await pickTime(p);
        await p.locator('input[name="souhlas"]').check();
        await p.locator('form[data-rezervace] button[type="submit"]').click();
        await p.locator('.ka-rezervace-hotovo').waitFor({ timeout: 15000 });
        must(await kept() === null, 'the details stay in the browser after the booking');
      });
    });

    await step('4.1.7 Booking calendar with a keyboard and a screen reader: the arrow keeps the focus, the number of free times and the chosen time are announced', async () => {
      await visitor({}, async (p) => {
        const focus = () => p.evaluate(() => document.activeElement.getAttribute('aria-label') || document.activeElement.tagName);
        const title = () => p.locator('.ka-rezervace-mesic span').textContent();
        const said = () => p.evaluate(() => [...document.querySelectorAll('form[data-rezervace] [role="status"]')].map((el) => el.textContent).join('|'));
        const press = async (arrow) => {
          const before = await title();
          await p.locator(`.ka-rezervace-mesic button[aria-label="${arrow}"]`).focus();
          await p.keyboard.press('Enter');
          await p.waitForFunction((b) => { const el = document.querySelector('.ka-rezervace-mesic span'); return el && el.textContent !== b; }, before, { timeout: 5000 });
        };
        await p.locator('input[name="service"][value="7020"]').check();
        await p.locator('.ka-rezervace-mesic').waitFor();
        must(await focus() === 'INPUT', `the calendar took the focus from the service: ${await focus()}`);
        await press('Next month');
        must(await focus() === 'Next month', `after the arrow the focus is at ${await focus()}`);
        await press('Previous month');
        must(await focus() === 'Next month', `the arrow back is switched off in this month, the focus is at ${await focus()}`);
        await press('Next month');
        await p.locator('.ka-rezervace-dny button:not(:disabled)').nth(3).press('Enter');
        await p.locator('.ka-rezervace-casy button').first().waitFor();
        const count = await p.locator('.ka-rezervace-casy button').count();
        must(await said() === `Free times: ${count}`, `the number of times is not announced: "${await said()}", ${count} times`);
        await p.locator('.ka-rezervace-casy button').first().press('Enter');
        must(/^Chosen time: .+\d$/.test(await said()) && await said() === await p.locator('[data-vybrano]').textContent(), `the chosen time is not announced: "${await said()}"`);
      });
    });
  } finally { cleanUp(); }
};
