// Kaleta browser steps 7066 (tools/test-browser.mjs; tools/tests/README.md). 4.1.7: the admin script goes only to http(s)
// addresses of this site, whatever the data of the quick search says.
export default async (t) => {
  const { page, step, visit } = t;
  await step('4.1.7 quick search: only addresses of this site are offered and opened', async () => {
    await visit('/admin.php');
    const item = (title, url) => ({ title, url });
    await page.route('**/admin.php?action=palette_search*', (route) => route.fulfill({ json: { groups: [{ label: 'G', total: 4, items: [
      item('zz7064 script', 'javascript:document.title=7064'), item('zz7064 other site', 'https://example.test/'), item('zz7064 other scheme', 'data:text/html,x'), item('zz7064 good', '/admin.php?module=pages')] }] } }));
    try {
      await page.keyboard.press('Control+k');
      await page.locator('.paleta-pole').fill('zz7064');
      await page.locator('#paleta [role="option"]', { hasText: 'zz7064 good' }).waitFor({ timeout: 5000 });
      const offered = await page.locator('#paleta [role="option"]').allInnerTexts();
      if (offered.length !== 1) { throw new Error(`offered: ${offered.join(' | ')}`); }
      await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
      if (!page.url().endsWith('/admin.php?module=pages')) { throw new Error(`opened ${page.url()}`); }
      await visit('/admin.php?module=settings&tab=general#additional_languages'); // a moved field still goes on to its tab
      await page.waitForURL(/tab=languages/, { timeout: 5000 });
    } finally {
      await page.unroute('**/admin.php?action=palette_search*');
    }
  });
};
