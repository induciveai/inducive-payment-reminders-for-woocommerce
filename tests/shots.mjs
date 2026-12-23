// Usage: PLAYWRIGHT_MODULE=/path/to/playwright/index.mjs node shots.mjs <out dir> [port]
import { mkdirSync, writeFileSync } from 'node:fs';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const out = process.argv[2];
const base = `http://127.0.0.1:${process.argv[3] || 9481}`;
mkdirSync(out, { recursive: true });

const browser = await chromium.launch();
const report = [];

for (const width of [1440, 768, 390]) {
  const page = await browser.newPage({ viewport: { width, height: 900 } });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  const go = (path) => page.goto(base + path, { waitUntil: 'load', timeout: 180000 });
  const shoot = async (name) => {
    await page.waitForTimeout(1500);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    await page.screenshot({ path: `${out}/${name}-${width}.png`, fullPage: true });
    report.push({ name, width, overflow, errors: errors.splice(0) });
  };

  await go('/wp-admin/');
  const ids = await (await page.request.get(`${base}/?harness=seed`, { timeout: 180000 })).json();

  await go('/wp-admin/admin.php?page=wc-orders');
  await shoot('order-list');
  // WordPress folds list columns behind a row toggle below 783px.
  const narrow = width < 783;
  if (narrow) {
    await page.locator('tr', { has: page.locator(`a[href*="order_id=${ids.onhold_bacs}"]`) }).locator('button.toggle-row').click();
    await shoot('order-list-expanded');
  }
  const links = await page.locator('a:visible', { hasText: 'Preview reminder' }).count();
  if (links !== (narrow ? 1 : 5)) {
    errors.push(`expected visible Preview reminder links, saw ${links}`);
    report.push({ name: 'order-list-links', width, overflow: 0, errors: errors.splice(0) });
  }
  await go(`/wp-admin/admin.php?page=wc-orders&action=edit&id=${ids.onhold_bacs}`);
  await shoot('order-screen');
  await go(`/wp-admin/admin.php?page=wc-orders&action=edit&id=${ids.completed_owed}`);
  await shoot('order-completed');
  await go(`/wp-admin/admin.php?page=inducive-pr-preview&order_id=${ids.pending_bacs}`);
  await shoot('preview-pending');
  await go(`/wp-admin/admin.php?page=inducive-pr-preview&order_id=${ids.onhold_bacs}`);
  await shoot('preview-onhold');
  await Promise.all([page.waitForURL(/inducive_pr_result/, { timeout: 180000 }), page.click('text=Send this reminder')]);
  await shoot('sent');
  await go('/wp-admin/admin.php?page=wc-settings&tab=email&section=inducive_pr_email');
  await shoot('settings');
  await go(`/wp-admin/admin.php?page=inducive-pr-preview&order_id=${ids.cancelled}`);
  await shoot('refused');
  await page.close();
}

await browser.close();
writeFileSync(`${out}/report.json`, JSON.stringify(report, null, 1));
console.log(`${report.length} shots`);
for (const r of report.filter((r) => r.overflow > 0 || r.errors.length)) console.log(JSON.stringify(r));
