# KaphongERP SIT security hardening and deployment compatibility

15 December 2026 · `feature/hr-attendance` · base `22dc5ad10fcc517a7c78caedb7838911f435ede3`

> Historical results for `60e44de`. The [Laravel 13 and Livewire 4 migration](LARAVEL-13-LIVEWIRE-4-MIGRATION.md) supersedes the dependency findings, test counts and release recommendation below.

## Executive summary

**BLOCKED — hold controlled SIT deployment.** The critical Livewire issue is fixed. Application logs no longer include the identified credential payloads, the frontend builds from the lockfile, and the focused HR and security suites pass. Composer still reports 35 advisories in Laravel 11, including three high severity findings. The [Laravel support table](https://laravel.com/docs/11.x/releases#support-policy) lists 12 March 2026 as the end of security fixes for 11.x. Plan a separately approved supported-major upgrade, resolve or explicitly assess the remaining advisories, triage the baseline test failures and validate the Ubuntu image before release.

No deployment, remote push, external infrastructure update, existing database migration or physical attendance operation was performed. The only pre-existing source edit was removal of the PostCSS Tailwind plugin. This commit preserves and includes that requested change.

## Findings and dependency review

| Status | Finding | Result |
| --- | --- | --- |
| FIXED | Livewire 3.5.19 allowed unsafe property hydration | 3.8.15 was the highest stable 3.x from Composer. Its Illuminate constraints include 11.x. The minimum is now `^3.8.15`. All six tracked browser assets were republished and matched the installed distribution by SHA-256. |
| FIXED | Credential and upload diagnostics | Removed full input, raw passwords, hashes, confirmations, headers, cookies, session IDs, CSRF data, uploaded images, response bodies and exception strings from the affected logging paths. |
| FIXED | Session and account controls | Manager reset requires `menu.user_management` in HTTP and Livewire. Self-service password change retains current-password verification. Expired sessions stop before the action. The five-minute forced-change rule also guards the submission route. |
| FIXED | Employee detail retained a previously loaded model | Locked IDs and fresh branch checks protect subsequent detail and edit requests. Only managers load account choices. Invalid employee photos are rejected. |
| FIXED | Obsolete PostCSS registration | The committed base required an absent plugin. The working copy had already removed it. Bootstrap, custom CSS and Autoprefixer remain. |
| PARTIALLY FIXED | Composer security backlog | 104 advisories on 17 packages fell to 35 on one. No Livewire advisory remains. |
| FIXED | Frontend dependency advisories | Compatible lockfile updates cleared npm audit without a forced or major Vite upgrade. |
| VERIFIED | Automated HR workflows and browser checks | See the test matrix. |
| PARTIALLY FIXED | Linux and Docker compatibility | Local boot, cache, scheduler and queue checks passed. Ubuntu PHP-FPM, MySQL and external reverse proxy operation await SIT verification. |
| REQUIRES INFRASTRUCTURE CHANGE | Runtime ownership, origin-key map and trusted forwarding | Confirm mount permissions, proxy settings and Nginx map sizing before rollout. |
| NOT APPLICABLE | Hardware acceptance and employee restoration | Physical access was excluded. The employee directory implements soft deletion with no restore action. Device restoration is separate and was exercised with synthetic records. |

### Composer versions

The first `composer validate` passed. Normal resolution blocked every 11.x release. A single targeted update used `--no-blocking` with minimal transitive changes for the 17 affected packages after a dry run. No advisory exclusion or disabled policy was saved. The constraint and lock hash were synchronized. Final `composer validate` and `composer install --no-dev --dry-run --no-scripts` passed. Use the committed lockfile for deployment.

| Initially affected package | Before | After | Status |
| --- | --- | --- | --- |
| livewire/livewire | 3.5.19 | 3.8.15 | FIXED |
| laravel/framework | 11.40.0 | 11.57.2 | PARTIALLY FIXED |
| guzzlehttp/guzzle | 7.9.2 | 7.18.0 | FIXED |
| guzzlehttp/psr7 | 2.7.0 | 2.13.7 | FIXED |
| laravel/pint | 1.20.0 | 1.32.4 | FIXED |
| league/commonmark | 2.6.1 | 2.10.12 | FIXED |
| league/flysystem | 3.29.1 | 3.36.0 | FIXED |
| nesbot/carbon | 3.8.4 | 3.15.2 | FIXED |
| phpunit/phpunit | 11.5.3 | 11.5.58 | FIXED |
| psy/psysh | 0.12.7 | 0.12.24 | FIXED |
| symfony/http-foundation and symfony/http-kernel | 7.2.2 | 7.4.26 | FIXED |
| symfony/mailer, symfony/routing and symfony/yaml | 7.2.0 | 7.4.26 | FIXED |
| symfony/mime | 7.2.1 | 7.4.26 | FIXED |
| symfony/polyfill-intl-idn | 1.31.0 | 1.43.0 | FIXED |

Composer changed 30 packages and added the required `symfony/polyfill-time` 1.42.0. The lockfile records the supporting changes to Guzzle promises, the Symfony dispatcher, PHP parser, PHPUnit utilities and related test tooling.

**VERIFIED** — [CVE-2025-54068](https://github.com/livewire/livewire/security/advisories/GHSA-29cq-5w36-x7w3) affects versions before 3.6.3 in the affected 3.x range. The installed release also exceeds the fixes for [DOM XSS](https://github.com/livewire/livewire/security/advisories/GHSA-g3hc-697w-wm82), [persistent middleware](https://github.com/livewire/livewire/security/advisories/GHSA-vw9g-2c4c-g767) and [file uploads](https://github.com/livewire/livewire/security/advisories/GHSA-f3cx-396f-7jqp). The [4.x authorization advisory](https://github.com/livewire/livewire/security/advisories/GHSA-mhf7-xp6r-6qrc) is outside this release line.

### Remaining Composer findings

**BLOCKED** — both installed and locked audits flagged only `laravel/framework`. The final audit exits 1. High findings cover numeric validation resource exhaustion, JSON request denial of service and email CRLF injection. User, warehouse and branch email validators now reject line breaks and bound length before email validation. Forwarded host and prefix are ignored. These local mitigations leave the framework findings open. Package-level results do not establish reachability of every affected feature in this ERP.

- **High** (3) [PKSA-7567-ypy7-f3yn](https://github.com/laravel/framework/security/advisories/GHSA-c25c-x5r7-2v5m), [PKSA-273f-gxck-7gpy](https://github.com/laravel/framework/security/advisories/GHSA-8h64-cpq2-9h2g), [PKSA-mdq4-51ck-6kdq](https://github.com/laravel/framework/security/advisories/GHSA-5vg9-5847-vvmq)
- **Medium** (28) [PKSA-t3j2-z489-s8s7](https://github.com/laravel/framework/security/advisories/GHSA-4829-mfp9-g3rr), [PKSA-3hwq-8887-7jyg](https://github.com/laravel/framework/security/advisories/GHSA-mgcq-m6gm-6rf9), [PKSA-5dj2-fd25-jhbd](https://github.com/laravel/framework/security/advisories/GHSA-95r9-r7qm-3h5q), [PKSA-wc5q-4dzj-9kcd](https://github.com/laravel/framework/security/advisories/GHSA-584h-q53v-xhgf), [PKSA-xdzw-wz88-g4fr](https://github.com/laravel/framework/security/advisories/GHSA-ghf7-h74p-xxrm), [PKSA-h3t8-9js4-fnmt](https://github.com/laravel/framework/security/advisories/GHSA-fm9p-5jp3-v552), [PKSA-8xww-thk8-8pd2](https://github.com/laravel/framework/security/advisories/GHSA-c7rh-m4h3-jw44), [PKSA-72qz-99bg-gc1h](https://github.com/laravel/framework/security/advisories/GHSA-jrc9-gpx2-4p3r), [PKSA-9k58-88tz-n56v](https://github.com/laravel/framework/security/advisories/GHSA-w89r-9vfr-qfrm), [PKSA-ckqv-7yzv-gvdp](https://github.com/laravel/framework/security/advisories/GHSA-vfxr-r8f8-gfmp), [PKSA-sr9t-nhyt-2gqs](https://github.com/laravel/framework/security/advisories/GHSA-ch34-gjmh-c4hp), [PKSA-16fm-tg19-kz9f](https://github.com/laravel/framework/security/advisories/GHSA-h84h-g58v-xg2h), [PKSA-4zx3-v5y3-4kd2](https://github.com/laravel/framework/security/advisories/GHSA-hxc4-wvjf-r59p), [PKSA-c3qv-pyjx-rn63](https://github.com/laravel/framework/security/advisories/GHSA-hv67-wfqj-w9xv), [PKSA-zqv1-wb2k-m778](https://github.com/laravel/framework/security/advisories/GHSA-cgwv-q695-mj8g), [PKSA-nrwf-drgv-dtyn](https://github.com/laravel/framework/security/advisories/GHSA-wwq3-m3j5-wv66), [PKSA-3x2y-3rbt-8qtd](https://github.com/laravel/framework/security/advisories/GHSA-9966-43cq-4mpr), [PKSA-2jm5-zg8t-gmsk](https://github.com/laravel/framework/security/advisories/GHSA-559m-v249-7qw2), [PKSA-qvhs-ry2j-51w5](https://github.com/laravel/framework/security/advisories/GHSA-6pxv-c29g-cc5h), [PKSA-nbbk-znnv-3y2b](https://github.com/laravel/framework/security/advisories/GHSA-cq3g-fj94-c8p3), [PKSA-ttj4-387d-f4dg](https://github.com/laravel/framework/security/advisories/GHSA-v5ch-g375-82r6), [PKSA-z7tc-rpn4-1cc2](https://github.com/laravel/framework/security/advisories/GHSA-6rv8-qj5v-p8ch), [PKSA-6gnv-zb3x-x4nv](https://github.com/laravel/framework/security/advisories/GHSA-f3ph-5p6j-34xr), [PKSA-xggw-63vc-6cjz](https://github.com/laravel/framework/security/advisories/GHSA-cvfq-f547-rv2g), [PKSA-7fhc-d1t3-wccc](https://github.com/laravel/framework/security/advisories/GHSA-h2hg-mfj4-rg7q), [PKSA-4wqj-2k6d-zyg3](https://github.com/laravel/framework/security/advisories/GHSA-gvpq-g4gw-8p4x), [PKSA-gzfy-jkc7-87gz](https://github.com/laravel/framework/security/advisories/GHSA-hmj2-jgmw-v4m4), [PKSA-m5cs-t1y6-qpcs](https://github.com/laravel/framework/security/advisories/GHSA-crmm-hgp2-wgrp)
- **Low** (4) [PKSA-sgm8-1xcp-bj7c](https://github.com/laravel/framework/security/advisories/GHSA-ww2c-pqp9-rvrq), [PKSA-zz6c-99qn-3hnd](https://github.com/laravel/framework/security/advisories/GHSA-5xc4-gpwg-p8wq), [PKSA-yxbx-3c9s-cjt9](https://github.com/laravel/framework/security/advisories/GHSA-63hm-g96r-2m2q), [PKSA-d5tc-s1qs-h781](https://github.com/laravel/framework/security/advisories/GHSA-jh5r-qr3c-85q8)

### Frontend

**VERIFIED** — Vite reads `resources/css/app.css` and `resources/js/app.js`. The ERP loads Bootstrap styling and uses custom CSS. There are no Tailwind directives or required Tailwind dependency, and no second PostCSS configuration. The existing one-line edit leaves the declared Autoprefixer plugin. No Docker source patch is needed. The preflight build passed on the edited tree. The original SIT build failure comes from the base configuration and deployment report.

The initial clean install reported 13 vulnerabilities including two critical findings. A separate audit also listed YAML. `npm audit fix --package-lock-only --ignore-scripts` stayed within package constraints. Key changes include Vite 6.0.11 → 6.4.6, Axios 1.7.9 → 1.22.0, PostCSS 8.5.1 → 8.5.35, esbuild 0.24.2 → 0.25.12 and Rollup 4.32.0 → 4.71.0. Autoprefixer remains 10.4.20. The lock retains Linux x64 and arm64 binaries. npm 12 warned that esbuild's install script was blocked. The clean build succeeded using installed binaries with no local exception.

## Logging, authentication and attendance

**FIXED** — authentication records outcomes and numeric IDs where useful. Failed credential redirects flash only the username. Validation excludes sensitive fields from old input. Laravel exception reporting records the type, source filename and line, omitting messages, nested exceptions and traces that may contain query bindings or credentials. This intentionally reduces debugging detail. Profile and language scripts no longer print tokens, image content or response headers. Avatar and signature inputs must be supported raster image data with matching image headers, capped at 5 MiB. Existing historical logs were untouched.

**VERIFIED** — the review covered application logging calls, middleware, controllers, Livewire, scheduled commands, HR jobs and the device transport. Spatie permissions and forced-password middleware persist across applicable Livewire requests. HR uses explicit branch grants, scoped employee and attendance queries, action checks, explicit field lists and bound filters. Attendance queries exclude days with inaccessible sources. Report export checks both report and export rights. Photos are served through an authorized private route. Enrollment uses the validated file. Device credentials are encrypted and hidden. Push authentication checks the configured source network and token digest, with throttling and size limits. Leave URL tokens disabled. Queue messages carry identifiers and ranges. The attendance job rechecks manual permissions, uses four attempts with 30/90/270 second backoff and a 570-second timeout below the 720-second reservation. Locks, checkpoints and unique events protect retries and replays.

## Regression evidence

Local Windows runtime used PHP 8.3.36, Composer 2.10.3, Node 22.23.4 and npm 12.2.3. PHPUnit used SQLite in memory. The browser and deployment checks used dedicated temporary SQLite files. No SIT database, production data, physical device or live polling was used.

| Status | Check | Observed result |
| --- | --- | --- |
| VERIFIED | Baseline `php artisan test --compact` | 118 passed, 38 failed, 689 assertions. |
| PARTIALLY FIXED | Final `php artisan test --compact` | 128 passed, 37 failed, 787 assertions. All remaining failing test names occurred at baseline. |
| VERIFIED | `php vendor/phpunit/phpunit/phpunit tests/Feature/Hr tests/Unit/Hr tests/Feature/SecurityHardeningTest.php` | 66 tests, 593 assertions passed. Includes debug-level log event capture, login, logout, CSRF and session data handling, account creation and password reset permissions, uploads, proxy trust, HR authorization, attendance, replay, queue retry and scheduling. |
| VERIFIED | User regression | User Livewire suite passed with an authorized fixture. The CSRF test now exercises the web middleware and asserts 419 and guest status. Legacy PHPUnit annotation deprecations remain. |
| VERIFIED | Edge and Playwright synthetic fixture | Two smoke runs passed on localhost. Seven HR pages at 1920, 1440, 1280, 768 and 390 px, employee search and add/edit, organization, device UI, queue controls, correction history, reports, CSV, print and viewer restrictions. Browser runs used database sessions. Device actions used test data without a physical worker. |
| VERIFIED | `npm ci`, `npm run build`, `npm audit` | Final clean install and build passed. Audit reported zero vulnerabilities. |
| VERIFIED | Fresh initialization and cache lifecycle | Disposable database-backed cache, queue and session configuration. Migration, `optimize:clear`, `config:cache`, `route:cache`, `view:cache`, `schedule:list`, empty database worker and final `optimize:clear` exited 0. Isolated cache filenames preserved development configuration. |
| VERIFIED | Static checks | PHP syntax, focused Pint, Git whitespace checks and literal class/view path case comparison passed. Removed the redundant PSR-4-invalid middleware copy. |
| BLOCKED | Native Ubuntu Docker Compose and MySQL acceptance | Docker CLI unavailable on this workstation. Non-root execution, bind mounts, storage symlink creation, Linux native binary loading and HTTPS through the SIT proxy require environment verification. |

**BLOCKED** — remaining test failures are 23 ProductModel, six InventoryService, four ProductService, two ForcePasswordChangeMiddleware, one UserController and one feature ExampleTest. Representative product and inventory fixtures fail foreign keys. Product service assertions return false. Guest requests redirect where legacy tests expect success or pass-through. The warning text differs from the legacy expectation. The forced reset test expects current-password verification while the existing forced-change form only submits the new password and confirmation. This flow still relies on the authenticated session. Resolve that policy separately. The ordinary self-service form checks the current password.

## Infrastructure and release procedure

**REQUIRES INFRASTRUCTURE CHANGE** — operations should confirm these controls in the SIT image and host configuration.

1. Run PHP-FPM, CLI deployment tasks, workers and scheduler with compatible non-root UID/GID access to `storage` and `bootstrap/cache`, including mounted subdirectories for logs, framework views, sessions and cache. Pre-create directories with owner or group write access. Keep code read-only to PHP and private photos outside the web root. Avoid world-writable permissions.
2. Serve only `public`. Permit PHP execution only for the front controller. Deny standalone PHP under bundled editor and upload asset directories. Allow the public storage link only to `storage/app/public`. Confirm the link resolves inside both web and PHP containers.
3. Confirm Nginx map bucket sizing fits the configured origin key and run its configuration test before a reload. Restrict accepted hosts. Strip and rebuild forwarded headers at the trusted edge. Configure `TRUSTED_PROXIES` with only the immediate trusted proxy addresses or CIDRs and validate client IP handling for push allowlists. Keep HTTPS, secure session cookies, bounded request sizes and rate limits. Prevent secrets from entering access logs.
4. Treat historical debug logs as potentially sensitive. Restrict copies and backups, investigate exposure, rotate affected credentials and invalidate exposed sessions through the approved incident process. No credentials were rotated here.

### Controlled deployment after blockers are addressed

1. Back up the database, private storage, application key and current release artifacts securely. Build an immutable PHP 8.3 image with required extensions and the committed lockfiles. Run `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`, `npm ci` and `npm run build` in the appropriate stages. Include dev dependencies for the frontend build. Ship the compiled assets and matching published Livewire files. Run both audits again.
2. Inject runtime secrets outside Git. Preserve `APP_KEY` for encrypted device credentials. Set `APP_DEBUG=false`, the HTTPS SIT app URL, `SESSION_SECURE_COOKIE=true`, database session/cache/queue settings, proxy addresses and `HR_ATTENDANCE_SCHEDULE=false`. Keep device workers and streams stopped. Do not embed cached runtime secrets in image layers.
3. Use a single migrator with uncached configuration. On an empty database, run `CACHE_STORE=array php artisan migrate --force` before database cache locks or cache clearing. Avoid isolated migration locking until cache tables exist. Confirm sessions, cache, cache_locks, jobs and failed_jobs tables. Restore the intended shared database cache for normal execution.
4. Create the public storage link with `php artisan storage:link` if missing. Run `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache` and `php artisan schedule:list` under the runtime identity. Refresh long-running processes. Supervise normal queue workers and invoke `php artisan schedule:run` once a minute on one scheduler. Keep attendance queues inactive until separately authorized.
5. Check health, redirects, secure cookies, CSRF, login/logout, Livewire asset delivery and updates, role denials, private images, attendance reports and queue health with synthetic accounts. Verify log privacy without printing sensitive request data.

### Rollback

Stop new traffic and drain affected workers. Revert the image and matching frontend bundle together, rebuild caches and restart processes with the same key and storage. This change adds no schema migration. Avoid destructive database rollback. The original SIT revision reintroduces critical Livewire and logging defects. Keep it isolated if emergency rollback is unavoidable and prefer a corrected forward release.

## Files and final diff

The final diff contains 37 files with 10,361 insertions and 4,476 deletions including this report. Six generated Livewire assets and two lockfiles account for most lines. Use `git diff --stat 22dc5ad HEAD` for the complete release diff.

- `app/Http/Controllers/BranchController.php`
- `app/Http/Controllers/Hr/DevicePeopleController.php`
- `app/Http/Controllers/LanguageController.php`
- `app/Http/Controllers/UserController.php`
- `app/Http/Controllers/WarehouseController.php`
- `app/Http/Middleware/EnsureTokenIsValid-.php`
- `app/Http/Middleware/EnsureTokenIsValid.php`
- `app/Http/Middleware/ForcePasswordChange.php`
- `app/Livewire/BaseListComponent.php`
- `app/Livewire/Branch/BranchDetail.php`
- `app/Livewire/Hr/EmployeeDetail.php`
- `app/Livewire/Hr/EmployeeDirectory.php`
- `app/Livewire/User/UserProfile.php`
- `app/Providers/AppServiceProvider.php`
- `app/Rules/ProfileImage.php`
- `app/Services/ValidationRulesService.php`
- `bootstrap/app.php`
- `config/trustedproxy.php`
- `composer.json`
- `composer.lock`
- `package-lock.json`
- `postcss.config.js`
- `public/vendor/livewire/livewire.esm.js`
- `public/vendor/livewire/livewire.esm.js.map`
- `public/vendor/livewire/livewire.js`
- `public/vendor/livewire/livewire.min.js`
- `public/vendor/livewire/livewire.min.js.map`
- `public/vendor/livewire/manifest.json`
- `resources/views/includes/global_scripts.blade.php`
- `resources/views/livewire/user/user-profile.blade.php`
- `resources/views/sidebar/panal_profile.blade.php`
- `routes/web.php`
- `tests/Feature/Hr/OrganizationEmployeeTest.php`
- `tests/Feature/SecurityHardeningTest.php`
- `tests/Unit/UserControllerTest.php`
- `tests/Unit/UserLivewireTest.php`
- `docs/SIT-SECURITY-HARDENING-REPORT.md`
