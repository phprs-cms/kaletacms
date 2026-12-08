// Kaleta browser steps 0510 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.7 – the texts of a built page on a phone: from the builder's notice to the form,
// a heading and a formatted text changed, published and seen on the site. The browser site is installed in English.
export default async (t) => {
  const { BASE, sql, browser, context, watch, step, axeViolations } = t;
  const build = JSON.stringify({ v: 1, deti: [{ id: 'b407s', typ: 'sekce', znacka: 'section', obsah: {}, deti: [
    { id: 'b407a', typ: 'nadpis', znacka: 'h1', obsah: { text: 'Old heading' } },
    { id: 'b407b', typ: 'nadpis', znacka: 'h2', obsah: { text: 'Our work<mark>.</mark>' } },
    { id: 'b407c', typ: 'text', znacka: 'div', obsah: { html: '<p>Call <a href="/contact">us</a> in&nbsp;Prague</p>\n<ul><li>one</li></ul>' } },
    { id: 'b407d', typ: 'text', znacka: 'div', obsah: { html: '<p>Write   <strong>to</strong> us.</p>' } },
    { id: 'b407e', typ: 'text', znacka: 'div', obsah: { html: '<p>We are in&nbsp;<strong>Prague</strong> and&nbsp;Brno</p>' } },
    { id: 'b407f', typ: 'nadpis', znacka: 'h2', obsah: { text: 'Sizes<mark>:</mark>' } },
    { id: 'b407g', typ: 'obrazek', znacka: 'figure', obsah: { src: 'media/none.webp', popisek: 'Our yard' } },
  ] }] });

  await step('4.0.7 a phone: the builder’s notice leads to the texts; an untouched form does not ask, a changed one does; a heading and a formatted text are published, the rest stays to the letter', async () => {
    sql(`INSERT INTO ka_stranky (seo_link, titulek, text, v_menu, zobrazit, stavba) VALUES ('texts-b407', 'Texts B407', '', 0, 1, '${build.replace(/\\/g, '\\\\')}')`);
    const id = Number(sql("SELECT ids FROM ka_stranky WHERE seo_link = 'texts-b407'").trim());
    const stored = (n, key) => sql(`SELECT HEX(JSON_UNQUOTE(JSON_EXTRACT(stavba, '$.deti[0].deti[${n}].obsah.${key}'))) FROM ka_stranky WHERE ids = ${id}`).trim();
    const hex = (text) => Buffer.from(text).toString('hex').toUpperCase();
    const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-GB', storageState: await context.storageState(), isMobile: true, hasTouch: true, bypassCSP: true }); // axe is injected
    const p = await phone.newPage(); watch(p);
    try {
      await p.goto(`${BASE}/admin.php?module=pages&action=builder&id=${id}`, { waitUntil: 'networkidle' });
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.locator('.st-uzky').getByRole('link', { name: 'Change the texts' }).click()]);
      const measured = await p.evaluate(() => ({
        wide: document.documentElement.scrollWidth - window.innerWidth,
        small: [...document.querySelectorAll('.texty-stranky :is(input[type=text], textarea, .editor-plocha)')].filter((f) => f.offsetParent && parseFloat(getComputedStyle(f).fontSize) < 16).length,
        low: [...document.querySelectorAll('.texty-stranky button')].filter((b) => b.offsetParent && b.getBoundingClientRect().height < 40).length,
        source: [...document.querySelectorAll('.texty-stranky textarea[data-editor], .texty-stranky .editor-html')].filter((f) => f.offsetParent).length,
      }));
      if (Object.values(measured).some((n) => n > 0)) { throw new Error(`the form on a phone: ${JSON.stringify(measured)}`); }
      // axe takes a button half under a sticky bar for a small target; which one that is depends only on the scroll position
      const still = await p.evaluateHandle(() => [...document.querySelectorAll('body *')].filter((n) => getComputedStyle(n).position === 'sticky').map((n) => { n.style.position = 'static'; return n; }));
      const found = await axeViolations(p, 'texts of a page');
      await still.evaluate((nodes) => nodes.forEach((n) => { n.style.position = ''; }));
      if (found.length) { throw new Error(`axe: ${JSON.stringify(found).slice(0, 400)}`); }

      // a formatted text only visited changes nothing and does not ask
      const formatted = p.locator('.texty-formatovany .editor-plocha');
      await formatted.nth(2).click();
      await formatted.nth(1).click();
      if (await p.locator('form[data-unsaved-changed]').count()) { throw new Error('a visited text is marked as changed'); }

      await p.getByLabel('Heading', { exact: true }).first().fill('New heading\nfrom a phone');
      await p.getByRole('link', { name: 'Back to overview' }).click();
      await p.locator('dialog[data-unsaved-dialog][open] [data-unsaved-stay]').click();
      await formatted.nth(1).locator('p').evaluate((node) => { const last = node.lastChild; const r = document.createRange(); r.setStart(last, last.length); r.collapse(true); getSelection().removeAllRanges(); getSelection().addRange(r); });
      await p.keyboard.type(' today');
      // a no-break space before bold survives typing into the same text; pasted: a table, code and a picture come in as plain text
      // (the form could not open them again), in a heading a list too, bold and a link stay
      const put = (id, from, offset) => p.evaluate(([i, f, o]) => {
        const box = document.querySelector(`#text-${i}`).closest('.editor').querySelector('.editor-plocha'); box.focus();
        const texts = document.createTreeWalker(box, 4); let n = texts.nextNode(); while (f === 'last' && texts.nextNode()) { n = texts.currentNode; }
        const r = document.createRange(); r.setStart(n, o < 0 ? n.length : o); r.collapse(true); getSelection().removeAllRanges(); getSelection().addRange(r);
      }, [id, from, offset]);
      const paste = (id, html, plain) => p.evaluate(([i, h, t]) => {
        const data = new DataTransfer(); data.setData('text/html', h); data.setData('text/plain', t);
        const field = document.querySelector(`#text-${i}`);
        field.closest('.editor').querySelector('.editor-plocha').dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
        return field.value;
      }, [id, html, plain]);
      await put('b407e-html', 'first', 'We are'.length);
      await p.keyboard.type(' here');
      await put('b407e-html', 'last', -1);
      const pasted = [await paste('b407e-html', '<b>, too</b><a href="/x">!</a>', ', too!'),
        await paste('b407e-html', '<table><tr><td>one</td><td>two</td></tr></table><p><img src="https://example.com/a.png"> and <code>code</code></p>', 'one\ttwo\nand code')];
      await put('b407f-text', 'last', -1);
      pasted.push(await paste('b407f-text', '<ul><li>small</li><li>large</li></ul>', 'small\nlarge'));
      if (!/<b>, too<\/b><a href="\/x">!<\/a>/.test(pasted[0]) || /<(table|td|img|code|ul|li)/.test(pasted.join()) || !/one\s+two[\s\S]*and code/.test(pasted[1]) || !/small<(?!mark)[\s\S]*large/.test(pasted[2])) { throw new Error(`pasted: ${pasted.join(' | ')}`); }
      // what an emptied caption means is said only while it is empty
      const caption = p.getByLabel('Image – Caption below the image', { exact: true }), note = p.locator('#text-b407g-popisek-rada');
      const told = [await note.isVisible()]; await caption.fill(''); told.push(await note.isVisible()); await caption.fill('Our yard');
      if (told.join() !== 'false,true') { throw new Error(`the note of an emptied caption: ${told}`); }
      // the focused field is not under the save bar
      const covered = await p.evaluate(() => { const f = document.querySelector('#text-b407d-html').closest('.editor').querySelector('.editor-plocha'); f.focus(); f.scrollIntoView({ block: 'nearest' }); return f.getBoundingClientRect().bottom - document.querySelector('.texty-ulozit').getBoundingClientRect().top; });
      if (covered > 1) { throw new Error(`the save bar covers the focused field by ${covered} px`); }
      // a refused text: the message leads to its field, which is not under the header
      await caption.fill('From <od 100');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.getByRole('button', { name: 'Save draft' }).click()]);
      await p.getByRole('link', { name: 'correct the marked texts' }).click();
      await p.waitForTimeout(600);
      const seen = await caption.evaluate((f) => { const b = f.labels[0].getBoundingClientRect(); const top = document.elementFromPoint(b.left + 4, b.top + 4); return top === f.labels[0] ? '' : `${Math.round(b.top)} px, ${top && top.className}`; });
      if (seen !== '') { throw new Error(`the marked field is covered: ${seen}`); }
      await caption.fill('Our yard');
      await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle' }), p.getByRole('button', { name: 'Save and publish' }).click()]);

      const is = [stored(0, 'text'), stored(1, 'text'), stored(2, 'html'), sql(`SELECT stavba_koncept IS NULL FROM ka_stranky WHERE ids = ${id}`).trim()];
      const expected = [hex('New heading<br>from a phone'), hex('Our work<mark>.</mark>'), hex('<p>Call <a href="/contact">us</a> in&nbsp;Prague today</p>\n<ul><li>one</li></ul>'), '1'];
      if (is.join() !== expected.join()) { throw new Error(`stored: ${is.map((h) => (h.length > 1 ? Buffer.from(h, 'hex').toString() : h)).join(' | ')}`); }
      const typed = Buffer.from(stored(4, 'html'), 'hex').toString();
      if (!typed.startsWith('<p>We are here in&nbsp;<strong>Prague</strong> and&nbsp;Brno')) { throw new Error(`no-break spaces: ${typed}`); }
      if (await p.locator('.texty-jinde').count()) { throw new Error('a pasted text can no longer be changed here'); }
      await p.goto(`${BASE}/texts-b407`, { waitUntil: 'networkidle' });
      const heading = await p.locator('h1').first().innerText();
      if (!/New heading\s+from a phone/.test(heading)) { throw new Error(`the site shows “${heading}”`); }
    } finally {
      await phone.close();
      sql("DELETE FROM ka_stranky WHERE seo_link = 'texts-b407'");
    }
  });
};
