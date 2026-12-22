// 4.2.2: an element added from the palette below the fold of the canvas comes into view.
export default async (t) => {
  const { page, step, visit, sql, builderReady, canvas } = t;

  await step('4.2.2 builder: what is added below the fold comes into view', async () => {
    const tall = JSON.stringify({ v: 1, deti: Array.from({ length: 40 }, (_, i) => ({ id: `s7280${i}`, typ: 'sekce', znacka: 'section', deti: [{ id: `h7280${i}`, typ: 'nadpis', znacka: 'h2', obsah: { text: `Row ${i}` } }] })) });
    const id = Number(sql(`INSERT INTO ka_stranky (seo_link, titulek, text, zobrazit, v_menu, stavba) VALUES ('b7280', 'B7280', '', 1, 0, '${tall}'); SELECT LAST_INSERT_ID();`).trim());
    try {
      await visit(`/admin.php?module=pages&action=builder&id=${id}`);
      await builderReady();
      const inView = async (selector) => canvas().locator(selector).evaluate((n) => { const r = n.getBoundingClientRect(); return r.bottom > 0 && r.top < n.ownerDocument.defaultView.innerHeight; });
      if (await inView('[data-ka-id="s728039"]')) { throw new Error('the page of the test is not longer than the canvas'); }
      await page.locator('.st-zalozky [role="tab"]').first().click();
      await page.locator('.st-prvky button', { hasText: /^Heading$/ }).first().click(); // nothing selected: it goes to the end of the page
      let seen = false;
      for (let i = 0; i < 50 && !seen; i++) {
        await page.waitForTimeout(200);
        const added = canvas().locator('.ka-st-vybrany');
        seen = (await added.count()) > 0 && !/7280/.test((await added.getAttribute('data-ka-id')) || '') && await inView('.ka-st-vybrany');
      }
      if (!seen) { throw new Error('the added heading stayed out of view'); }
    } finally {
      await visit('/admin.php');
      sql(`DELETE FROM ka_stranky WHERE ids = ${id}`);
    }
  });
};
