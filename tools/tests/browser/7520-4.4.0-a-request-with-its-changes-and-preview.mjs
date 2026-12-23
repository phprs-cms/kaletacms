// 4.4.0: the request screen – the conversation, the changes with ticks and the preview beside it; two tabs below 1100 px, the
// keyboard, without JavaScript, axe in light and dark. What publishing and taking back do is in smoke 7520.
export default async (t) => {
  const { page, step, visit, sql, browser, context, axeViolations, BASE, SHOTS } = t;
  const same = (what, got, want) => { if (JSON.stringify(got) !== JSON.stringify(want)) { throw new Error(`${what}: ${JSON.stringify(got)}, expected ${JSON.stringify(want)}`); } };
  const token = `kaleta_${'b752'.repeat(12)}`;
  const aside = `kaleta_${'a752'.repeat(12)}`; // another connection: what it does is no change of the first request
  const mcp = async (name, args, bearer = token) => {
    const response = await fetch(`${BASE}/mcp`, { method: 'POST', headers: { Authorization: `Bearer ${bearer}`, 'Content-Type': 'application/json' }, body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: args } }) });
    const { result, error } = await response.json();
    if (error || result.isError) { throw new Error(`${name}: ${JSON.stringify(error || result.content)}`); }
  };
  const newPage = (title, slug, visible) => Number(sql(`SET sql_mode = ''; INSERT INTO ka_stranky (titulek, seo_link, text, zobrazit) VALUES ('${title}', '${slug}', '<p>Text of ${slug} on the website</p>', ${visible}); SELECT LAST_INSERT_ID()`));
  const screen = (id, more = '') => `/admin.php?module=requests&action=detail&id=${id}${more}`;
  const sizes = [[1440, 900], [1024, 800], [390, 844]];
  const frame = page.locator('[data-preview-frame]');
  const inFrame = (text) => page.frameLocator('[data-preview-frame]').getByText(text).first().waitFor({ timeout: 10000 });
  const button = page.locator('[data-publish-button]');
  const wide = () => page.setViewportSize({ width: 1440, height: 900 });
  let id = 0; let plain = 0; let prices = 0; let hidden = 0;

  await step('4.4.0 request: the ticks count on the button, a row and its version change the frame', async () => {
    for (const [name, value] of [['B7520', token], ['B7520 aside', aside]]) { sql(`INSERT INTO ka_api_tokeny (idu, nazev, access, tool_set, otisk, vytvoren) SELECT idu, '${name}', 'full', 'all', SHA2('${value}', 256), NOW() FROM ka_uzivatele WHERE user = 'admin'`); }
    [prices, hidden] = [newPage('B7520 Prices', 'b7520-prices', 1), newPage('B7520 Workshop', 'b7520-workshop', 0)];
    const contact = newPage('B7520 Contact', 'b7520-contact', 1);
    const request = (title) => Number(sql(`INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status) SELECT NOW(), NOW(), idu, '${title}', 'Please change the rate.', 'new' FROM ka_uzivatele WHERE user = 'admin'; SELECT LAST_INSERT_ID()`));
    [id, plain] = [request('B7520 The hourly rate'), request('B7520 Only a question')];
    const other = request('B7520 The other request');
    await mcp('update_request', { id, status: 'in_progress' });
    await mcp('update_page', { id: contact, title: 'B7520 Contacts' });
    await mcp('build_from_html', { id: prices, html: '<section><h2>B7520 rate 720</h2></section>' });
    await mcp('build_from_html', { id: hidden, html: '<section><h2>B7520 the new workshop</h2></section>' });
    await mcp('update_request', { id, status: 'done', note: 'Two drafts are ready.' });
    await mcp('update_request', { id: plain, status: 'in_progress', note: 'Which page do you mean?' }, aside);
    await mcp('update_request', { id: other, status: 'in_progress', note: 'I look at it now.' });
    await visit(screen(id));
    same('the button', (await button.textContent()).trim(), 'Publish 2 changes');
    const ticks = page.locator('input[name="items[]"]');
    await ticks.nth(1).uncheck();
    same('one tick', (await button.textContent()).trim(), 'Publish 1 change');
    await ticks.nth(0).uncheck();
    same('no tick', [(await button.textContent()).trim(), await button.isDisabled()], ['Publish the ticked changes', true]);
    await ticks.nth(0).check(); await ticks.nth(1).check();
    const row = (title) => page.locator('[data-change-frame]', { hasText: title });
    await row('B7520 Prices').click();
    await inFrame('B7520 rate 720');
    same('the title of the frame', await frame.getAttribute('title'), 'Draft: B7520 Prices');
    await page.locator('[data-preview-view="now"]').click();
    await inFrame('Text of b7520-prices on the website');
    same('the version', [await frame.getAttribute('title'), await page.locator('[data-preview-view][aria-current]').textContent()], ['On the website now: B7520 Prices', 'On the website now']);
    await row('B7520 Workshop').click();
    await inFrame('B7520 the new workshop');
    same('a hidden page has only its draft', [await page.locator('[data-preview-views]').isVisible(), await page.locator('[data-change-frame][aria-current]').count(), (await page.locator('[data-chosen]').textContent()).includes('B7520 Workshop')], [false, 1, true]);
    same('its editing', (await page.locator('[data-preview-edit]').getAttribute('href')).includes(`id=${hidden}`), true);
    same('nothing around the page in the frame', await page.frameLocator('[data-preview-frame]').locator('.ka-nahled-lista, .cookies-lista').count(), 0);
  });

  await step('4.4.0 request: on a phone and a tablet two tabs, the reply box in view, nothing wider than the screen', async () => {
    for (const [width, height] of sizes) {
      await page.setViewportSize({ width, height });
      await visit(screen(id));
      const at = `${width} px`;
      same(`${at}: no sideways scroll`, await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
      const box = await page.locator('#req-reply').boundingBox();
      same(`${at}: the reply box is in view`, box.y >= 0 && box.y + box.height <= height, true);
      const tabs = page.locator('[role="tab"]');
      if (width >= 1100) {
        same(`${at}: side by side`, [await tabs.first().isVisible(), await page.locator('#request-conversation').isVisible(), await frame.isVisible(), await page.locator('[role="tabpanel"]').count()], [false, true, true, 0]);
        continue;
      }
      same(`${at}: the conversation first`, [await tabs.count(), await page.locator('#request-conversation').isVisible(), await frame.isVisible()], [2, true, false]);
      const small = await page.locator('.zadost :is(button, a.navigace, .zmena-volba)').evaluateAll((all) => all.filter((e) => e.checkVisibility() && e.getBoundingClientRect().width > 0 && e.getBoundingClientRect().height < 44).map((e) => `${e.textContent.trim()} ${e.getBoundingClientRect().height}`));
      same(`${at}: buttons of 44 px`, small, []);
      await page.locator('[data-change-frame]', { hasText: 'B7520 Workshop' }).click();
      await inFrame('B7520 the new workshop');
      same(`${at}: a row opens its preview`, [await page.locator('#request-conversation').isVisible(), await frame.isVisible(), await tabs.nth(1).getAttribute('aria-selected')], [false, true, 'true']);
      same(`${at}: the preview fits`, await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
      await page.keyboard.press('ArrowLeft');
      same(`${at}: the arrow brings the conversation back`, [await page.locator('#request-conversation').isVisible(), await page.evaluate(() => document.activeElement.id)], [true, 'request-tab-conversation']);
      await tabs.nth(1).click();
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.waitForFunction(() => document.querySelector('#request-conversation').checkVisibility() && document.querySelector('[data-preview-frame]').checkVisibility());
    }
    await wide();
  });

  await step('4.4.0 request: Publish stays in view above the reply box, which is one line until somebody writes', async () => {
    const many = Number(sql(`INSERT INTO ka_requests (created_at, updated_at, author_id, title, text, status) SELECT NOW(), NOW(), idu, 'B7520 Three drafts', 'Please change the prices, the team and the hours on three pages.', 'new' FROM ka_uzivatele WHERE user = 'admin'; SELECT LAST_INSERT_ID()`));
    sql("UPDATE ka_agent_sessions SET last_at = '2000-01-01 00:00:00'"); // a session of its own
    await mcp('update_request', { id: many, status: 'in_progress' }, aside);
    for (const n of [1, 2, 3]) {
      const draft = newPage(`B7520 Draft ${n}`, `b7520-draft-${n}`, 1);
      await mcp('build_from_html', { id: draft, html: `<section><h2>B7520 new heading ${n}</h2><p>${`A longer paragraph about the change number ${n}. `.repeat(5)}</p></section>` }, aside);
    }
    await mcp('update_request', { id: many, status: 'done', note: 'All three pages have a draft. Please look at them and publish what fits.' }, aside);
    // is the middle of the element what a person sees and hits there?
    const seen = (selector) => page.locator(selector).first().evaluate((e) => { const b = e.getBoundingClientRect(); const top = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2); return top !== null && (e.contains(top) || top.contains(e)) && b.bottom <= window.innerHeight; });
    const boxOf = (selector) => page.locator(selector).first().evaluate((e) => e.getBoundingClientRect().height);
    const taps = async (at) => { // with Tab through the whole conversation: nothing that has the focus is covered
      await page.locator('.zadost-lista a').first().focus();
      for (let i = 0; i < 40; i++) {
        await page.keyboard.press('Tab');
        const [where, free] = await page.evaluate(() => { const e = document.activeElement; const b = e.getBoundingClientRect(); const top = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2);
          return [e.closest('#request-conversation') === null ? '' : e.id || e.name || e.textContent.trim(), top !== null && (e.contains(top) || top.contains(e) || top.closest('.zmena') === e.closest('.zmena') && e.closest('.zmena') !== null)]; });
        if (where !== '' && !free) { throw new Error(`${at}: ${where} has the focus and is covered`); }
        if (where === 'req-reply') { return; }
      }
      throw new Error(`${at}: Tab never reached the reply`);
    };
    for (const language of ['cs', 'de', 'en']) {
      sql(`UPDATE ka_uzivatele SET jazyk = '${language}' WHERE user = 'admin'`);
      for (const [width, height] of [[1440, 900], [1100, 800], [390, 844], [720, 450], [320, 640]]) {
        const at = `${language} ${width}x${height}`;
        await page.setViewportSize({ width, height });
        await visit(screen(many));
        const sticky = await page.locator('.zmeny-tlacitka').evaluate((e) => getComputedStyle(e).position === 'sticky');
        same(`${at}: sticks`, sticky, height > 520 && width > 340);
        if (sticky) {
          if (width === 1440) { same(`${at}: seen at once`, await seen('[data-publish-button]'), true); }
          const [first, last] = [page.locator('[data-publish-changes] .zmena').first(), page.locator('[data-publish-changes] .zmena').last()];
          for (const row of [first, last]) {
            await row.evaluate((e) => e.scrollIntoView({ block: 'center' }));
            same(`${at}: with a row in the middle of the screen`, [await seen('[data-publish-button]'), await seen('#req-reply')], [true, true]);
          }
          const bars = await boxOf('.zmeny-tlacitka') + await boxOf('.zadost-odpoved');
          same(`${at}: the bars take at most a third (${bars})`, bars <= height / 3, true);
        }
        same(`${at}: one line`, await boxOf('.zadost-odpoved-pole') < 62, true);
        same(`${at}: nothing wider than the screen`, await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
        await taps(at);
        if (width > 640) { // on a phone it is one row all the time and grows with the text
          const help = () => page.locator('#req-reply-help').evaluate((e) => e.getBoundingClientRect().height > 1);
          same(`${at}: the focus opens it`, await help(), true);
          await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
          const place = () => page.locator('.zadost-konec button').evaluate((e) => e.getBoundingClientRect().y);
          const before = await place();
          await page.evaluate(() => document.activeElement.blur());
          same(`${at}: closed again, and nothing moves under a click (${before}, ${await place()})`, [await help(), Math.abs(await place() - before) <= 12], [false, true]);
          await page.locator('#req-reply').fill('A reply');
          await page.evaluate(() => document.activeElement.blur());
          same(`${at}: with a text it stays open`, await help(), true);
          await page.locator('#req-reply').fill('');
        }
      }
    }
    if (SHOTS) {
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await page.setViewportSize({ width, height });
        await visit(screen(many));
        await page.waitForLoadState('networkidle');
        await page.screenshot({ path: `${SHOTS}/7520-three-${width}.png` });
      }
    }
    sql("UPDATE ka_uzivatele SET jazyk = '' WHERE user = 'admin'");
    await wide();
  });

  await step('4.4.0 request: accessibility in light and dark, on a wide screen and a phone', async () => {
    const found = [];
    // bypassCSP: only so axe can be injected into the admin page (script-src 'self'), as the other admin axe checks do
    const state = await context.storageState();
    for (const [width, height] of sizes) {
      for (const colorScheme of ['light', 'dark']) {
        const other = await browser.newContext({ viewport: { width, height }, locale: 'en-GB', colorScheme, reducedMotion: 'reduce', storageState: state, bypassCSP: true });
        const p = await other.newPage();
        for (const [name, address] of [['changes', screen(id)], ['preview', `${screen(id, '&change=page-' + prices)}#request-preview`], ['conversation', screen(plain)], ['list', '/admin.php?module=requests']]) {
          await p.goto('about:blank'); // a different hash alone would not load the page again
          await p.goto(BASE + address, { waitUntil: 'networkidle' });
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/7520-${name}-${width}-${colorScheme}.png` }); }
          await p.evaluate(() => window.scrollTo(0, 0)); // a link half under the sticky header has no full target
          found.push(...await axeViolations(p, `${name} ${width} ${colorScheme}`));
        }
        await other.close();
      }
    }
    same('axe', found, []);
  });

  await step('4.4.0 request: a request without changes is a conversation in the full width', async () => {
    await visit(screen(plain));
    same('nothing empty', await page.locator('[data-changes], iframe, [role="tab"]').count(), 0);
    const box = await page.locator('#request-conversation').boundingBox();
    same('a readable column', box.width > 600 && box.width <= 760, true);
    same('the state', (await page.locator('[data-request-state]').first().textContent()).trim(), 'Claude wrote to you');
  });

  await step('4.4.0 request: without JavaScript a row and a version load the page, both parts are there', async () => {
    const still = await browser.newContext({ viewport: { width: 390, height: 844 }, javaScriptEnabled: false, storageState: await context.storageState() });
    const p = await still.newPage();
    await p.goto(BASE + screen(id));
    same('no dead tabs, a true button', [await p.locator('[role="tab"]').first().isVisible(), (await p.locator('[data-publish-button]').textContent()).trim(), await p.locator('[data-preview-frame]').count()], [false, 'Publish the ticked changes', 1]);
    await p.locator('[data-change-frame]', { hasText: 'B7520 Prices' }).click();
    await p.waitForURL(/change=page-/);
    await p.locator('[data-preview-view="now"]').click();
    await p.waitForURL(/view=now/);
    same('the frame', [await p.locator('[data-preview-frame]').getAttribute('src'), await p.locator('[data-preview-frame]').getAttribute('title')], ['/b7520-prices?framed=1', 'On the website now: B7520 Prices']);
    await still.close();
  });

  await step('4.4.0 request: with the keyboard only – choose a row, leave a tick out, publish; taking back asks first', async () => {
    await visit(screen(id));
    const focused = () => page.evaluate(() => { const e = document.activeElement; return e.matches('[data-change-frame]') ? `row ${e.dataset.title}` : e.getAttribute('name') || (e.hasAttribute('data-publish-button') ? 'publish' : e.id); });
    const tabTo = async (what) => { for (let i = 0; i < 60; i++) { await page.keyboard.press('Tab'); if (await focused() === what) { return; } } throw new Error(`Tab never reached ${what}`); };
    await page.locator('.zadost-lista a').first().focus();
    await tabTo('row B7520 Workshop');
    await page.keyboard.press('Enter');
    await inFrame('B7520 the new workshop');
    same('the focus stays on the row', await focused(), 'row B7520 Workshop');
    await page.keyboard.press('Shift+Tab');
    same('its tick is before it', await focused(), 'items[]');
    await page.keyboard.press('Space');
    same('the count', (await button.textContent()).trim(), 'Publish 1 change');
    await tabTo('publish');
    await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
    same('what was published', sql(`SELECT GROUP_CONCAT(stavba IS NOT NULL ORDER BY ids) FROM ka_stranky WHERE ids IN (${prices}, ${hidden})`).trim(), '1,0');
    same('said', (await page.locator('.hlaska-ok').first().textContent()).includes('B7520 Prices'), true);
    await page.locator('button[form="request-undo"]').click();
    const question = page.locator('dialog[open]');
    const asks = await question.textContent();
    for (const name of ['B7520 Contact', 'B7520 The other request']) { same(name, asks.includes(name), true); }
    same('what was published stays', /These stay, because[^.]*B7520 Prices/.test(asks), true);
    await page.keyboard.press('Escape');
    same('Escape changes nothing', sql(`SELECT COUNT(*) FROM ka_agent_sessions WHERE connection = 'B7520' AND undone_at IS NOT NULL`).trim(), '0');
    sql("DELETE FROM ka_requests WHERE title LIKE 'B7520%'; DELETE FROM ka_stranky WHERE seo_link LIKE 'b7520-%'; DELETE FROM ka_api_tokeny WHERE nazev LIKE 'B7520%'; DELETE FROM ka_presmerovani WHERE z_adresy LIKE 'b7520-%'; DELETE FROM ka_agent_sessions WHERE connection LIKE 'B7520%'");
  });
};
