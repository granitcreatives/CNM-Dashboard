#!/usr/bin/env node
/**
 * CNM All-Routes Accessibility Audit via axe-core + Playwright (Metrics S09, A13, P11)
 *
 * Scans student, admin, and parent routes in both Obsidian Dark and Daylight/Alabaster
 * Light modes, failing on any `critical` or `serious` axe-core violation.
 *
 * Usage:
 *   node tests/metrics/axe-all-routes.js [--role=all|student|admin|parent|public]
 *       [--base-url=http://cnm-student-dashboard.local] [--json] [--report-only]
 */

const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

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

const ROUTES_BY_ROLE = {
  public: ['/plans', '/login', '/terms', '/privacy-policy'],
  student: [
    '/dashboard',
    '/dashboard/refocus',
    '/dashboard/refocus/rank-snapshot',
    '/dashboard/refocus/blueprint',
    '/dashboard/refocus/weekly-planner',
    '/dashboard/refocus/daily-missions',
    '/dashboard/refocus/focus-blocks',
    '/dashboard/refocus/mock-autopsy',
    '/dashboard/refocus/weekly-review',
    '/dashboard/refocus/strategy-sessions',
    '/dashboard/refocus/progress-wins',
    '/dashboard/courses',
    '/dashboard/reinforce',
    '/dashboard/rewire',
    '/dashboard/rise',
    '/dashboard/settings',
    '/dashboard/upgrade',
  ],
  admin: [
    '/admin',
    '/admin/courses',
    '/admin/identities',
    '/admin/orders',
    '/admin/doubts',
    '/admin/live-sessions',
    '/admin/mentoring',
    '/admin/preflight',
  ],
  parent: ['/parent'],
};

async function auditRouteBothThemes(context, role, route) {
  const page = await context.newPage();
  const out = [];

  let httpStatus = 0;
  try {
    const resp = await page.goto(`${BASE_URL}${route}`, { waitUntil: 'domcontentloaded', timeout: 20000 });
    httpStatus = resp ? resp.status() : 0;
    await page.waitForTimeout(500);
    await page.addScriptTag({ content: axeSource });
  } catch (e) {
    await page.close();
    for (const theme of ['dark', 'light']) {
      const errItem = {
        role,
        route,
        theme,
        httpStatus: 0,
        error: e.message,
        criticalSeriousCount: 1,
        violations: [],
        passed: false,
      };
      out.push(errItem);
      if (!asJson) {
        console.log(`  [FAIL] ${role.padEnd(7)} ${theme.padEnd(5)} ${route.padEnd(36)} ERROR: ${e.message}`);
      }
    }
    return out;
  }

  for (const theme of ['dark', 'light']) {
    await page.evaluate((t) => {
      try {
        window.localStorage.setItem('cnm_theme', t);
        window.localStorage.setItem('cnm_admin_theme', t);
        window.sessionStorage.setItem('cnm_theme_preview', t);
      } catch (e) {}
      document.documentElement.setAttribute('data-cnm-theme', t);
      if (document.documentElement.hasAttribute('data-cnm-admin-theme') || document.documentElement.classList.contains('has-cnm-admin-os')) {
        document.documentElement.setAttribute('data-cnm-admin-theme', t);
      }
      if (document.body) document.body.setAttribute('data-cnm-theme', t);
    }, theme);
    await page.waitForTimeout(250);

    const axeResult = await page.evaluate(async () => {
      return await window.axe.run(document, {
        runOnly: {
          type: 'tag',
          values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'],
        },
      });
    });

    const blocking = (axeResult.violations || [])
      .filter((v) => v.impact === 'critical' || v.impact === 'serious')
      .map((v) => ({
        id: v.id,
        impact: v.impact,
        help: v.help,
        nodes: v.nodes.slice(0, 5).map((n) => n.target.join(' ')),
        nodeCount: v.nodes.length,
      }));

    const statusOk = httpStatus >= 200 && httpStatus < 400;
    const item = {
      role,
      route,
      theme,
      httpStatus,
      criticalSeriousCount: blocking.length,
      totalViolations: (axeResult.violations || []).length,
      violations: blocking,
      passed: statusOk && blocking.length === 0,
    };
    out.push(item);

    if (!asJson) {
      const tag = item.passed ? 'PASS' : 'FAIL';
      console.log(`  [${tag}] ${role.padEnd(7)} ${theme.padEnd(5)} ${route.padEnd(36)} HTTP ${httpStatus} | critical/serious=${item.criticalSeriousCount} (all=${item.totalViolations})`);
      for (const v of item.violations) {
        console.log(`         - [${v.impact}] ${v.id} (${v.nodeCount} nodes): ${v.help} -> ${v.nodes.join(', ')}`);
      }
    }
  }

  await page.close();
  return out;
}

async function main() {
  const provisioned = runTestAccounts(['--create', '--json']);
  const runId = provisioned.run_id;
  const browser = await launchBrowser();

  const runs = [];
  if (!asJson) {
    console.log(`=== CNM axe-core All-Routes Audit (S09/A13/P11) [role=${ROLE_FILTER}] ===`);
  }

  try {
    const roleGroups = [
      { role: 'public', routes: ROUTES_BY_ROLE.public, cookie: '' },
      { role: 'student', routes: ROUTES_BY_ROLE.student, cookie: provisioned.accounts.student.cookie },
      { role: 'admin', routes: ROUTES_BY_ROLE.admin, cookie: provisioned.accounts.staff.admin.cookie },
      { role: 'parent', routes: ROUTES_BY_ROLE.parent, cookie: provisioned.accounts.parent_2.cookie },
    ].filter((g) => ROLE_FILTER === 'all' || ROLE_FILTER === g.role);

    for (const g of roleGroups) {
      const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
      if (g.cookie) {
        const c = parseCookieString(g.cookie, BASE_URL);
        if (c) await context.addCookies([c]);
      }
      for (const route of g.routes) {
        const resPair = await auditRouteBothThemes(context, g.role, route);
        runs.push(...resPair);
      }
      await context.close();
    }
  } finally {
    await browser.close();
    try {
      runTestAccounts(['--cleanup', `--run-id=${runId}`, '--json']);
    } catch (e) {
      console.error('Cleanup warning:', e.message);
    }
  }

  const passed = runs.every((r) => r.passed);
  const totalBlocking = runs.reduce((sum, r) => sum + r.criticalSeriousCount, 0);

  const summary = {
    tool: 'axe-all-routes',
    baseUrl: BASE_URL,
    role: ROLE_FILTER,
    passed,
    totalChecks: runs.length,
    totalBlockingViolations: totalBlocking,
    results: runs,
  };

  if (asJson) {
    console.log(JSON.stringify(summary, null, 2));
  } else {
    console.log(`Result: ${passed ? 'PASS' : 'FAIL'} (${runs.length} route/theme checks, ${totalBlocking} blocking rule hits)`);
  }

  process.exit(passed || reportOnly ? 0 : 1);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
