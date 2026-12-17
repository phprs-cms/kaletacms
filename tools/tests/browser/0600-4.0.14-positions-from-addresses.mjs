// Kaleta browser steps 0600 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.14: the Positions screen of a collection (Builder\Geocoding). This site has no fake
// Nominatim, so the steps never press "Find positions" – the run itself is smoke 6690 (against tools/fake/nominatim.php). Here:
// the link from the items list, the notice of what leaves the server, the review table (missing and approximate positions
// first, Check on map), a position typed in the table saved as checked by hand – in English, at phone width in the dark.
export default async (t) => {
  const { page, BASE, step, visit, SHOTS, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code}`], { cwd: WEB_DIR, encoding: 'utf8' });
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  const cleanUp = () => php(`foreach ($db->all("SELECT idk FROM {kolekce} WHERE seo_link = 'branches-600'") as $r) { Kaleta\\Builder\\Collections::delete($db, (int) $r["idk"]); }`);
  cleanUp();
  // a collection with an address, a location and the accuracy field of an earlier run: one exact, one town only, one missing
  const idk = php(`$idk = $db->insert("kolekce", ["nazev" => "Branches 600", "seo_link" => "branches-600", "detail" => 0, "pole" => json_encode([
      ["klic" => "address", "popisek" => "Address", "typ" => "radky"], ["klic" => "location", "popisek" => "Location", "typ" => "poloha"],
      ["klic" => "location_accuracy", "popisek" => "Location accuracy", "typ" => "volba", "moznosti" => ["address", "street", "town", "checked"]]])]);
    foreach ([["Exact 600", "Main Street 1, Zlin", "49.2265, 17.6707", "address"], ["Village 600", "Bolesov 448", "49.0094, 18.1786", "town"], ["Missing 600", "Nowhere 9", "", ""]] as $i => [$name, $address, $location, $accuracy]) {
      $db->insert("kolekce_polozky", ["idk" => $idk, "nazev" => $name, "seo_link" => "b600-" . $i, "data" => json_encode(array_filter(["address" => $address, "location" => $location, "location_accuracy" => $accuracy])), "poradi" => $i, "zobrazit" => 1, "jazyk" => "", "datum" => date("Y-m-d H:i:s")]);
    }
    echo $idk;`).trim();
  const czech = /[ěščřžýáíéůúťďňĚŠČŘŽÝÁÍÉŮÚŤĎŇ]/;

  try {
    await step('4.0.14 Positions from addresses: the items list links to it; the notice names OpenStreetMap Nominatim; missing and town-only positions come first, each found one with Check on map', async () => {
      await visit(`/admin.php?module=collections&action=items&id=${idk}`);
      await page.getByRole('link', { name: 'Positions from addresses' }).click();
      await page.waitForLoadState('networkidle');
      const notice = await page.locator('#pozice-upozorneni').innerText();
      must(/addresses of 1 items will be sent from this server to OpenStreetMap Nominatim \(OpenStreetMap Foundation\)/.test(notice) && /never of private persons/.test(notice), `the notice: ${notice}`);
      must(await page.getByRole('button', { name: 'Find positions' }).count() === 1, 'no Find positions button');
      const names = (await page.locator('table.vypis tbody td.vypis-nazev a').allTextContents()).map((n) => n.trim());
      must(JSON.stringify(names) === JSON.stringify(['Missing 600', 'Village 600', 'Exact 600']), `the table order: ${names}`);
      const map = page.getByRole('link', { name: 'Check on map' });
      must(await map.count() === 2 && (await map.first().getAttribute('href')).startsWith('https://www.openstreetmap.org/?mlat=49.0094&mlon=18.1786') && await map.first().getAttribute('rel') === 'noopener', 'Check on map links');
      must(await page.locator('tbody tr').nth(1).getByText('Town only').count() === 1, 'the village is not marked Town only');
      const text = await page.locator('main').innerText();
      must(!czech.test(text), `Czech on the English Positions screen: ${text.match(new RegExp(`.{0,30}${czech.source}.{0,30}`))?.[0]}`);
    });

    await step('4.0.14 Positions: a position typed in the review table is saved as checked by hand; the screen holds at 375 px in the dark', async () => {
      const missing = page.getByRole('textbox', { name: 'Position of Missing 600' });
      await missing.fill('49.1, 17.5');
      await page.getByRole('button', { name: 'Save positions' }).click();
      await page.waitForLoadState('networkidle');
      must(await page.getByText('Positions saved: 1.').count() >= 1, 'no "Positions saved: 1."');
      const saved = php(`echo $db->value("SELECT data FROM {kolekce_polozky} WHERE idk = ${idk} AND seo_link = 'b600-2'");`);
      must(/"location":"49\.1, 17\.5"/.test(saved) && /"location_accuracy":"checked"/.test(saved), `the saved item: ${saved}`);
      await page.setViewportSize({ width: 375, height: 812 });
      await page.emulateMedia({ colorScheme: 'dark' });
      try {
        await visit(`/admin.php?module=collections&action=positions&id=${idk}`);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        must(overflow <= 1, `the Positions screen scrolls sideways on a phone by ${overflow} px`);
        must(await page.locator('.tab-obal table.vypis').count() === 1, 'the review table is not in its scroll wrapper');
        if (SHOTS) { await page.screenshot({ path: `${SHOTS}/600-positions-375-dark.png`, fullPage: true }); }
      } finally {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.emulateMedia({ colorScheme: null });
      }
    });
  } finally {
    cleanUp();
  }
};
