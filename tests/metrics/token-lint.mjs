#!/usr/bin/env node
/**
 * CNM Design System Token, Inline Style & Semantic CSS Lint (Metrics S03, A11, P08, S13)
 *
 * Rules:
 *   1. Scans app/public/wp-content/plugins/cnm-dashboard/assets/css/*.css
 *      (excluding assets/dist/, vendor/, node_modules/).
 *      - Strips CSS comments before counting 6-digit hex colors (#RRGGBB).
 *      - Custom-property definitions (--*: ...#xxxxxx...) inside cnm-design-tokens.css
 *        are tracked separately as `tokenDefHex` and excluded from the `< 200` gate.
 *      - All remaining 6-digit hex literals (`cssHexCount`) MUST be < 200.
 *   2. Scans app/public/wp-content/plugins/cnm-dashboard/templates/*.php for
 *      inline `style="..."` or `style='...'` attributes (`inlineStyleCount`).
 *      - `inlineStyleCount` MUST be < 300.
 *   3. Scans CSS (comments stripped), templates, and JS (excluding assets/dist, vendor,
 *      node_modules) for BOTH hashed atomic classes (`.cnm-u-x[0-9a-f]+`) AND
 *      mechanical 1:1 renamed classes (`.cnm-s-[a-z0-9-]+`) (`hashedClassCount`).
 *      - Combined unique count (`hashedClassCount`) MUST be < 50.
 *
 * Usage:
 *   node tests/metrics/token-lint.mjs [--root=<repo>] [--json] [--report-only]
 *       [--max-hex=200] [--max-style=300] [--max-hashed=50]
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const args = process.argv.slice(2);
const asJson = args.includes('--json');
const reportOnly = args.includes('--report-only');
const rootArg = args.find((a) => a.startsWith('--root='));
const REPO_ROOT = rootArg ? path.resolve(rootArg.slice('--root='.length)) : path.resolve(__dirname, '..', '..');
const PLUGIN_DIR = path.join(REPO_ROOT, 'app', 'public', 'wp-content', 'plugins', 'cnm-dashboard');
const CSS_DIR = path.join(PLUGIN_DIR, 'assets', 'css');
const TPL_DIR = path.join(PLUGIN_DIR, 'templates');

function numArg(prefix, fallback) {
  const hit = args.find((a) => a.startsWith(prefix));
  if (!hit) return fallback;
  const val = Number(hit.slice(prefix.length));
  return Number.isFinite(val) && val > 0 ? val : fallback;
}

const MAX_CSS_HEX = numArg('--max-hex=', 200);
const MAX_INLINE_STYLE = numArg('--max-style=', 300);
const MAX_HASHED_CLASSES = numArg('--max-hashed=', 50);

function walkFiles(dir, extRe) {
  const out = [];
  if (!fs.existsSync(dir)) return out;
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      const lower = entry.name.toLowerCase();
      if (lower === 'dist' || lower === 'vendor' || lower === 'node_modules') continue;
      out.push(...walkFiles(full, extRe));
    } else if (entry.isFile() && extRe.test(entry.name)) {
      out.push(full);
    }
  }
  out.sort((a, b) => a.localeCompare(b));
  return out;
}

function stripCssComments(css) {
  return css.replace(/\/\*[\s\S]*?\*\//g, '');
}

const cssFiles = walkFiles(CSS_DIR, /\.css$/i);
let tokenDefHex = 0;
let cssHexCount = 0;
const cssByFile = [];

for (const file of cssFiles) {
  const rel = path.relative(PLUGIN_DIR, file).split(path.sep).join('/');
  const isTokenFile = path.basename(file) === 'cnm-design-tokens.css';
  const stripped = stripCssComments(fs.readFileSync(file, 'utf8'));
  const lines = stripped.split(/\r?\n/);

  let fileTokenDefs = 0;
  let fileNonTokenHex = 0;

  for (const line of lines) {
    const matches = line.match(/#[0-9a-fA-F]{6}\b/g);
    if (!matches) continue;
    const isCustomPropDef = isTokenFile && /^\s*--[a-zA-Z0-9_-]+\s*:/.test(line);
    if (isCustomPropDef) {
      fileTokenDefs += matches.length;
    } else {
      fileNonTokenHex += matches.length;
    }
  }

  tokenDefHex += fileTokenDefs;
  cssHexCount += fileNonTokenHex;
  if (fileNonTokenHex > 0) {
    cssByFile.push({ file: rel, hexCount: fileNonTokenHex, tokenDefHex: fileTokenDefs });
  }
}

cssByFile.sort((a, b) => b.hexCount - a.hexCount);

const tplFiles = walkFiles(TPL_DIR, /\.php$/i);
let inlineStyleCount = 0;
const styleByFile = [];

for (const file of tplFiles) {
  const rel = path.relative(PLUGIN_DIR, file).split(path.sep).join('/');
  const content = fs.readFileSync(file, 'utf8');
  const matches = content.match(/\bstyle\s*=\s*["']/gi);
  const count = matches ? matches.length : 0;
  inlineStyleCount += count;
  if (count > 0) {
    styleByFile.push({ file: rel, styleCount: count });
  }
}

styleByFile.sort((a, b) => b.styleCount - a.styleCount);

const JS_DIR = path.join(PLUGIN_DIR, 'assets', 'js');
const jsFiles = walkFiles(JS_DIR, /\.(?:js|mjs)$/i);
const hashedUxUnique = new Set();
const mechanicalSUnique = new Set();
const hashedUnique = new Set();
let hashedOccurrenceCount = 0;
const hashedByFile = [];

for (const file of [...cssFiles, ...tplFiles, ...jsFiles]) {
  const rel = path.relative(PLUGIN_DIR, file).split(path.sep).join('/');
  const raw = fs.readFileSync(file, 'utf8');
  const content = file.endsWith('.css') ? stripCssComments(raw) : raw;
  const uxMatches = content.match(/\bcnm-u-x[0-9a-f]+\b/gi) || [];
  const sMatches = content.match(/\bcnm-s-[a-z0-9-]+\b/gi) || [];
  const totalInFile = uxMatches.length + sMatches.length;
  if (totalInFile === 0) continue;
  hashedOccurrenceCount += totalInFile;
  const fileUnique = new Set();
  for (const m of uxMatches) {
    const cls = m.toLowerCase();
    hashedUxUnique.add(cls);
    hashedUnique.add(cls);
    fileUnique.add(cls);
  }
  for (const m of sMatches) {
    const cls = m.toLowerCase();
    mechanicalSUnique.add(cls);
    hashedUnique.add(cls);
    fileUnique.add(cls);
  }
  hashedByFile.push({ file: rel, hashedCount: totalInFile, uniqueCount: fileUnique.size });
}
hashedByFile.sort((a, b) => b.hashedCount - a.hashedCount);
const hashedClassCount = hashedUnique.size;

const hexPass = cssHexCount < MAX_CSS_HEX;
const stylePass = inlineStyleCount < MAX_INLINE_STYLE;
const hashedPass = hashedClassCount < MAX_HASHED_CLASSES;
const passed = hexPass && stylePass && hashedPass;

const summary = {
  tool: 'token-lint',
  passed,
  thresholds: {
    maxCssHex: MAX_CSS_HEX - 1,
    maxInlineStyle: MAX_INLINE_STYLE - 1,
    maxHashedClasses: MAX_HASHED_CLASSES - 1,
  },
  counts: {
    cssFilesScanned: cssFiles.length,
    tokenDefHex,
    cssHexCount,
    tplFilesScanned: tplFiles.length,
    inlineStyleCount,
    jsFilesScanned: jsFiles.length,
    hashedUxClassCount: hashedUxUnique.size,
    mechanicalSClassCount: mechanicalSUnique.size,
    hashedClassCount,
    hashedOccurrenceCount,
  },
  topCssOffenders: cssByFile.slice(0, 15),
  topTemplateOffenders: styleByFile.slice(0, 15),
  topHashedOffenders: hashedByFile.slice(0, 15),
};

if (asJson) {
  console.log(JSON.stringify(summary, null, 2));
} else {
  console.log('=== CNM Design Token, Inline Style & Semantic CSS Lint (S03/A11/P08/S13) ===');
  console.log(`CSS files scanned      : ${cssFiles.length}`);
  console.log(`Token definition hexes : ${tokenDefHex} (cnm-design-tokens.css --* vars, excluded from limit)`);
  console.log(`Non-token CSS hexes    : ${cssHexCount} (limit < ${MAX_CSS_HEX}) -> ${hexPass ? 'PASS' : 'FAIL'}`);
  console.log(`Template files scanned : ${tplFiles.length}`);
  console.log(`Inline style= attrs    : ${inlineStyleCount} (limit < ${MAX_INLINE_STYLE}) -> ${stylePass ? 'PASS' : 'FAIL'}`);
  console.log(`Hashed .cnm-u-x*       : ${hashedUxUnique.size} unique`);
  console.log(`Mechanical .cnm-s-*    : ${mechanicalSUnique.size} unique`);
  console.log(`Combined mechanical    : ${hashedClassCount} unique / ${hashedOccurrenceCount} refs (limit < ${MAX_HASHED_CLASSES}) -> ${hashedPass ? 'PASS' : 'FAIL'}`);

  if (cssByFile.length > 0) {
    console.log('\nTop CSS hex offenders:');
    for (const item of cssByFile.slice(0, 10)) {
      console.log(`  ${String(item.hexCount).padStart(5)}  ${item.file}`);
    }
  }
  if (styleByFile.length > 0) {
    console.log('\nTop template inline style= offenders:');
    for (const item of styleByFile.slice(0, 10)) {
      console.log(`  ${String(item.styleCount).padStart(5)}  ${item.file}`);
    }
  }
  if (hashedByFile.length > 0) {
    console.log('\nTop hashed/mechanical class offenders:');
    for (const item of hashedByFile.slice(0, 10)) {
      console.log(`  ${String(item.hashedCount).padStart(5)} refs (${String(item.uniqueCount).padStart(3)} unique)  ${item.file}`);
    }
  }
  console.log(`\nResult: ${passed ? 'PASS' : 'FAIL'}`);
}

process.exit(passed || reportOnly ? 0 : 1);
