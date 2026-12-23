// Kaleta browser steps 0480 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.5 – the administration on a large monitor: lists and forms use the width up to one
// limit (--sirka-obsahu), every screen has the same edges, nothing scrolls sideways; below 1800 px the layout stays; the actions of a
// backup stay on one line beside a readable file name, in German too.
export default async (t) => {
  const { page, step, visit } = t;
  const screens = { pages: '?module=pages', news: '?module=news', media: '?module=media', settings: '?module=settings&tab=general', backups: '?module=settings&tab=backups', seo: '?module=settings&tab=seo', redirects: '?module=redirects', quotes: '?module=quotes', customers: '?module=contacts', dashboard: '' };
  /** The content box of the open screen without its padding, its widest list or form and what sticks out sideways. */
  const measure = () => page.evaluate(() => {
    const main = document.querySelector('.obsah'), box = main.getBoundingClientRect(), css = getComputedStyle(main);
    const width = (q) => Math.round(Math.max(0, ...[...main.querySelectorAll(q)].map((e) => e.getBoundingClientRect().width)));
    return {
      left: Math.round(box.left + main.clientLeft + parseFloat(css.paddingLeft)), right: Math.round(box.right - parseFloat(css.borderRightWidth) - parseFloat(css.paddingRight)), start: Math.round(box.left), end: Math.round(box.right),
      title: Math.round(document.querySelector('h1').getBoundingClientRect().left), list: width('.tab-obal'), form: width('.formular'), input: width('.formular .textpole'),
      // a row of links aligned to the right ends at the right edge; a search field and a paragraph do not run across the screen
      links: Math.round(main.querySelector('.hlava-odkazy a:last-of-type')?.getBoundingClientRect().right ?? 0), search: width('input[type="search"]'), text: width('p:not([class])'),
      over: document.documentElement.scrollWidth - window.innerWidth,
    };
  });

  await step('4.0.5 large monitor: lists and settings use the width, all screens share both edges with even margins, no sideways scroll; a laptop keeps its layout', async () => {
    try {
      for (const width of [1920, 2560, 3840]) {
        await page.setViewportSize({ width, height: 1200 });
        const edges = new Set();
        for (const [name, query] of Object.entries(screens)) {
          await visit('/admin.php' + query);
          const m = await measure();
          edges.add(`${m.left}-${m.right}`);
          if (m.over > 0) { throw new Error(`${name} at ${width} px scrolls sideways by ${m.over} px`); }
          if (m.title !== m.left) { throw new Error(`${name} at ${width} px: the title starts at ${m.title}, the content at ${m.left}`); }
          if (Math.abs((m.left - m.start) - (m.end - m.right)) > 1) { throw new Error(`${name} at ${width} px: margins ${m.left - m.start} and ${m.end - m.right} px`); }
          if (m.right - m.left > 1920) { throw new Error(`${name} at ${width} px: the content is ${m.right - m.left} px wide`); }
          if (m.links && Math.abs(m.links - m.right) > 1) { throw new Error(`${name} at ${width} px: the links of the header end at ${m.links}, the content at ${m.right}`); }
          if (m.search > 500 || m.text > 1200) { throw new Error(`${name} at ${width} px: a search field of ${m.search} px, a paragraph of ${m.text} px`); }
          if (name === 'redirects' && Math.abs(m.form - (m.right - m.left)) > 1) { throw new Error(`Redirects at ${width} px: the form is ${m.form} px wide, the content ${m.right - m.left} px`); }
          if (name === 'seo' && m.input < 400) { throw new Error(`SEO settings at ${width} px: the widest field is only ${m.input} px – columns inside a column`); }
          if (name === 'pages' && m.list < 1500) { throw new Error(`the list of pages at ${width} px is only ${m.list} px wide`); }
          if (name === 'settings' && (m.form < 1500 || m.input > 860)) { throw new Error(`General settings at ${width} px: the form ${m.form} px, its widest field ${m.input} px`); }
        }
        if (edges.size !== 1) { throw new Error(`the edges differ between screens at ${width} px: ${[...edges].join(', ')}`); }
      }
      await page.setViewportSize({ width: 1440, height: 900 });
      await visit('/admin.php' + screens.settings);
      const laptop = await measure();
      for (const width of [390, 768, 1728]) {
        await page.setViewportSize({ width, height: 900 });
        for (const [name, query] of Object.entries({ ...screens, ...(width < 861 ? { appearance: '?module=appearance' } : {}) })) {
          await visit('/admin.php' + query);
          const m = await measure();
          if (Math.abs((m.left - m.start) - (m.end - m.right)) > 1 || m.right - m.left > 1256) { throw new Error(`${name} at ${width} px: margins ${m.left - m.start} and ${m.end - m.right} px, content ${m.right - m.left} px`); }
        }
      }
      if (laptop.left !== 284 || laptop.right !== 1404 || laptop.form !== 860) { throw new Error(`1440 px changed: ${JSON.stringify(laptop)}`); }
    } finally {
      await page.setViewportSize({ width: 1440, height: 900 });
    }
  });

  await step('4.0.5 backups: Download, Restore and Delete stand on one line from a tablet to a large monitor, the file name on two at most (three in German on a tablet)', async () => {
    const language = async (code) => { // My account → the language of the administration
      await visit('/admin.php?action=account');
      await page.locator('select[name="jazyk"]').selectOption(code);
      await Promise.all([page.waitForNavigation(), page.locator('form:has(select[name="jazyk"]) .tlacitka [type="submit"]').first().click()]);
    };
    await visit('/admin.php' + screens.backups);
    await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Create backup now' }).click()]);
    const before = await (async () => { await visit('/admin.php?action=account'); return page.locator('select[name="jazyk"]').inputValue(); })();
    try {
      for (const code of [before, 'de']) {
        if (code !== before) { await language(code); }
        for (const width of [1024, 1440, 1800, 2560]) {
          await page.setViewportSize({ width, height: 900 });
          await visit('/admin.php' + screens.backups);
          const r = await page.evaluate(() => {
            const cell = document.querySelector('td.akce:has([data-restore-undoes])'), wrap = cell?.closest('.tab-obal');
            if (!cell) { return null; }
            const name = document.createRange();
            name.selectNodeContents(cell.parentElement.cells[0].firstChild);
            return { tops: [...cell.querySelectorAll('button')].map((b) => Math.round(b.getBoundingClientRect().top)), over: wrap.scrollWidth - wrap.clientWidth, lines: new Set([...name.getClientRects()].map((x) => Math.round(x.top))).size };
          });
          if (!r || r.tops.length !== 3) { throw new Error('no backup with its three actions is listed'); }
          if (new Set(r.tops).size !== 1 || r.over > 1) { throw new Error(`${code} at ${width} px: the buttons start at ${r.tops.join(', ')}, the table sticks out by ${r.over} px`); }
          if (r.lines > (code === 'de' && width === 1024 ? 3 : 2)) { throw new Error(`${code} at ${width} px: the file name takes ${r.lines} lines`); }
        }
      }
    } finally {
      await page.setViewportSize({ width: 1440, height: 900 });
      await language(before);
    }
  });
};
