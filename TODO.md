# Valiant Shade Web — Master TODO (merged notes)

> Written: 2026-12-18. Merges and replaces `NOT.md` (Vuexy demo removal), `NOT 2.md` (URL redesign), `NOT 3.md` (full-English migration)
> and `NOT 3 - Optimizations.md` (performance). **No code has been changed yet.**
>
> **Goal: a safe and fast website.** The list is in priority order: security and speed first, then cleanup, then language/URL work.
> Work top to bottom, one item per commit. Run `php artisan test` after each item. Tick the box and write the commit hash.
> Line numbers are from 2026-12-18; if a file changed, search for the quoted code.

## Decisions already made

| # | Topic | Decision |
|---|---|---|
| 1 | Code language | Code is 100% English: names, comments, `__()` keys. Exception: import code keeps the Turkish Google Sheet / Excel headers (`'Görev adı'`, `'Rütbe'`, …) — do not touch imports. |
| 2 | UI language | English source texts + `lang/tr.json`. Turkish stays selectable (language switcher stays). **Default `APP_LOCALE=tr`**, `APP_FALLBACK_LOCALE=en`. |
| 3 | Database content | News, gazette, lore, NPCs, reports: if written in Turkish, stays Turkish. Not translated. |
| 4 | Spelling | **Isonburg** (rename every `Isenburg*`). |
| 5 | URLs | **All URLs English**, including public paths and subdomains. Panel prefix **`/panel`**. Old URLs → 301. |

## Open decisions (answer before the related item)

| # | Question | Item |
|---|---|---|
| D1 | Server: nginx + PHP-FPM (recommended) or Laravel Octane? | 4 |
| D2 | Can Redis be installed on the production server? | 5 |
| D3 | Log retention: HTTP activity 90 d, other audit 365 d, news view logs 30 d, read notifications 90 d — OK? | 9 |
| D4 | Real source for vault history: `financial_ledger` or the new treasury tables? If neither is complete, drop the vault line. | 3 |
| D5 | Keep or delete the `/admin` panel (Vuexy starter kit, only home/page-2)? | 11, 14 |
| D6 | Delete the two identical 1.7 MB logo JPGs (used outside the repo?) | 15 |

---

# 🔴 PRIORITY 1 — Security and correctness

## 1. [ ] Production environment is safe
- Production `.env`: `APP_ENV=production`, `APP_DEBUG=false` (debug pages leak code, SQL, env values), `LOG_LEVEL=warning`.
- Check on `/valiant-shade/app/health`: "Debug Mode" and "Production Environment" must be green.
- Add a commented "production values" block to `.env.example`.

## 2. [ ] Logout only via POST (CSRF)
- There are 3 logout definitions: `/valiant-shade/logout`, `/valiant-shade/auth/logout`, and the main `/logout`. GET logout lets any site log users out with an `<img src>`.
- Keep one: `POST /logout`. Change every logout link to a small form with `@csrf` (navbar dropdown: `navbar-partial.blade.php`).
- `ValiantShadeRouteAuthorization::PUBLIC_ROUTE_NAMES` lists `logout` and `valiant-shade.auth-logout` — update.

## 3. [ ] Dashboard vault chart shows invented data
- `app/ValiantShade/Http/Controllers/dashboard/Analytics.php` lines ~61–88: `$vaultBase = 314250.0;` and `sin()/cos()` "fluctuation". Only today is real.
- Fix (needs D4): start at today's real balance and walk back day by day with one grouped SQL query on the ledger
  (`SELECT DATE(created_at) day, SUM(amount_sp) … GROUP BY day`), or use `balance_after_sp` (last row per day). No reliable history → remove the line.
- ⚠️ `Analytics.php`, `dashboards-analytics.blade.php`, `dashboards-analytics.js` had uncommitted changes on 2026-12-18 — commit/review first.

---

# 🔴 PRIORITY 2 — Speed (biggest wins)

## 4. [ ] Stop serving production with `php artisan serve` (needs D1)
- `ecosystem.config.cjs` runs `php artisan serve --port=9080` under PM2. That is PHP's dev server: **one request at a time**, and it serves the 109 MB of
  `public/static` through PHP with no gzip and no cache headers.
- Stop-gap today: production `.env` `PHP_CLI_SERVER_WORKERS=4` + `pm2 restart ValiantShadeWeb`.
- Real fix (nginx + PHP-FPM):
  1. Copy the main-site nginx config from the server into `deploy/nginx/valiantshade.com.conf` (only `gm.`/`gmh.` configs are in the repo).
  2. `apt install php8.4-fpm` + same extensions as CLI (`php -m`). Pool user = owner of `/var/www/Valiant-Shade-Web`; `storage/` + `bootstrap/cache/` writable.
  3. nginx: `root …/public;` `try_files $uri $uri/ /index.php?$query_string;` `fastcgi_pass unix:/run/php/php8.4-fpm.sock;`
     static: `location ~* ^/static/.*\.(webp|jpg|jpeg|png|svg|ico|css|js|woff2?)$ { expires 30d; }`,
     `location ^~ /static/valiant-shade/build/ { expires 1y; add_header Cache-Control "public, immutable"; }`, `gzip on;` for css/js/json/svg.
     Keep every subdomain `server_name` (domain routing in `bootstrap/app.php` keeps working).
  4. `pm2 delete ValiantShadeWeb && pm2 save`; remove that block from `ecosystem.config.cjs`, keep `ValiantShadeScheduler`.
- Octane alternative: watch per-request state in `AppServiceProvider` (`config(['session.domain'…])`, `URL::forceRootUrl()`).
- Verify: slow page in one tab + home page in another at the same time → no waiting; `curl -I` a build JS file shows `Cache-Control` + gzip.

## 5. [ ] Production cache, opcache and a deploy script (needs D2)
- `.env`: `CACHE_STORE=redis` (or `file`), `SESSION_DRIVER=redis` (or `file`). Today both are `database` → SQL on every request (sessions, Spatie
  permission cache, rate limiters, `Cache::remember`). `QUEUE_CONNECTION=sync` (nothing is queued and there is no worker).
- opcache in FPM: `opcache.enable=1`, `memory_consumption=256`, `max_accelerated_files=30000`, `validate_timestamps=0` (reload FPM on deploy).
  Matters because `config/enums/races.php` is a 1.6 MB PHP array loaded with `require`.
- New `deploy/deploy.sh`: `php artisan down` → `git pull --ff-only` → `composer install --no-dev --optimize-autoloader` → `npm ci && npm run build && npm run build:panels`
  → `rm -f public/static/valiant-shade.hot` → `php artisan migrate --force` → `php artisan optimize` → reload FPM → `php artisan up`.
- Before `php artisan optimize`: run `route:cache` locally (fails on closure routes) and replace `env('SESSION_DOMAIN')` in
  `AppServiceProvider::configureLocalSessionForGazetteSubdomain()` with `config('session.domain')` (`grep -rn "env(" app routes resources/views`).
- Verify: health page "Optimized Application" green; `php artisan about` shows CACHED.

## 6. [ ] Role checks hit the database on every call
- `app/Models/User.php` `hasRole()` (line 274): line 291 `$this->roles()->pluck('slug')` runs a new query each call. `isAdmin()`, `hasPermission()`,
  every `is*Bailiff()` go through it; used 54× / 46× / 15× in panel views (menu + navbar on every page).
- Fix: `$this->loadMissing('roles')->roles->pluck('slug')…`. Same in `getOrderedRolesAttribute()` line 218.
  Call `$this->unsetRelation('roles')` after `assignRole`/`removeRole`/`syncRoles` in `assignGuildRole()`, `removeGuildRole()`, `syncGuildRoles()`.
- Optional: `$user->loadMissing('roles')` in `EnsureValiantShadePanelAccess::handle()`.
- Verify: count queries on the dashboard before/after (`DB::listen` → log); menu identical for Admin / Bailiff / Player; role change still applies.

## 7. [ ] Menu JSON read for every Blade view
- `app/ValiantShade/Providers/ValiantShadeServiceProvider.php` lines 39–48: `View::composer('valiant-shade.*', …)` reads + decodes 2 JSON files and re-runs
  `configureValiantShadeVite()` for **every** view/partial. Only `layouts/sections/menu/verticalMenu.blade.php` and `horizontalMenu.blade.php` use `$menuData`.
- Fix: register the composer only for those two views and keep the decoded data in a `static` variable; drop the inner `configureValiantShadeVite()` call
  (already called in `boot()`; check `AdminServiceProvider` doesn't change the Vite build dir mid-request).

## 8. [ ] Dashboard and inventory queries
- `Analytics.php` lines 31–40: loads all inventory items of 30 days as models and sums in PHP → one `selectRaw('DATE(created_at) day, COUNT(*), SUM(total_price), SUM(market_value)')->groupBy('day')`
  (watch time zone: `Europe/Istanbul`).
- `InventoryService::getMetrics()` (line 634) loads the whole inventory; called by the dashboard and 9× in `Inventory.php` (after every change).
  Cache it (`Cache::remember` with a version key bumped by every inventory/vault write) or use SQL `SUM` if `InventoryCalculationService` only sums.
- `NewsController::getActiveNews()` (line 676) has no limit → add `$limit` for the dashboard. `pendingSpellRequests` (Analytics line 110) → `limit(20)`.

## 9. [ ] Cleanup schedule for growing tables (privacy too) — needs D3
- `activity_log`: `clean_after_days` = 365 but `activitylog:clean` is never scheduled. `news_view_logs`: one row per article view with IP + user agent, never deleted.
  `notifications`: never deleted.
- `routes/console.php`: `Schedule::command('activitylog:clean')->dailyAt('03:30')…`, plus `activitylog:clean http --days=90`, and `Schedule::command('model:prune')->dailyAt('03:45')…`.
- `app/Models/NewsViewLog.php`: `MassPrunable` + `prunable()` → older than 30 days (must stay > `news.view_throttle_hours`).
- Notifications: prune read ones older than 90 days.

---

# 🟠 PRIORITY 3 — Remove dead code (smaller attack surface, less work later)

## 10. [ ] Small cleanups
- `LocaleMiddleware` registered twice: `bootstrap/app.php:44` and `ValiantShadeServiceProvider.php:52` → remove the provider one (middleware stays; Turkish is selectable).
- Delete `app/ValiantShade/Jobs/SyncAdventurerRosterJob.php` (never dispatched) and root `test_encoding.php`.
- Duplicate `$loadEnum` closures in `CharacterSheet.php` (~22) and `UserProfile.php` (~47) → move into `PathfinderCatalog` with a static cache.
- `FeatsListController.php` lines 49/52, 106/109, 194/197 `require config_path('enums/races.php'|'classes.php')` → use `PathfinderCatalog`.
- Optional: 7 copy-pasted rate limiters in `AppServiceProvider` → one helper (keep `book-keeping` separate); `composer.json` name/description.

## 11. [ ] Remove the Vuexy demo (`/demo-vuexy`) — ~1,650 files, ~46 MB
**Before deleting, edit (or the app breaks):**
- `bootstrap/providers.php`: remove `use DemoVuexy\Providers\DemoVuexyServiceProvider;` and `DemoVuexyServiceProvider::class,`.
- `composer.json`: remove `"DemoVuexy\\": "app/DemoVuexy/",` → `composer dump-autoload`.
- `package.json`: remove `build:demo-vuexy`, `dev:demo-vuexy`; remove `npm run build:demo-vuexy &&` from `build:panels`.
- `app/Models/User.php` (~line 160): remove the `if (request()->is('demo-vuexy*')) { … }` block.
- Tests: delete `test_demo_vuexy_remains_untouched`, `test_demo_vuexy_renders_for_authenticated_user` (`tests/Feature/ValiantShadeTest.php`) and the demo part of
  `test_valiant_shade_and_demo_vuexy_images_are_completely_isolated` (`tests/Feature/ValiantShadeAuthTest.php`).
- `.gitignore`: optional, remove `/public/static/demo-vuexy/build` and `/public/static/demo-vuexy.hot`.
- `config/demo-vuexy.php`, `config/demo-vuexy-variables.php`: delete with the rest (check nothing else reads them).

**Fix the Valiant Shade layout's asset path:**
- `resources/views/valiant-shade/layouts/commonMaster.blade.php` line 38: `data-assets-path="{{ asset('/static/demo-vuexy/assets') . '/' }}"` →
  `asset('/static/valiant-shade/assets')`. The JSON files the panel JS loads exist identically under `public/static/valiant-shade/assets/json/`.

**Images Valiant Shade still loads from `public/static/demo-vuexy/assets/img/`** (copy to `public/static/valiant-shade/assets/img/` + update paths,
or delete the pages that use them — most are demo pages removed in item 12):
- `avatars/1,2,3,4,5,6,7,8,9,10,12,13,15.png`, `pages/profile-banner.png`, `icons/brands/*` (also loaded dynamically by `pages-profile.js`, `app-user-view-account.js`),
  `icons/misc/pdf.png`, `icons/payments/{american-express,master-card,visa}-img.png`,
  `front-pages/backgrounds/footer-bg.png`, `front-pages/landing-page/{apple,google-play}-icon.png`, `front-pages/misc/nav-item-col-img.png`.
- Used in: `dashboard/dashboards-crm.blade.php`, `pages/pages-profile-{user,teams,projects,connections}.blade.php`,
  `layouts/sections/footer/footer-front.blade.php`, `layouts/sections/navbar/navbar-front.blade.php`.

**Then delete:** `app/DemoVuexy/`, `resources/demo-vuexy/`, `resources/views/demo-vuexy/`, `resources/menu/demo-vuexy/`, `public/static/demo-vuexy/`,
`routes/demo-vuexy.php`, `vite.demo-vuexy.config.js`, `vite.demo-vuexy.icons.plugin.js`, `scripts/fix-vuexy-partials.php`, `scripts/fix-vuexy-vite-paths.php`.

**Then:** `composer dump-autoload` → `php artisan optimize:clear` → `npm run build:panels` → `php artisan test`.

## 12. [ ] Delete dead routes and fix broken links
- Delete routes: `GET /valiant-shade/groupName/icsayfa` (`routeName`, test route), `/dashboard/analytics` (same as `/valiant-shade/`), `/dashboard/crm` (Vuexy demo, fake data),
  `/pages/profile-teams`, `/pages/profile-projects`, `/pages/profile-connections` (demo tabs) + their views and demo JS (`dashboards-crm.js`, `cards-advance.js` if unused).
- If D5 = delete: `/admin`, `/admin/page-2`, `/admin/pages/misc-error`, `/admin/auth/*`, `app/Providers/AdminServiceProvider.php`, `resources/admin`, `resources/views/admin`,
  `vite.admin*.js`, `build:admin` script.
- Broken links (404, no route): `/valiant-shade/auth/login-cover`, `/auth/forgot-password-basic`, `/auth/verify-email-basic`, `/auth/verify-email-cover`, `/auth/two-steps-cover`,
  `/pages/misc-error`, `/pages/misc-under-maintenance`, `/pages/misc-not-authorized`, `/pages/misc-comingsoon`, `/pages/faq`, `/valiant-shade/gods-pantheon`.
  In: `auth-login-basic.blade.php`, `navbar-partial.blade.php`, `navbar-front.blade.php`, `footer-front.blade.php`.
- Leftover demo media URLs (`https://cdn.plyr.io/static/demo/...`) → remove.
- Other Vuexy leftovers still built by Vite: ecommerce / kanban / logistics / academy demo JS in `resources/valiant-shade/assets/js/` and `resources/admin/assets/js/`,
  demo JSON in `public/static/valiant-shade/assets/json/` → check usage, delete.

---

# 🟡 PRIORITY 4 — Page weight

## 13. [ ] Character sheet embeds MBs of catalog data in the HTML
- `CharacterSheet.php` lines 34–36: `$progressions = $pfClasses;` (exact copy) + `$saves`, `$classSkills` derived from it. All emitted with `@json` in
  `pages-character-sheet.blade.php` lines 1789–1798 → class catalog in the HTML twice, plus race traits (`races.php` 1.6 MB source), armors, save items. Never cached by the browser.
- Step 1: emit `classes` once; in JS `progressions: pfClasses`, derive `saves` / `classSkills` from it (keep the same shape: object vs array). Compare old/new with `JSON.stringify`.
- Step 2: `php artisan pathfinder:export-catalog` → `public/static/valiant-shade/catalog/pathfinder.<hash>.json`, run in deploy, page does `fetch()`; cached for a year.
- Also check `profile-character-details.blade.php` (~660 `json_encode($charactersData)`) and `modal-create-character.blade.php`.

## 14. [ ] Fonts
- `valiant-shade/layouts/sections/styles.blade.php:6` and `stylesFront.blade.php:6` load Public Sans in 10 variants (300–700 × normal/italic). Use only what is used
  (likely `wght@400;500;600;700`, no italic) → 4 files.
- Admin `styles.blade.php:6` / `stylesFront.blade.php:6`: typo `&ampdisplay=swap` → `display=swap` not applied (only if admin stays, D5).
- Later: self-host fonts (no Google request, better for KVKK/GDPR).

## 15. [ ] Images (needs D6)
- `branding/valiant-shade-logo.jpg` and `branding/Valiant_Shade_Logo.jpg`: byte-identical 1.7 MB, no reference in the repo → delete.
- `world/valiant-shade-arazi-hd.jpg` 3.4 MB → WebP/AVIF. Gazette images ~1 MB each.
- `images:webp` (`app/Console/Commands/ConvertImagesToWebp.php`) makes WebP copies but doesn't resize → add `--max-width=1600 --quality=80` (~1 MB → ~150 KB).
- Make sure views serve the `.webp`; or nginx `map $http_accept $webp_suffix` + `try_files $uri$webp_suffix $uri` (match the real copy naming in `WebpImage`).
- `GazetteImageLibrary::catalog()` globs 4 folders on every call → cache, clear on upload/delete.
- `loading="lazy"` + `width`/`height` on large below-the-fold images.

---

# 🟡 PRIORITY 5 — Full-English code (decisions 1–4)

Scan totals: ~240 files / ~2,980 lines with Turkish characters (~270 are comments); `tr.json` 2,474 keys vs `en.json` 2,200 (274 missing);
103 Turkish source keys; 46 case-duplicate keys in `en.json`; ~420 Turkish `assertSee` lines in 17 test files.
Method everywhere: code says `__('English text')`, `tr.json` holds the Turkish. With Turkish selected the screen must look exactly like today.

## 16. [ ] Language files
- `.env` / `.env.example`: `APP_LOCALE=tr`, `APP_FALLBACK_LOCALE=en`.
- `en.json`: turn the 103 Turkish keys into English keys (Turkish text moves to `tr.json` as the value; update the callers), add the 274 missing keys, merge the 46 duplicates.
- Add a test / artisan check: `en.json` and `tr.json` have identical keys, no Turkish `__()` keys in code.

## 17. [ ] Turkish values stored in the database → enum + data migration (one PR, with tests)
- Ranks `Üye`, `Kıdemli`, `Uzman`, `Aday`, `Temsilci`, `Margrave (U)` (+ `uye`, `kidemli`) compared in `Character.php:111-116`, `CharacterProfile.php:271`, `PlayerXp.php:86-88`,
  `Services/CharacterXpService.php:73-175`, `ExpertPoolService.php`, `Treasury/TreasurySheetParser.php` → enum `member/senior/expert/candidate/representative/…`, shown with `__()`.
  **Imports read Turkish ranks from sheets — keep a Turkish → enum mapping there.** Check `CompleteMasterSeeder.php` and real production values first.
- Defaults: vault name `Ana Lonca Kasası` (migration `2026_09_28_000017_1_…:18`) → `Main Guild Vault`; gazette `İlk sayı` (`2026_11_09_000001_…:15`) → `First issue`;
  portal `Geçit` (`2026_03_24_000002_…:59`) → `Gateway`; gazette category key `lonca` (`config/gazette.php:128`; check if stored in `news.category`) → `guild`.

## 18. [ ] User-facing Turkish strings → `__('English')` + `tr.json` (page by page, one commit per page, tests updated in the same commit)
Order: a → b → c → d.
- a. `$isTr ? 'TR' : 'EN'` pattern: `QuestBoardService.php` (**293**), `profile-character-details.blade.php` (9), `NewsController.php` (3), `pages-account-settings-account.blade.php` (2),
  `navbar-partial.blade.php` (1), `partials/quest-reports-list.blade.php` (1).
- b. Errors / flash / validation messages (~109 lines): `QuestReportService.php` (32), `Api/PublicNewsController.php` (18), `GuildNewsController.php` (10), `Web/GodsPageController.php` (6),
  `InventoryService.php`, `CharacterSheet.php`, `Treasury/TreasuryWorkbookNotes.php` (5 each), `AdventurerInfoController.php`, `Api/MapBuildingController.php` (4),
  `CharacterTraitsService.php`, `Api/MapEditorController.php` (3), `LockQuestReportMutations.php`, `FeatsListController.php`, `EnsureMapEditor.php`, `ImportTreasurySheet.php` (2).
  Console command output: `app/Console/Commands/*` (13 files, 66 lines).
- c. Hard-coded Blade text: `web/newspaper.blade.php` (91), `pages-gods.blade.php` (46), `web/valiant-shade/map.blade.php` (32), `pages-inventory.blade.php` (27),
  `profile-character-details.blade.php` (26), `pages-quest-reports.blade.php` (14), `web/world/image-map.blade.php` (13), `web/world/valiant-shade-guild.blade.php`,
  `web/world/isonburg-sehir.blade.php` (8 each), `web/world/partials/*` (10 files), plus 1–4 lines in ~14 panel pages.
- d. JavaScript: `newspaper.js` (120), `newspaper-submission-wizard.js` (53), `newspaper-gnome-cry.js` (47), `engine/BuildingTypeModal.js` (~28), `engine/MapEngine.js` (27),
  `npc-roster.js` (20), `engine/EditorPanel.js` (18), `gods-pantheon.js` (15) (all in `resources/js/valiant-shade/`); check both `template-customizer.js` files.
  Pass translations to JS via a JSON object from Blade.
- e. Lore in code/config (not DB): `Enums/InWorldMonth.php`, `InWorldWeekday.php`, `config/valiant_shade_calendar.php`, `config/gods.php`, `religion.php`, `world-maps.php`,
  `world-navigation.php`, `gazette.php`, `gazette/image_library.php`, `news.php`; check `config/enums/classes.php`, `races.php`.
  Sample/seed content (`NewsController.php` 136 lines of sample news, `GuildNewsController.php`, `QuestBoardService.php` sample quests, `NewsSeeder`, `NpcRosterDemoSeeder`,
  `ValiantShadeMapSeeder`, `IsenburgMapSeeder`, `CompleteMasterSeeder`): if unused, delete instead of translating.

## 19. [ ] English names and comments in code
- `InaktifFinder` / `Inaktif*` (~90) → `InactiveFinder` / `InactiveMembers`; `pages-inaktif-finder.blade.php` → `pages-inactive-members.blade.php`; menu label `"InaktifFinder"`.
- `Isenburg*` → `Isonburg*` (`IsenburgTerrainBuilder.php`, `IsenburgMapSeeder.php`, all occurrences; check DB slugs for `isenburg`).
- `isonburg-sehir.blade.php` → `isonburg-city.blade.php`.
- `lonca` (~220), `valiant_shade_lonca`, `XP-Lonca-Depo-Rapor` → `guild`; `maceraci, gorev, sehir, arazi, yaprak, sayi, haber, tanri, harita, gazete` →
  `adventurer, quest, city, terrain, page, issue, article, god, map, gazette`.
- ~270 Turkish comments (migrations 30, `app/ValiantShade/Support` 19, `newspaper.css` 18, `deploy/ssl` 15, `GazetteIssueService` 14, `CharacterXpService` 9,
  `routes/valiant-shade.php` 7, `deploy/nginx` 6) + ASCII Turkish comments (`run-dev.bat`, route file headers) + `README.md`, `.env.example` comments.
- Tests: update Turkish expectations (`QuestReportsRequirementsTest` 68, `NewsTest` 58, `PublicGodsPagesTest` 57, `QuestBoardTest` 46, `PublicNewspaperTest` 46, …),
  `tests/TestCase.php`, `tests/Unit/*`.
- Commit messages in English from now on.

---

# 🟢 PRIORITY 6 — URL redesign (decision 5)

## 20. [ ] Replace hard-coded panel paths with `route()` (do first; URLs stay the same, behaviour unchanged)
- `/valiant-shade/pages/...` is hand-written **692 times in 42 files** (`quest-reports` 91, `inventory` 90, `featntrait` 65, `xp-tracker` 54, `spellbook` 38, `news` 37,
  `treasury` 34, `character/sheet` and `character/create` 30 each). Blade → `route('…')`; JS → `data-*` attributes or a `window.routes` object.
- Note: authorization is tied to route **names** (`ValiantShadeRouteAuthorization.php`), not URLs — changing URLs is safe, names come later (item 23).

## 21. [ ] Merge duplicate URLs / actions
- Same page, several URLs → one: `adventurer-info` + `maceraci-info` + `guild-overview`; `news` + `guild-news`; `quest-board` + `gorev-listesi`;
  `quest-reports` + `gorev-raporlari`; `app/roles` + `app/roles-permissions`; `/` + `/dashboard/analytics`.
- `reset-excel` + `reset-defaults` (inventory, xp-tracker, adventurer-info, maceraci-info, quest-reports, featntrait, feats) → one `…/reset`.
- Guild pool: `/pages/quest-reports-pool`, `/quest-reports-pool/update`, `/quest-reports/guild-pool/update` (+ `/reset`) → `/panel/reports/guild-pool` (GET/PUT/DELETE).
- Traits `/pages/traits/*` + `/pages/featntrait/traits/*` → `/panel/feats/traits/*`; feats `/pages/feats/*` + `/pages/featntrait/*` → `/panel/feats/*`.
- Adventurer-info actions duplicated under `maceraci-info` (allowance, bailiff, guild-level) → `/panel/guild/*`.
- Character delete: `POST /character/delete/{id}` + `DELETE /character/{id}` → `DELETE /panel/character/{id}`.
  Character clear: `DELETE /app/user/{id}/character` + `POST …/character/clear` → `DELETE` only.
- Verbs in URLs (`/app/user/create`, `/character/create`) → REST (`POST /panel/admin/users`, `POST /panel/character`); real actions (`claim`, `run`) may stay.
- 6 legacy feat redirects (`/pages/feats`, `feats-list`, `feats-listesi`, `feat-listesi`, `feats-and-traits`, `feat-and-traits`) → move into the 301 table (item 22).

## 22. [ ] New panel URLs (`/panel`) + one 301 table
- Prefix: `ValiantShadeServiceProvider.php:57` `->prefix('valiant-shade')` → `'panel'`. Drop the `pages/` and `app/` layers (Vuexy leftovers).

| Now (`/valiant-shade…`) | New |
|---|---|
| `/` , `/dashboard/analytics` | `/panel` |
| `/pages/adventurer-info` (+ `maceraci-info`, `guild-overview`) | `/panel/guild` |
| `/pages/profile-user` | `/panel/profile` |
| `/app/user/{user}/profile` | `/panel/members/{user}` |
| `/pages/account-settings-account` | `/panel/settings` |
| `/pages/inventory` | `/panel/inventory` |
| `/pages/news` (+ `guild-news`) | `/panel/news` |
| `/gods`, `/gods/{slug}` | `/panel/gods`, `/panel/gods/{slug}` |
| `/pages/xp-tracker` | `/panel/xp` |
| `/pages/treasury` | `/panel/treasury` |
| `/pages/spellbook` | `/panel/spellbook` |
| `/pages/inaktif-finder` | `/panel/inactive-members` |
| `/pages/quest-board` (+ `gorev-listesi`) | `/panel/quests` |
| `/pages/quest-reports` (+ `gorev-raporlari`) | `/panel/reports` |
| `/pages/archive` | `/panel/quest-archive` |
| `/pages/npcs` | `/panel/npcs` |
| `/pages/featntrait` | `/panel/feats` |
| `/character/sheet` (+ other `/character/*`) | `/panel/character` |
| `/notifications/{id}` | `/panel/notifications/{id}` |
| `/app/user/list` (+ `list-data`) | `/panel/admin/users` (+ `/users/data`) |
| `/app/roles` (+ `roles-permissions`) | `/panel/admin/roles` |
| `/app/audit-logs` | `/panel/admin/audit-log` |
| `/app/health` | `/panel/admin/health` |
| `/auth/login-basic` | `/login` |
| `/auth/register-basic` | `/register` |
| `/lang/{locale}` | `/lang/{locale}` (can move out of the panel group) |

- Map editors on the main domain (`/isonburg/sehir/edit`, `/isonburg/arazi/edit`, `/world/valiant-shade/edit`) → `/panel/maps/...`.
- All old paths → one file, e.g. `routes/legacy-redirects.php`, with `Route::permanentRedirect(...)`. Update menu JSON, tests.

## 23. [ ] Route names (separate step, touches permissions)
- `valiant-shade.pages-quest-reports.guild-pool.update` → `panel.reports.guild-pool.update`, `panel.inventory.store`, … incl. Turkish ones
  (`pages-maceraci-info.*` ×6, `pages-gorev-listesi`, `pages-gorev-raporlari`, `pages-inaktif-finder(.run)`).
- Update together: `ValiantShadeRouteAuthorization.php` maps, every `route('valiant-shade.…')`, menu JSON `slug`s, `GuestInteractionMiddleware::$allowedRouteNames`, tests.

## 24. [ ] Public domains and paths → English (LAST, all at once)

| Now (canonical) | New | Where |
|---|---|---|
| `gazete.{domain}` | `gazette.{domain}` (alias already exists) | `GAZETTE_CANONICAL_DOMAIN`, `config/gazette.php:6-7` |
| `harita.{domain}` | `map.{domain}` (alias exists) | `config/map.php:6-7` |
| `tanri.{domain}` | `gods.{domain}` (alias exists) | `config/gods_public.php:6-7` |
| `npc.{domain}` | unchanged | |
| gazette `/son-sayi` | `/latest` | `routes/gazette.php` |
| gazette `/sayi/{n}/yaprak/{m}` | `/issue/{n}/page/{m}` | |
| gazette `/haber/{slug}` | `/article/{slug}` | |
| map `/isonburg/sehir`, `/isonburg/arazi` (+ `/edit`) | `/isonburg/city`, `/isonburg/terrain` | `routes/map.php`, `routes/world-maps.php` |
| map `/world/valiant-shade` | `/valiant-shade` | |

- Together: 301 for every old address; DNS + SSL (`deploy/ssl/*.sh`) + nginx; sitemap, `app/Support/PublicLlmsTxt.php`, `config/seo.php`; Google Search Console change of address.
  `og:locale tr_TR` / `inLanguage: tr-TR` can stay (default language is Turkish).
- Keep as is: `/`, `/sitemap.xml`, `/robots.txt`, `/llms.txt`, `/llms-full.txt`, old image redirect `/static/valiant-shade/assets/img/news/{...}`,
  `/npc-roster`, `/gods-pantheon`, `/newspaper`, `/gazette` redirects.
- Optional: API `/api/public/news/{flash-submissions,gnome-cry-submissions,extra-issues}` → one endpoint with `?type=`; map editor API nested as `/api/maps/{slug}/buildings/{id}`; `/api/v1/...`.

---

# ⚪ PRIORITY 7 — Long term

## 25. [ ] Move inline JS/CSS out of Blade (one page per commit; combine with item 18 on the same page)
- `pages-character-sheet.blade.php` (5,279 lines; ~3,526 JS, ~354 CSS), `partials/profile-character-details.blade.php` (~1,773 JS), `pages-quest-reports.blade.php` (~1,846 JS),
  `pages-feats-list.blade.php` (~931), `pages-inventory.blade.php` (~814); later xp-tracker, quest-board, app-access-roles, news, modal-create-character, adventurer-info.
- Move to `resources/valiant-shade/assets/js/pages-<name>.js` (Vite already picks up `assets/js/*.js`); data, translations, routes via
  `<script type="application/json" id="page-data">@json(...)</script>`. Enables caching, minification and a strict CSP later.

## 26. [ ] Remove unused npm packages (after item 11)
- Not referenced anywhere: `@algolia/autocomplete-theme-classic`, `@form-validation/plugin-alias`, `plugin-excluded`, `plugin-field-status`, `@fullcalendar/timeline`, `bloodhound-js`.
  (`@iconify/*` → probably used by `vite.*.icons.plugin.js`; keep unless verified.)
- 1–2 references (likely admin/demo only): `@fullcalendar/*`, `mapbox-gl`, `leaflet`, `jkanban`, `jstree`, `katex`, `pdfmake`, `plyr`, `quill`, `dropzone`, `shepherd.js`,
  `masonry-layout`, `chart.js`, `nouislider`, `raty-js`, `bs-stepper`, `jquery.repeater`, `jquery-idletimer`, `spinkit`, `timepicker`, `bootstrap-daterangepicker`, `aos`, `jszip`.
  Check each with `grep -rn "<pkg>" resources vite.*.js` → `npm uninstall` → `npm run build && npm run build:panels`.

## 27. [ ] Later, only if needed
- `LockQuestReportMutations` uses a file lock (`storage/app/quest_reports.lock`): switch to `Cache::lock()` on Redis if there is ever more than one app server.
- Move `TODO.md` to `docs/` when done.
