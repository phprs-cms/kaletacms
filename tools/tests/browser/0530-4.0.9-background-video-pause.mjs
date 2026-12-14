// Kaleta browser steps 0530 (tools/test-browser.mjs runs the files of this folder in number order on one site – the order is
// the contract; tools/tests/README.md). 4.0.9 (web-07): a section's background video gets a pause button from image/web.js,
// and the calm mode of the accessibility toolbar stops and hides it. 4.0.10: the button says its state by its label only
// (no aria-pressed, which made a stopped video read as "Play background video, pressed").
export default async (t) => {
  const { BASE, browser, watch, step, SHOTS, WEB_DIR, execFileSync } = t;
  const php = (code) => execFileSync('php', ['-r', `require "system/bootstrap.php"; $app = Kaleta\\Core\\App::boot(); $db = $app->db(); ${code} Kaleta\\Core\\PageCache::clear();`], { cwd: WEB_DIR, encoding: 'utf8' });
  const must = (ok, what) => { if (!ok) { throw new Error(what); } };
  const toolbar = php('echo $app->settings()->get("accessibility_toolbar");').trim();
  const cleanUp = () => php(`$db->run("DELETE FROM {stranky} WHERE seo_link = 'b409-video'"); $app->settings()->set("accessibility_toolbar", "${toolbar === '1' ? '1' : '0'}");`);
  cleanUp();
  php(`$app->settings()->set("accessibility_toolbar", "1");
    $db->insert("stranky", ["seo_link" => "b409-video", "titulek" => "Video", "text" => "", "v_menu" => 0, "zobrazit" => 1, "stavba" => json_encode(["v" => 1, "deti" => [
      ["id" => "b409s", "typ" => "sekce", "znacka" => "section", "obsah" => ["sirka" => "obsah", "video" => "media/2026/12/b409.webm"], "styl" => ["zaklad" => ["odsazeni_y" => "xl"]], "deti" => [
        ["id" => "b409h", "typ" => "nadpis", "znacka" => "h1", "obsah" => ["text" => "Moving pictures"]]]]]])]);`);

  // the file does not exist: a canvas stream plays in the video instead, so "paused" says what the button did
  const playing = (p) => p.evaluate(async () => {
    const v = document.querySelector('video.ka-video-pozadi'), c = document.createElement('canvas'); c.width = 64; c.height = 36;
    const g = c.getContext('2d'); let n = 0; setInterval(() => { g.fillStyle = `hsl(${(n += 20) % 360} 60% 50%)`; g.fillRect(0, 0, 64, 36); }, 50);
    v.srcObject = c.captureStream(20); await v.play(); return !v.paused;
  });
  const state = (p) => p.evaluate(() => { const v = document.querySelector('video.ka-video-pozadi'), b = document.querySelector('.ka-video-pauza');
    return b ? `${v.paused ? 'paused' : 'playing'}|${b.getAttribute('aria-label')}|${b.getAttribute('aria-pressed')}|${getComputedStyle(b).display}|${getComputedStyle(v).display}` : 'no button'; });

  try {
    for (const [width, scheme] of [[1280, 'light'], [390, 'dark']]) {
      await step(`4.0.9 background video at ${width} px (${scheme}): the pause button in the section's corner stops and starts it; the calm mode stops and hides both`, async () => {
        const ctx = await browser.newContext({ viewport: { width, height: 800 }, locale: 'en-GB', colorScheme: scheme, ...(width < 768 ? { isMobile: true, hasTouch: true } : {}) });
        const p = await ctx.newPage(); watch(p);
        try {
          await p.goto(`${BASE}/b409-video`, { waitUntil: 'networkidle' });
          if (await p.locator('#cookies-lista:not([hidden])').count()) { await p.locator('#cookies-lista [data-cookies="nic"]').click(); }
          must(await p.locator('.ka-video-pauza').count() === 1, 'web.js added no pause button');
          must(await playing(p), 'the canvas stream does not play');
          const box = await p.evaluate(() => { const b = document.querySelector('.ka-video-pauza').getBoundingClientRect(), s = document.querySelector('section.ka-s-videem').getBoundingClientRect();
            return { inside: b.right <= s.right && b.bottom <= s.bottom && b.left >= s.left && b.top >= s.top, corner: s.right - b.right < 30 && s.bottom - b.bottom < 30, size: Math.round(b.width) }; });
          must(box.inside && box.corner && box.size >= 24, `the button is not a target in the section's corner: ${JSON.stringify(box)}`);
          must(await state(p) === 'playing|Pause background video|null|grid|block', `at the start: ${await state(p)}`);
          await p.locator('.ka-video-pauza').focus(); await p.keyboard.press('Space'); // a real button: the keyboard works it too
          must(await state(p) === 'paused|Play background video|null|grid|block', `after the button: ${await state(p)}`);
          if (SHOTS) { await p.screenshot({ path: `${SHOTS}/530-video-pause-${width}.png` }); }
          await p.locator('.ka-video-pauza').click();
          must(await state(p) === 'playing|Pause background video|null|grid|block', `after the button again: ${await state(p)}`);
          await p.locator('.ka-pristupnost-tl').click();
          await p.locator('[data-pristupnost-volba="klid"]').click();
          must(await state(p) === 'paused|Pause background video|null|none|none', `with the calm mode: ${await state(p)}`);
          await p.locator('[data-pristupnost-volba="klid"]').click();
          must(await state(p) === 'playing|Pause background video|null|grid|block', `the calm mode off again: ${await state(p)}`);
        } finally { await ctx.close(); }
      });
    }
  } finally { cleanUp(); }
};
