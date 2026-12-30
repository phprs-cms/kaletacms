// Kaleta browser steps 7770 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.7.0 – a new page from a phone: a ready-made layout goes on to its texts, a photo is
// chosen, shown and published, the sample texts that went out are named; on a computer a new page starts as before.
export default async (t) => {
  const { BASE, sql, browser, context, watch, step, axeViolations, execFileSync, SHOTS, WEB_DIR } = t;
  const dir = WEB_DIR;
  const fold = `${dir}/storage/s7770`; execFileSync('mkdir', ['-p', fold]);
  execFileSync('php', ['-r', `foreach (["garden" => [92, 142, 88], "workshop" => [176, 120, 72]] as $n => $c) { $i = imagecreatetruecolor(3000, 2000);
    for ($y = 0; $y < 2000; $y++) { $k = $y / 2000; imageline($i, 0, $y, 3000, $y, imagecolorallocate($i, (int) ($c[0] * (1.4 - $k)), (int) min(255, $c[1] * (1.4 - $k)), (int) min(255, $c[2] * (1.6 - $k)))); }
    imagefilledellipse($i, 2300, 480, 420, 420, imagecolorallocate($i, 250, 236, 180)); imagejpeg($i, $argv[1] . "/$n.jpg", 92); }`, '--', fold]);
  const shot = async (p, name) => { if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7770-${name}.png`, fullPage: true }); } };
  const open = async (options) => { const c = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-GB', storageState: await context.storageState(), bypassCSP: true, ...options }); const p = await c.newPage(); watch(p); return [c, p]; };
  const clean = () => sql("DELETE FROM ka_stavba_revize WHERE ids IN (SELECT ids FROM ka_stranky WHERE titulek LIKE '%B7770%'); DELETE FROM ka_stranky WHERE titulek LIKE '%B7770%'; DELETE FROM ka_protokol WHERE popis LIKE '%B7770%'");
  const fits = async (p, what) => { const wide = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth); if (wide > 0) { throw new Error(`${what} scrolls sideways by ${wide} px`); } };

  await step('4.7.0 a new page on a phone: a text page is preselected, a layout says and does what follows – its texts and photos in a form; a photo is previewed, saved and published, the sample texts left are linked', async () => {
    const [phone, p] = await open({ isMobile: true, hasTouch: true });
    try {
      await p.goto(`${BASE}/admin.php?module=pages&action=new`, { waitUntil: 'networkidle' });
      if (!await p.locator('#start-text').isChecked()) { throw new Error('the text page is not preselected'); }
      if (!await p.getByRole('button', { name: 'Save', exact: true }).isVisible()) { throw new Error('the text page has no Save'); }
      await shot(p, 'new-page-390-light');
      await p.locator('#start-builder').check();
      const create = p.locator('.nova-jen-stavitel button');
      if (await create.innerText() !== 'Create the page and open the builder') { throw new Error('an empty builder page still opens the builder'); }
      await p.locator('#start-layout').check();
      if (await create.innerText() !== 'Create the page and fill in the texts') { throw new Error(`the button of a layout: ${await create.innerText()}`); }
      await p.locator('#titulek').fill('Our garden B7770');
      await p.locator('input[name="sablona"][value="o-nas"]').check();
      // a restored copy brings the choice back with everything that follows it
      await p.waitForFunction(() => Object.keys(localStorage).some((k) => k.startsWith('kaleta-koncept:') && localStorage.getItem(k).includes('B7770') && localStorage.getItem(k).includes('o-nas')));
      await p.evaluate(() => { window.onbeforeunload = null; });
      p.once('dialog', (d) => d.accept().catch(() => {}));
      await p.goto(`${BASE}/admin.php?module=pages&action=new`, { waitUntil: 'networkidle' });
      await p.getByRole('button', { name: 'Restore it' }).click();
      if (!await p.locator('#start-layout').isChecked() || await create.innerText() !== 'Create the page and fill in the texts') { throw new Error(`the button after a restore: ${await create.innerText()}`); }
      await Promise.all([p.waitForURL(/action=texts/), create.click()]);
      await p.waitForLoadState('networkidle');
      const id = Number(new URL(p.url()).searchParams.get('id'));
      if (await p.evaluate(() => Object.keys(localStorage).some((k) => k.startsWith('kaleta-koncept:') && localStorage.getItem(k).includes('B7770')))) { throw new Error('the browser still offers the copy of the created page'); }
      const photo = p.locator('.texty-foto').first();
      if (!/There is no photo here yet/.test(await photo.innerText()) || await photo.locator('img').isVisible()) { throw new Error('an empty picture does not say so'); }
      for (const width of [390, 320]) { await p.setViewportSize({ width, height: 844 }); await fits(p, `the form at ${width} px`); }
      await p.setViewportSize({ width: 390, height: 844 });
      const low = await p.evaluate(() => [...document.querySelectorAll('.texty-foto :is(button, input[type=file])')].filter((b) => b.offsetParent && b.getBoundingClientRect().height < 44).length);
      if (low) { throw new Error(`${low} controls of a photo are under 44 px`); }

      // the chosen photo is shown at once and scaled down before it is sent
      const file = photo.locator('input[type=file]');
      await file.setInputFiles(`${fold}/garden.jpg`);
      await photo.locator('img[src^="blob:"]').waitFor();
      await p.waitForFunction(() => ![...document.querySelectorAll('.texty-ulozit button')].some((b) => b.disabled));
      const sent = await file.evaluate(async (f) => { const b = await createImageBitmap(f.files[0]); return `${b.width}x${b.height} ${f.files[0].name}`; });
      if (sent !== '2000x1333 garden.jpg') { throw new Error(`the file to send: ${sent}`); }
      if (!/used after you save/.test(await photo.innerText()) || !await p.locator('form[data-unsaved-changed]').count()) { throw new Error('the chosen photo is not announced as unsaved'); }
      const alt = p.locator(`#${(await file.getAttribute('id')).replace(/-src$/, '-alt')}`);
      await alt.fill('Our garden in the evening');
      await shot(p, 'texts-photo-390-light');

      // a refused text: the photo is to be chosen again, then all is published
      await alt.fill('under <5 kg');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.getByRole('button', { name: 'Save draft' }).click()]);
      if (!/Choose the photo again/.test(await photo.innerText())) { throw new Error('a refused form does not ask for the photo again'); }
      await alt.fill('Our garden in the evening');
      // the old error goes with a good photo and comes back when the choice is taken back
      const error = photo.locator('.chyba-pole'), told470 = async () => [await error.isVisible(), await file.getAttribute('aria-invalid'), !!await file.getAttribute('aria-describedby')].join('|');
      if (await told470() !== 'true|true|true') { throw new Error(`before another photo: ${await told470()}`); }
      await file.setInputFiles(`${fold}/garden.jpg`);
      await photo.locator('img[src^="blob:"]').waitFor();
      if (await told470() !== 'false||false') { throw new Error(`with a good photo: ${await told470()}`); }
      await file.setInputFiles([]);
      if (await told470() !== 'true|true|true') { throw new Error(`the choice taken back: ${await told470()}`); }
      await file.setInputFiles(`${fold}/garden.jpg`);
      await photo.locator('img[src^="blob:"]').waitFor();
      await p.waitForFunction(() => ![...document.querySelectorAll('.texty-ulozit button')].some((b) => b.disabled));
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.getByRole('button', { name: 'Save and publish' }).click()]);
      const stored = sql(`SELECT CONCAT(stavba_koncept IS NULL, '|', stavba LIKE '%/garden-%.jpg%', '|', stavba LIKE '%Our garden in the evening%') FROM ka_stranky WHERE ids = ${id}`).trim();
      if (stored !== '1|1|1') { throw new Error(`published: ${stored}`); }
      if (!/-nahled\.jpg/.test(await photo.locator('img').getAttribute('src'))) { throw new Error('the form does not show the small picture'); }

      const note = p.locator('.hlaska:has(.texty-ukazky)');
      const links = await note.locator('a').count();
      const told = Number((/Sample texts still on the page: (\d+)/.exec(await note.innerText()) || [])[1]);
      if (!links || told !== await note.locator('li').count()) { throw new Error(`the note: ${await note.innerText()}`); }
      await shot(p, 'texts-published-390-light');
      await p.reload({ waitUntil: 'networkidle' });
      if (await note.locator('a').count() !== links || /Published/.test(await note.innerText())) { throw new Error(`the list when the form is opened again: ${await note.innerText()}`); }
      for (const width of [390, 320]) { await p.setViewportSize({ width, height: 844 }); await fits(p, `the list of sample texts at ${width} px`); }
      await p.setViewportSize({ width: 390, height: 844 });
      const target = await note.locator('a').last().getAttribute('href');
      await note.locator('a').last().click();
      await p.waitForTimeout(600);
      const seen = await p.evaluate((h) => { const r = document.querySelector(h).getBoundingClientRect(); return r.top >= 0 && r.top < innerHeight; }, target);
      if (!seen) { throw new Error(`the link does not lead to ${target}`); }
      const still = await p.evaluateHandle(() => [...document.querySelectorAll('body *')].filter((n) => getComputedStyle(n).position === 'sticky').map((n) => { n.style.position = 'static'; return n; }));
      const found = await axeViolations(p, 'texts with photos');
      await still.evaluate((nodes) => nodes.forEach((n) => { n.style.position = ''; }));
      if (found.length) { throw new Error(`axe: ${JSON.stringify(found).slice(0, 400)}`); }
      await p.goto(`${BASE}/our-garden-b7770`, { waitUntil: 'networkidle' });
      if (!await p.locator('img[alt="Our garden in the evening"]').count()) { throw new Error('the site does not show the photo'); }

      if (SHOTS) {
        for (const [width, scheme] of [[390, 'dark'], [320, 'light'], [1440, 'light'], [1440, 'dark'], [1024, 'light']]) {
          const [c, q] = await open({ viewport: { width, height: 900 }, colorScheme: scheme });
          await q.goto(`${BASE}/admin.php?module=pages&action=texts&id=${id}`, { waitUntil: 'networkidle' });
          await q.evaluate(() => document.querySelectorAll('img[loading]').forEach((i) => { i.loading = 'eager'; })); await q.waitForTimeout(300);
          await shot(q, `texts-${width}-${scheme}`);
          await q.goto(`${BASE}/admin.php?module=pages&action=new`, { waitUntil: 'networkidle' });
          await fits(q, `a new page at ${width} px`);
          await shot(q, `new-page-${width}-${scheme}`);
          await c.close();
        }
      }
    } finally { await phone.close(); }
  });

  await step('4.7.0 on a computer a new page starts in the builder as before; a picture from Media is previewed, brings its description and is saved', async () => {
    const [desk, p] = await open({ viewport: { width: 1440, height: 900 } });
    try {
      await p.goto(`${BASE}/admin.php?module=pages&action=new`, { waitUntil: 'networkidle' });
      await p.locator('#start-layout').check();
      if (!await p.getByRole('button', { name: 'Create the page and open the builder' }).isVisible() || await p.locator('input[name=uzka_obrazovka]').inputValue() !== '') { throw new Error('a computer is taken for a phone'); }
      sql("UPDATE ka_media SET nazev = 'Garden with a pond' WHERE obr_poloha LIKE '%/garden-%'");
      const id = Number(sql("SELECT ids FROM ka_stranky WHERE titulek = 'Our garden B7770'").trim());
      sql(`UPDATE ka_stranky SET stavba = REPLACE(stavba, 'Our garden in the evening', '') WHERE ids = ${id}`);
      await p.goto(`${BASE}/admin.php?module=pages&action=texts&id=${id}`, { waitUntil: 'networkidle' });
      const photo = p.locator('.texty-foto').first(), alt = p.locator('.texty-foto + .texty-pole input').first();
      await photo.locator('input[type=file]').setInputFiles(`${fold}/workshop.jpg`); // a refused form asks for the photo again; one from Media answers it too
      await photo.locator('img[src^="blob:"]').waitFor();
      await p.waitForFunction(() => ![...document.querySelectorAll('.texty-ulozit button')].some((b) => b.disabled));
      await alt.fill('under <5 kg');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.getByRole('button', { name: 'Save draft' }).click()]);
      if (!await photo.locator('.chyba-pole').isVisible()) { throw new Error('a refused form does not ask for the photo again'); }
      await photo.getByRole('button', { name: 'Choose from Media' }).click();
      await p.locator('.galerie-okno[open] img').first().click();
      if (await photo.locator('.chyba-pole').isVisible() || await photo.locator('[aria-invalid]').count()) { throw new Error('the error stays with a picture from Media'); }
      p.once('dialog', (d) => d.accept().catch(() => {}));
      await p.goto(`${BASE}/admin.php?module=pages&action=texts&id=${id}`, { waitUntil: 'networkidle' });
      const before = await photo.locator('input[type=hidden]').inputValue();
      await photo.getByRole('button', { name: 'Choose from Media' }).click();
      await p.locator('.galerie-okno[open] img').first().click();
      await p.waitForFunction(() => document.querySelector('.texty-foto input[type=hidden]').value !== '');
      const own = await p.evaluate(async () => { // a placeholder of the layout gives way too, typed words do not
        const other = document.querySelectorAll('.texty-foto')[1], field = other.nextElementSibling.querySelector('input'), was = field.value, now = [];
        for (const text of ['[Name]', 'Eva [Name]']) {
          field.value = text;
          [...other.querySelectorAll('button')].pop().click();
          for (let i = 0; i < 50 && !document.querySelector('.galerie-okno[open] img'); i++) { await new Promise((r) => { setTimeout(r, 100); }); }
          document.querySelector('.galerie-okno[open] img').click();
          await new Promise((r) => { setTimeout(r, 200); });
          now.push(field.value);
        }
        return [/^\[.+\]$/.test(was), ...now].join('|');
      });
      if (own !== 'true|Garden with a pond|Eva [Name]') { throw new Error(`the description of the second picture: ${own}`); }
      if (before !== '' || await alt.inputValue() !== 'Garden with a pond' || !await photo.locator('img').isVisible()) { throw new Error(`picked: ${before}, ${await alt.inputValue()}`); }
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.getByRole('button', { name: 'Save draft' }).click()]);
      if (!sql(`SELECT stavba_koncept FROM ka_stranky WHERE ids = ${id}`).includes('Garden with a pond')) { throw new Error('the description from Media is not saved'); }
    } finally {
      await desk.close();
      clean();
      for (const path of sql("SELECT obr_poloha FROM ka_media WHERE obr_poloha LIKE '%/garden-%'").trim().split('\n').filter(Boolean)) { execFileSync('sh', ['-c', 'rm -f "$1"*', 'sh', `${dir}/${path.replace(/\.jpg$/, '')}`]); }
      sql("DELETE FROM ka_media WHERE obr_poloha LIKE '%/garden-%'");
      execFileSync('rm', ['-rf', fold]);
    }
  });
};
