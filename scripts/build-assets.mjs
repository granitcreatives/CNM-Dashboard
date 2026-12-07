#!/usr/bin/env node
/**
 * CNM Student Dashboard — esbuild Frontend Asset Minification & Manifest Pipeline
 *
 * Minifies all custom JS files (`assets/js/*.js`) and CSS files (`assets/css/*.css`)
 * into content-hashed immutable bundles under `assets/dist/js/` and `assets/dist/css/`,
 * rebases relative CSS `url(...)` font/asset paths cleanly, verifies zero broken local
 * URL targets, removes stale dist bundles on rebuild, and writes `assets/dist/manifest.json`.
 */

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import * as esbuild from 'esbuild';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const REPO_ROOT = path.resolve(__dirname, '..');
const PLUGIN_DIR = path.join(REPO_ROOT, 'app', 'public', 'wp-content', 'plugins', 'cnm-dashboard');
const ASSETS_DIR = path.join(PLUGIN_DIR, 'assets');
const JS_SRC_DIR = path.join(ASSETS_DIR, 'js');
const CSS_SRC_DIR = path.join(ASSETS_DIR, 'css');
const DIST_DIR = path.join(ASSETS_DIR, 'dist');
const DIST_JS_DIR = path.join(DIST_DIR, 'js');
const DIST_CSS_DIR = path.join(DIST_DIR, 'css');
const MANIFEST_PATH = path.join(DIST_DIR, 'manifest.json');

/**
 * Recursively list files matching extension, sorted deterministically.
 */
function walkFiles(dir, ext) {
  if (!fs.existsSync(dir)) {
    return [];
  }
  const results = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...walkFiles(full, ext));
    } else if (entry.isFile() && entry.name.toLowerCase().endsWith(ext)) {
      results.push(full);
    }
  }
  results.sort((a, b) => a.localeCompare(b));
  return results;
}

/**
 * Compute short 8-char SHA-256 hex digest for content-addressed filenames.
 */
function shortHash(bufferOrStr) {
  return crypto.createHash('sha256').update(bufferOrStr).digest('hex').slice(0, 8);
}

/**
 * Rebase relative CSS `url(...)` references so files emitted into `assets/dist/css/`
 * resolve identically to their original `assets/css/` locations (e.g. `../fonts/...` -> `../../fonts/...`).
 * Validates that every referenced local asset exists on disk.
 */
function rebaseCssUrls(cssSource, srcAbsPath, distAbsPath) {
  const brokenUrls = [];
  const rebased = cssSource.replace(
    /url\(\s*(['"]?)([^'")]+)\1\s*\)/gi,
    (fullMatch, quote, rawUrl) => {
      const trimmed = rawUrl.trim();
      if (
        !trimmed ||
        trimmed.startsWith('data:') ||
        trimmed.startsWith('#') ||
        trimmed.startsWith('http://') ||
        trimmed.startsWith('https://') ||
        trimmed.startsWith('//') ||
        trimmed.startsWith('/')
      ) {
        return fullMatch;
      }

      const suffixIdx = trimmed.search(/[?#]/);
      const urlPath = suffixIdx >= 0 ? trimmed.slice(0, suffixIdx) : trimmed;
      const suffix = suffixIdx >= 0 ? trimmed.slice(suffixIdx) : '';

      const targetAbs = path.resolve(path.dirname(srcAbsPath), urlPath);
      if (!fs.existsSync(targetAbs)) {
        brokenUrls.push({
          source: path.relative(ASSETS_DIR, srcAbsPath).split(path.sep).join('/'),
          url: trimmed,
          resolved: targetAbs,
        });
        return fullMatch;
      }

      const relFromDist = path.relative(path.dirname(distAbsPath), targetAbs).split(path.sep).join('/');
      const q = quote || '"';
      return `url(${q}${relFromDist}${suffix}${q})`;
    }
  );

  return { css: rebased, brokenUrls };
}

/**
 * Clean stale dist artifacts before rebuilding.
 */
function cleanDistDir() {
  if (fs.existsSync(DIST_DIR)) {
    fs.rmSync(DIST_DIR, { recursive: true, force: true });
  }
  fs.mkdirSync(DIST_JS_DIR, { recursive: true });
  fs.mkdirSync(DIST_CSS_DIR, { recursive: true });
}

async function main() {
  const startedAt = Date.now();
  cleanDistDir();

  const jsFiles = walkFiles(JS_SRC_DIR, '.js');
  const cssFiles = walkFiles(CSS_SRC_DIR, '.css');

  const assetsMap = {};
  const filesMeta = {};
  const allBrokenUrls = [];

  let jsSourceBytes = 0;
  let jsDistBytes = 0;
  let cssSourceBytes = 0;
  let cssDistBytes = 0;

  // 1. Minify JS files
  for (const srcAbs of jsFiles) {
    const relWithinJs = path.relative(JS_SRC_DIR, srcAbs).split(path.sep).join('/');
    const manifestKey = `js/${relWithinJs}`;
    const srcText = fs.readFileSync(srcAbs, 'utf8');
    const srcBytes = Buffer.byteLength(srcText, 'utf8');

    const result = await esbuild.transform(srcText, {
      loader: 'js',
      minify: true,
      target: ['es2019'],
      legalComments: 'none',
      charset: 'utf8',
      sourcefile: manifestKey,
    });

    const outCode = result.code;
    const outBytes = Buffer.byteLength(outCode, 'utf8');
    const hash = shortHash(outCode);

    const parsed = path.posix.parse(relWithinJs);
    const outFileName = `${parsed.name}.${hash}.min.js`;
    const outRelWithinJs = parsed.dir ? `${parsed.dir}/${outFileName}` : outFileName;
    const distAbs = path.join(DIST_JS_DIR, ...outRelWithinJs.split('/'));
    const distManifestVal = `dist/js/${outRelWithinJs}`;

    fs.mkdirSync(path.dirname(distAbs), { recursive: true });
    fs.writeFileSync(distAbs, outCode, 'utf8');

    jsSourceBytes += srcBytes;
    jsDistBytes += outBytes;

    const savingsPct = srcBytes > 0 ? Number((((srcBytes - outBytes) / srcBytes) * 100).toFixed(2)) : 0;
    assetsMap[manifestKey] = distManifestVal;
    filesMeta[manifestKey] = {
      dist: distManifestVal,
      hash,
      source_bytes: srcBytes,
      dist_bytes: outBytes,
      savings_pct: savingsPct,
    };
  }

  // 2. Rebase relative url(...) and minify CSS files
  for (const srcAbs of cssFiles) {
    const relWithinCss = path.relative(CSS_SRC_DIR, srcAbs).split(path.sep).join('/');
    const manifestKey = `css/${relWithinCss}`;
    const srcText = fs.readFileSync(srcAbs, 'utf8');
    const srcBytes = Buffer.byteLength(srcText, 'utf8');

    const parsed = path.posix.parse(relWithinCss);
    // Compute final directory depth first so url(...) rebasing uses exact output dir
    const placeholderDistRel = parsed.dir ? `${parsed.dir}/${parsed.name}.min.css` : `${parsed.name}.min.css`;
    const placeholderDistAbs = path.join(DIST_CSS_DIR, ...placeholderDistRel.split('/'));

    const { css: rebasedCss, brokenUrls } = rebaseCssUrls(srcText, srcAbs, placeholderDistAbs);
    if (brokenUrls.length > 0) {
      allBrokenUrls.push(...brokenUrls);
    }

    const result = await esbuild.transform(rebasedCss, {
      loader: 'css',
      minify: true,
      target: ['chrome90', 'firefox90', 'safari14'],
      legalComments: 'none',
      charset: 'utf8',
      sourcefile: manifestKey,
    });

    const outCode = result.code;
    const outBytes = Buffer.byteLength(outCode, 'utf8');
    const hash = shortHash(outCode);

    const outFileName = `${parsed.name}.${hash}.min.css`;
    const outRelWithinCss = parsed.dir ? `${parsed.dir}/${outFileName}` : outFileName;
    const distAbs = path.join(DIST_CSS_DIR, ...outRelWithinCss.split('/'));
    const distManifestVal = `dist/css/${outRelWithinCss}`;

    fs.mkdirSync(path.dirname(distAbs), { recursive: true });
    fs.writeFileSync(distAbs, outCode, 'utf8');

    cssSourceBytes += srcBytes;
    cssDistBytes += outBytes;

    const savingsPct = srcBytes > 0 ? Number((((srcBytes - outBytes) / srcBytes) * 100).toFixed(2)) : 0;
    assetsMap[manifestKey] = distManifestVal;
    filesMeta[manifestKey] = {
      dist: distManifestVal,
      hash,
      source_bytes: srcBytes,
      dist_bytes: outBytes,
      savings_pct: savingsPct,
    };
  }

  if (allBrokenUrls.length > 0) {
    console.error('ERROR: Broken relative CSS url(...) references detected:');
    for (const item of allBrokenUrls) {
      console.error(`  - ${item.source}: url(${item.url}) -> missing ${item.resolved}`);
    }
    process.exit(1);
  }

  const totalSourceBytes = jsSourceBytes + cssSourceBytes;
  const totalDistBytes = jsDistBytes + cssDistBytes;
  const savedBytes = totalSourceBytes - totalDistBytes;
  const savingsPct = totalSourceBytes > 0 ? Number(((savedBytes / totalSourceBytes) * 100).toFixed(2)) : 0;
  const builtAt = new Date().toISOString();
  const durationMs = Date.now() - startedAt;

  const manifest = {
    version: 1,
    builder: 'esbuild',
    esbuild_version: esbuild.version,
    built_at: builtAt,
    source_bytes: totalSourceBytes,
    dist_bytes: totalDistBytes,
    saved_bytes: savedBytes,
    savings_pct: savingsPct,
    stats: {
      files_count: jsFiles.length + cssFiles.length,
      js_count: jsFiles.length,
      css_count: cssFiles.length,
      source_bytes: totalSourceBytes,
      dist_bytes: totalDistBytes,
      saved_bytes: savedBytes,
      savings_pct: savingsPct,
      js_source_bytes: jsSourceBytes,
      js_dist_bytes: jsDistBytes,
      js_savings_pct: jsSourceBytes > 0 ? Number((((jsSourceBytes - jsDistBytes) / jsSourceBytes) * 100).toFixed(2)) : 0,
      css_source_bytes: cssSourceBytes,
      css_dist_bytes: cssDistBytes,
      css_savings_pct: cssSourceBytes > 0 ? Number((((cssSourceBytes - cssDistBytes) / cssSourceBytes) * 100).toFixed(2)) : 0,
      duration_ms: durationMs,
    },
    assets: assetsMap,
    files: filesMeta,
  };

  fs.writeFileSync(MANIFEST_PATH, JSON.stringify(manifest, null, 2) + '\n', 'utf8');

  console.log(`CNM Asset Build Complete (esbuild ${esbuild.version}) in ${durationMs}ms`);
  console.log(
    `  JS  (${jsFiles.length} files): ${jsSourceBytes.toLocaleString()} B -> ${jsDistBytes.toLocaleString()} B (-${manifest.stats.js_savings_pct}%)`
  );
  console.log(
    `  CSS (${cssFiles.length} files): ${cssSourceBytes.toLocaleString()} B -> ${cssDistBytes.toLocaleString()} B (-${manifest.stats.css_savings_pct}%)`
  );
  console.log(
    `  TOTAL (${manifest.stats.files_count} files): ${totalSourceBytes.toLocaleString()} B -> ${totalDistBytes.toLocaleString()} B (-${savingsPct}%, saved ${savedBytes.toLocaleString()} B)`
  );
  console.log(`  Manifest: ${path.relative(REPO_ROOT, MANIFEST_PATH)}`);
}

main().catch((err) => {
  console.error('Asset build failed:', err);
  process.exit(1);
});
