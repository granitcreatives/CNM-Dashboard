#!/usr/bin/env node
/**
 * CNM Per-Route Asset Size & Minification Budget Gate (Metrics S08, A12)
 *
 * Measures per-route JS & CSS transfer/encoded weight and uncompressed/decoded
 * weight in Headless Chrome (Playwright + CDP Network/Performance), and checks
 * that all plugin CSS/JS assets are served from `assets/dist/`.
 *
 * Usage:
 *   node tests/metrics/size-budget.mjs [--base-url=http://cnm-student-dashboard.local]
 *       [--role=all|student|admin|parent] [--max-transfer-kb=250] [--max-decoded-kb=800]
 *       [--json] [--report-only]
 */

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const REPO_ROOT = path.resolve(__dirname, '..', '..');

const args = process.argv.slice(2);
const asJson = args.includes('--json');
const reportOnly = args.includes('--report-only');

function argVal(prefix, fallback) {
  const hit = args.find((a) => a.startsWith(prefix));
  return hit ? hit.slice(prefix.length) : fallback;
}

const BASE_URL = (argVal('--base-url=', process.env.CNM_BASE_URL || 'http://cnm-student-dashboard.local')).replace(/\/+$/, '');
const ROLE_FILTER = argVal('--role=', 'all');
const MAX_TRANSFER_BYTES = Number(argVal('--max-transfer-kb=', '250')) * 1024;
const MAX_DECODED_BYTES = Number(argVal('--max-decoded-kb=', '800')) * 1024;

function resolvePhpCmd() {
  if (process.env.CNM_PHP_BIN) {
    return {
      bin: process.env.CNM_PHP_BIN,
      baseArgs: process.env.CNM_PHP_INI ? ['-c', process.env.CNM_PHP_INI] : [],
    };
  }
  const winPhp = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\lightning-services\\php-8.2.29+0\\bin\\win64\\php.exe';
  const winIni = 'C:\\Users\\Preoator\\AppData\\Roaming\\Local\\run\\uLJpiaxW1\\conf\\php\\php.ini';
  if (process.platform === 'win32' && fs.existsSync(winPhp) && fs.existsSync(winIni)) {
    return { bin: winPhp, baseArgs: ['-c', winIni] };
  }
  return { bin: 'php', baseArgs: [] };
}

function runTestAccounts(flagArgs) {
  const { bin, baseArgs } = resolvePhpCmd();
  const script = path.join(__dirname, 'test-accounts.php');
  const out = execFileSync(bin, [...baseArgs, script, ...flagArgs], {
    cwd: REPO_ROOT,
    encoding: 'utf8',
    maxBuffer: 10 * 1024 * 1024,
  });
  return JSON.parse(out.slice(out.indexOf('{')));
}

function parseCookieString(cookieStr, baseUrl) {
  const eq = cookieStr.indexOf('=');
  if (eq <= 0) return null;
  const u = new URL(baseUrl);
  return {
    name: cookieStr.slice(0, eq).trim(),
    value: cookieStr.slice(eq + 1).trim(),
    domain: u.hostname,
    path: '/',
    httpOnly: true,
  };
}

async function launchBrowser() {
  try {
    return await chromium.launch({ headless: true });
  } catch (err) {
    const winChrome = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    if (process.platform === 'win32' && fs.existsSync(winChrome)) {
      return await chromium.launch({ headless: true, executablePath: winChrome });
    }
    throw err;
  }
}

const ROUTE_SUITES = {
  public: ['/plans', '/login'],
  student: [
    '/dashboard',
    '/dashboard/refocus',
    '/dashboard/refocus/daily-missions',
    '/dashboard/refocus/focus-blocks',
    '/dashboard/courses',
    '/dashboard/reinforce',
    '/dashboard/rewire',
    '/dashboard/rise',
  ],
  admin: [
    '/admin',
    '/admin/courses',
    '/admin/identities',
    '/admin/orders',
    '/admin/doubts',
    '/admin/preflight',
  ],
  parent: ['/parent'],
};

async function measureRoute(browser, route, cookieStr) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  if (cookieStr) {
    const c = parseCookieString(cookieStr, BASE_URL);
    if (c) await context.addCookies([c]);
  }
  const page = await context.newPage();
  const cdp = await context.newCDPSession(page);
  await cdp.send('Network.enable');

  const reqInfo = new Map();
  cdp.on('Network.responseReceived', (ev) => {
    const type = (ev.type || '').toLowerCase();
    if (type === 'script' || type === 'stylesheet') {
      reqInfo.set(ev.requestId, {
        url: ev.response.url,
        type,
        status: ev.response.status,
        encodedBytes: 0,
      });
    }
  });
  cdp.on('Network.loadingFinished', (ev) => {
    const rec = reqInfo.get(ev.requestId);
    if (rec && typeof ev.encodedDataLength === 'number') {
      rec.encodedBytes = ev.encodedDataLength;
    }
  });

  // Capture LCP before navigation
  await page.addInitScript(() => {
    window.__cnmQaLcp = 0;
    try {
      new PerformanceObserver((list) => {
        for (const entry of list.getEntries()) {
          window.__cnmQaLcp = Math.max(window.__cnmQaLcp || 0, entry.startTime);
        }
      }).observe({ type: 'largest-contentful-paint', buffered: true });
    } catch (e) {}
  });

  const url = `${BASE_URL}${route}`;
  let httpStatus = 0;
  try {
    const resp = await page.goto(url, { waitUntil: 'networkidle', timeout: 30000 });
    httpStatus = resp ? resp.status() : 0;
  } catch (e) {
    await context.close();
    return { route, httpStatus: 0, error: e.message, passed: false };
  }

  const perfStats = await page.evaluate(() => {
    const resources = performance.getEntriesByType('resource').map((r) => ({
      name: r.name,
      initiatorType: r.initiatorType,
      transferSize: r.transferSize || 0,
      encodedBodySize: r.encodedBodySize || 0,
      decodedBodySize: r.decodedBodySize || 0,
    }));
    const nav = performance.getEntriesByType('navigation')[0];
    return {
      resources,
      domContentLoadedMs: nav ? Math.round(nav.domContentLoadedEventEnd) : 0,
      lcpMs: Math.round(window.__cnmQaLcp || 0),
    };
  });

  const byUrl = new Map();
  for (const r of perfStats.resources) {
    if (r.initiatorType === 'script' || r.initiatorType === 'link' || /\.(js|css)(\?|$)/i.test(r.name)) {
      byUrl.set(r.name, r);
    }
  }

  let jsTransfer = 0;
  let cssTransfer = 0;
  let jsDecoded = 0;
  let cssDecoded = 0;
  const unminifiedPluginAssets = [];

  for (const [, cdpRec] of reqInfo.entries()) {
    const perf = byUrl.get(cdpRec.url);
    const tBytes = perf && perf.transferSize > 0 ? perf.transferSize : cdpRec.encodedBytes;
    const dBytes = perf && perf.decodedBodySize > 0 ? perf.decodedBodySize : tBytes;
    const isJs = cdpRec.type === 'script' || /\.js(\?|$)/i.test(cdpRec.url);

    if (isJs) {
      jsTransfer += tBytes;
      jsDecoded += dBytes;
    } else {
      cssTransfer += tBytes;
      cssDecoded += dBytes;
    }

    if (cdpRec.url.includes('/cnm-dashboard/assets/') && !cdpRec.url.includes('/assets/dist/') && !cdpRec.url.includes('/assets/vendor/')) {
      unminifiedPluginAssets.push(cdpRec.url.replace(BASE_URL, ''));
    }
  }

  const totalTransfer = jsTransfer + cssTransfer;
  const totalDecoded = jsDecoded + cssDecoded;
  const budgetOk = totalTransfer <= MAX_TRANSFER_BYTES && totalDecoded <= MAX_DECODED_BYTES;
  const distOk = unminifiedPluginAssets.length === 0;
  const statusOk = httpStatus >= 200 && httpStatus < 400;

  await context.close();

  return {
    route,
    httpStatus,
    jsTransferKB: Number((jsTransfer / 1024).toFixed(1)),
    cssTransferKB: Number((cssTransfer / 1024).toFixed(1)),
    totalTransferKB: Number((totalTransfer / 1024).toFixed(1)),
    totalDecodedKB: Number((totalDecoded / 1024).toFixed(1)),
    domContentLoadedMs: perfStats.domContentLoadedMs,
    lcpMs: perfStats.lcpMs,
    unminifiedPluginAssets,
    passed: statusOk && budgetOk && distOk,
  };
}

async function main() {
  const provisioned = runTestAccounts(['--create', '--json']);
  const runId = provisioned.run_id;
  const browser = await launchBrowser();

  const results = [];
  try {
    const targets = [];
    if (ROLE_FILTER === 'all' || ROLE_FILTER === 'public') {
      for (const r of ROUTE_SUITES.public) targets.push({ role: 'public', route: r, cookie: '' });
    }
    if (ROLE_FILTER === 'all' || ROLE_FILTER === 'student') {
      for (const r of ROUTE_SUITES.student) targets.push({ role: 'student', route: r, cookie: provisioned.accounts.student.cookie });
    }
    if (ROLE_FILTER === 'all' || ROLE_FILTER === 'admin') {
      for (const r of ROUTE_SUITES.admin) targets.push({ role: 'admin', route: r, cookie: provisioned.accounts.staff.admin.cookie });
    }
    if (ROLE_FILTER === 'all' || ROLE_FILTER === 'parent') {
      for (const r of ROUTE_SUITES.parent) targets.push({ role: 'parent', route: r, cookie: provisioned.accounts.parent_2.cookie });
    }

    for (const t of targets) {
      const m = await measureRoute(browser, t.route, t.cookie);
      m.role = t.role;
      results.push(m);
    }
  } finally {
    await browser.close();
    try {
      runTestAccounts(['--cleanup', `--run-id=${runId}`, '--json']);
    } catch (e) {
      console.error('Cleanup warning:', e.message);
    }
  }

  const passed = results.every((r) => r.passed);
  const summary = {
    tool: 'size-budget',
    baseUrl: BASE_URL,
    budgets: {
      maxTransferKB: MAX_TRANSFER_BYTES / 1024,
      maxDecodedKB: MAX_DECODED_BYTES / 1024,
      requireDistAssets: true,
    },
    passed,
    routes: results,
  };

  if (asJson) {
    console.log(JSON.stringify(summary, null, 2));
  } else {
    console.log(`=== CNM Per-Route JS/CSS Size Budget (S08/A12) [${BASE_URL}] ===`);
    console.log(`Limits: transfer <= ${MAX_TRANSFER_BYTES / 1024} KB | uncompressed <= ${MAX_DECODED_BYTES / 1024} KB | assets/dist only`);
    for (const r of results) {
      const tag = r.passed ? 'PASS' : 'FAIL';
      if (r.error) {
        console.log(`  [${tag}] ${r.role.padEnd(7)} ${r.route.padEnd(36)} ERROR: ${r.error}`);
      } else {
        console.log(
          `  [${tag}] ${r.role.padEnd(7)} ${r.route.padEnd(36)} HTTP ${r.httpStatus} | Xfer ${String(r.totalTransferKB).padStart(6)} KB | Uncomp ${String(r.totalDecodedKB).padStart(6)} KB | LCP ${r.lcpMs}ms | unminified=${r.unminifiedPluginAssets.length}`
        );
      }
    }
    console.log(`Result: ${passed ? 'PASS' : 'FAIL'}`);
  }

  process.exit(passed || reportOnly ? 0 : 1);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
