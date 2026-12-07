# CNM Student Dashboard — Staging & Production Cutover Runbook

> **Target Plugin Release:** `cnm-dashboard-v8.31.0-staging.zip`  
> **Target Schema Version:** `8.31.0` (`wp_cnm_entity_meta`, `wp_cnm_cbt_tests`, `wp_cnm_cbt_questions`, `wp_cnm_cbt_attempts`, `wp_cnm_cbt_responses`, `wp_cnm_notifications`, `wp_cnm_consent_logs`)  
> **Pre-Release Local Checkpoint Commits:** `e9aad6d` → `1e169e0` → `c7eb9b8` → `714c36f` → *Staging Readiness Release*

---

## 1. Pre-Cutover Backup & Package Verification

1. **Generate the clean plugin archive locally (never includes `node_modules/`, `tests/`, `scratch/`, `wp-config.php`, `.env*`, or `founder_evidence/`):**
   ```powershell
   npm run package:staging
   ```
   Output artifacts in `releases/` (gitignored):
   - `releases/cnm-dashboard-v8.31.0-staging.zip`
   - `releases/cnm-dashboard-v8.31.0-staging.zip.sha256`

2. **Verify integrity on the target host before extracting:**
   ```bash
   sha256sum -c cnm-dashboard-v8.31.0-staging.zip.sha256
   ```

3. **Backup the target staging/production database & previous plugin directory:**
   ```bash
   wp db export ~/cnm-pre-cutover-$(date +%F-%H%M).sql.gz
   cp -a wp-content/plugins/cnm-dashboard ~/cnm-dashboard-backup-$(date +%F-%H%M)
   ```

---

## 2. Plugin Deployment & Schema `8.31.0` Migration

1. Upload and extract `cnm-dashboard-v8.31.0-staging.zip` into `wp-content/plugins/` (replacing cleanly so stale deleted PHP/JS files are removed).
2. Confirm PHP >= `8.2`, MySQL >= `8.0`, and OpenSSL/Sodium/mbstring extensions are active.
3. Run database migrations & rewrite rules:
   ```bash
   wp plugin activate cnm-dashboard
   wp cnm migrate --dry-run
   wp cnm migrate
   wp rewrite flush
   ```
4. Confirm `_cnm_db_version === 8.31.0` and verify `assets/dist/manifest.json` (`57` minified bundles) is readable by the web server.

---

## 3. Configure Real Staging / Production Secrets (`wp-config.php`)

Never commit real secrets to Git. Prefer host environment variables injected cleanly or paste from the **`/admin/preflight` Missing Constants Snippet Generator** (or [`production-config.example.php`](../app/public/wp-content/plugins/cnm-dashboard/production-config.example.php)) above `/* That's all, stop editing! Happy publishing. */` in the target server's `wp-config.php`:

1. **Core & Encryption:**
   - `WP_ENVIRONMENT_TYPE` (`'staging'` or `'production'`)
   - `CNM_ENCRYPTION_KEY` (32+ random base64 bytes via `openssl rand -base64 32`)
   - `DISABLE_WP_CRON` (`true` once OS cron is installed)
2. **Commerce (Razorpay) & 18% GST Invoicing (SAC `999293`):**
   - `CNM_COMMERCE_GATEWAY_MODE` (`'test'` on staging, `'live'` on production; never `'simulated'`)
   - `CNM_COMMERCE_KEY_ID`, `CNM_COMMERCE_KEY_SECRET`, `CNM_COMMERCE_WEBHOOK_SECRET`
   - `CNM_SUPPLIER_STATE`, `CNM_SUPPLIER_GSTIN`, `CNM_SUPPLIER_LEGAL_NAME`, `CNM_SUPPLIER_PAN`, `CNM_SUPPLIER_ADDRESS`
   - `CNM_SUPPORT_EMAIL`, `CNM_GRIEVANCE_OFFICER_NAME`, `CNM_GRIEVANCE_OFFICER_EMAIL`
3. **Signed Cloud HLS Video Streaming (`cloudflare_stream` | `bunny_stream` | `s3_hls`):**
   - `CNM_MEDIA_PROVIDER`
   - Provider-specific signing key, subdomain/CDN host, account/library ID (see `production-config.example.php` Section 2)
4. **WhatsApp, Transactional OTP & Google OAuth (PKCE S256):**
   - `CNM_WHATSAPP_PROVIDER`, `CNM_WHATSAPP_API_KEY`, `CNM_WHATSAPP_PHONE_ID` (plus `CNM_WATI_ENDPOINT` if using WATI)
   - `CNM_OTP_PROVIDER`, `CNM_OTP_API_KEY`
   - `CNM_GOOGLE_OAUTH_CLIENT_ID`, `CNM_GOOGLE_OAUTH_CLIENT_SECRET`

---

## 4. Strict Readiness Gate (`wp cnm preflight --strict`)

1. Run the fail-closed strict CLI preflight check (must exit `0`):
   ```bash
   wp cnm preflight --strict
   wp cnm preflight --format=json
   ```
2. Verify live HTTP probes & admin console:
   - `GET /healthz` → HTTP `200` (`{"status":"ok"}`)
   - `GET /readyz` → HTTP `200` (`db_connected: true`, `schema_in_sync: true`)
   - Open **`/admin/preflight`** as Administrator → verify **`28/28`** checks green (`READY`).
   - Confirm unauthenticated `GET /wp-json/cnm-dashboard/v1/ops/preflight` returns `401`.

---

## 5. Upload All 35 High-Yield Pilot HD Lecture Videos in 1 Command

Place all recorded `.mp4`/`.mov`/`.mkv`/`.webm` chapter videos (and an optional `manifest.json` mapping `{"filename.mp4": lesson_id}`) into a folder on the server:

1. **Dry-run match preview (reads DB, modifies nothing):**
   ```bash
   wp cnm media upload-pilot-folder /srv/cnm-pilot-videos --mode=cloud --dry-run
   ```
2. **Execute Cloud HLS direct upload (or `--mode=local` for protected origin MP4 storage):**
   ```bash
   wp cnm media upload-pilot-folder /srv/cnm-pilot-videos --mode=cloud --execute
   ```
   *(Single-file override is also supported: `wp cnm media upload-pilot-folder --file=/path/lecture.mp4 --lesson-id=3061 --mode=cloud --execute`.)*
3. **Verify honest readiness flips to `35/35`:**
   - Check **`/admin/courses`** (`#cnmPilotReadinessCard`) or `GET /wp-json/cnm-dashboard/v1/courses/admin/pilot-readiness`.
   - Ensure study PDFs (`35/35`), formula sheets (`35/35`), handbooks (`35/35`), and checkpoints (`35/35`, `65` MCQs) are green alongside `35/35` HD videos.

---

## 6. OS Crontab Setup (Outbox, Commerce Reconciliation & WP-Cron)

Add to the deploy user's crontab (`crontab -e`) when `DISABLE_WP_CRON` is `true`:

```cron
* * * * * cd /var/www/html && wp cnm outbox run --batch-size=50 --lease-duration=300 >> /var/log/cnm-outbox.log 2>&1
*/5 * * * * cd /var/www/html && wp cron event run --due-now >> /var/log/cnm-wp-cron.log 2>&1
*/15 * * * * cd /var/www/html && wp cnm commerce reconcile --limit=50 --execute >> /var/log/cnm-reconcile.log 2>&1
```

---

## 7. Post-Cutover Smoke Checklist & Rollback

- **Smoke Check:** Verify `/plans`, `/login`, `/dashboard/rise/cbt`, `/dashboard/courses/lesson/3061`, `/admin/preflight`, and `/admin/courses` load HTTP `200` with `0` console/404 errors and `assets/dist/*.min.{js,css}` responses.
- **Rollback Plan:**
  1. Put site in brief maintenance mode (`wp maintenance-mode activate`).
  2. Restore previous plugin backup (`rm -rf wp-content/plugins/cnm-dashboard && mv ~/cnm-dashboard-backup-... wp-content/plugins/cnm-dashboard`).
  3. Only if Schema `8.31.0` must be rolled back (rare — `8.31.0` is strictly additive on `wp_cnm_entity_meta`), restore `~/cnm-pre-cutover-*.sql.gz`.
  4. Deactivate maintenance mode (`wp maintenance-mode deactivate`).
