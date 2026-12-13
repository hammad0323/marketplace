#!/usr/bin/env node
/*
 * Renders a JPEG preview of every built-in template with the shared
 * design renderer and the sample mosque data.
 *
 *   node tools/templates/render_thumbnails.js [base_url] [key ...]
 *
 * base_url: where public_html/ is served (default http://127.0.0.1:8080).
 * Output:   public_html/signage/assets/templates/{key}.jpg
 */
const path = require('path');
const fs = require('fs');
const { chromium } = require('playwright');

const ROOT = path.resolve(__dirname, '..', '..');
const base = (process.argv[2] && /^https?:/.test(process.argv[2]) ? process.argv[2] : 'http://127.0.0.1:8080').replace(/\/$/, '');
const only = process.argv.slice(2).filter((a) => !/^https?:/.test(a));
const templates = JSON.parse(fs.readFileSync(path.join(__dirname, 'out', 'templates.json'), 'utf8'))
  .filter((t) => !only.length || only.indexOf(t.key) >= 0);
const outDir = path.join(ROOT, 'public_html', 'signage', 'assets', 'templates');
fs.mkdirSync(outDir, { recursive: true });

const html = `<!DOCTYPE html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="/display/assets/fonts/fonts.css">
<style>html,body{margin:0;background:#000;overflow:hidden}#host{position:absolute;left:0;top:0;right:0;bottom:0}</style>
<script src="/display/assets/vendor/qrcode.min.js"></script>
<script src="/display/assets/design-icons.js"></script>
<script src="/display/assets/design-renderer.js"></script>
<script src="/display/assets/design-sample.js"></script>
</head><body><div id="host"></div></body></html>`;

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 0.5 });
  await page.route(base + '/__thumb.html', (r) => r.fulfill({ contentType: 'text/html', body: html }));
  await page.goto(base + '/__thumb.html');
  for (const t of templates) {
    await page.setViewportSize({ width: t.width, height: t.height });
    await page.evaluate(async (doc) => {
      if (window.__stage) window.__stage.destroy();
      const now = new Date(2026, 11, 11, 8, 25, 36); // a Friday morning
      const stage = new DesignRenderer.Stage(document.getElementById('host'), { mode: 'static', fit: 'contain', now });
      stage.setData({ document: doc, venue: DesignSample(now) });
      window.__stage = stage;
      await stage.ready();
      await document.fonts.ready;
    }, t.document);
    await page.waitForTimeout(250);
    const file = path.join(outDir, t.key + '.jpg');
    await page.screenshot({ path: file, type: 'jpeg', quality: 82 });
    console.log('ok', t.key);
  }
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
