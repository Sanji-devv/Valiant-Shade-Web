<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).

## Gods page editing

The gods table and profiles are publicly editable. Add domains and subdomains individually, with an optional HTTP(S) link for each. Filter the table by god type, alignment and domain. Profile images accept JPEG, PNG, or WebP files up to 5 MB and 4096 × 4096 pixels.

Deploy the gods profile-fields migration and ensure the public disk is writable and linked with `php artisan storage:link`. Back up the database and uploaded files before deployment; existing god overrides are preserved.

## News image presets

News editors can save a named copy of a selected or newly uploaded image from the news editing dialog. The original news image is unchanged, and the copy becomes available in the ready-image lists. The `public/static/valiant-shade/assets/img/gazete/saved` directory must be writable and preserved across deployments and included in backups alongside existing news uploads.

## Feats and character editing

Only administrators can create a character from the Feats and Traits page, assigning it to a selected player. Feat creation, editing and deletion use the corresponding HR permissions; character details require HR update permission. Characters with ranks other than Üye, Kıdemli and Uzman remain visible, with a warning shown only to administrators.

Race choices use the existing race enum's primary numeric RP value, capped at 20; races without that value are not offered. Class choices use the existing class enum. Site-wide character deletion from this page is currently disabled to prevent leaving XP and quest records inconsistent.

## Inventory sales

Market sales and character sales are recorded in the inventory sales history and financial ledger. Character sales cost 55% of the item's total price, rounded per unit, and transfer the price from the character's allowance to the guild vault. Character-owned inventory is shown separately on a uniquely matching character sheet; the sheet's free-form gear remains independent.

Authorized inventory users can reverse a sale once. Reversal subtracts the sale proceeds from the current vault balance, returns the items, and refunds the character's current allowance without changing pocket money or later transactions. Matching XP Tracker allowances are rounded to whole SP, as in existing transfers; ambiguous tracker matches block the transaction. Reversal is blocked when the vault lacks funds, the buyer no longer exists, or an item is missing, changed, or has subsequently been assigned or used. Inventory reset is blocked while sales history or character-owned items exist. Sales that were never logged cannot be reconstructed; older incomplete or altered records may not be reversible.

Back up the database and run `php artisan migrate --force` during deployment before using these features. The migration also extends PostgreSQL's financial ledger transaction-type constraint. Rolling it back requires resolving any ledger records with the new transaction types first.

## Quest narrative archive

The home-page Archive opens a separate narrative quest report archive. Active signed-in members can read and add reports; these records do not change quest finances or XP. Search matches titles first, then report contents and metadata, ignoring Turkish character accents and case.

Back up the database and run `php artisan migrate --force` during deployment to create the narrative archive table. The narrative archive starts empty and does not import the existing financial reports.

## Player XP Tracker import

Administrators can upload the JSON using **Import Data** on the XP Tracker, or run `php artisan xp:import "C:\path\to\Player XP Tracker.json"` to import both tables. Existing characters and users are matched by name; unmatched records, including Unknown entries, remain visible. The page shows their count, and the command lists them. The import does not create users or characters or change existing character XP. Re-running it updates imported tracker values; the transaction rolls back if a record has distributed quest-report XP. XP values are rounded down to whole numbers; an adjustment preserves the rounded total when independently rounded components differ from it. Resetting the tracker to defaults replaces imported records with sample data.

Wiki and Bailiff XP are managed per user in `user_xp` after deploying `2026_12_06_000005_add_user_bailiff_balance.php`. The nullable Bailiff field marks an uninitialized legacy balance; the existing `ex_bailiff_xp` is not repurposed. On first selection the current, uniquely linked snapshot is adopted only when it agrees with the existing user Wiki value. A first selection with no previous active character also requires no other owned nonzero Wiki/Bailiff snapshots. Conflicts, duplicate balances, ownership mismatches, fractional balances and nonzero target snapshots require manual reconciliation; no historical amounts are added together or erased. Unowned snapshots remain untouched until claim.

Switching, clearing, deleting, creating, claiming and saving a sheet use the same transactional selection logic. The balance is removed from the old active character and applied once to the new one; Character, Tracker, profile and any existing `character_xp` record are updated together. With zero Wiki/Bailiff balance an opaque legacy total or missing Tracker may still be selected without rewriting its XP snapshot; adding a nonzero balance then requires reconciliation. A claim that cannot safely select a zero-balance legacy character succeeds without selecting it and returns a `warning`. A profile-only sheet without a Character or Tracker can still be saved, but is not selected and also returns a warning. Historical reports and inheritance snapshots are never replayed by selection.

Administrators can set whole-number balances through `PUT /valiant-shade/pages/xp-tracker/user-balance/{user}` with JSON `wiki_xp` and `bailiff_xp`; changes are absolute, not increments. Quick Bailiff XP on the selected linked tracker updates the same balance. For uniquely linked, consistent active characters, quick mission, report, rank and extra awards and tracker component edits update the Character, Tracker, profile and any existing `character_xp` row atomically. Tracker edits cannot change ownership, status or user balances, and cannot remove distributed report awards. Opaque snapshots, conflicting balances, ambiguous ownership and inheritance links require review. Imports and destructive resets affecting managed balances remain blocked rather than silently desynchronizing records. These controls do not automatically reconcile conflicting historical data.

Consistent, uniquely matched characters with disabled Unknown owners can also receive safe tracker edits without a profile or initialized balance. Their status and Wiki/Bailiff snapshots remain unchanged. For KIA/MIA records with a Tracker total distinct from earned Character XP, metadata edits preserve both snapshots but component edits require manual reconciliation. Death snapshots and report distributions impose additional protections.

Margrave (U) uses one level above the XP-base level, capped at 20; the next XP threshold still follows the base level. At the cap the character sheet retains the current XP as its progress target.

When a user balance changes a character's level, standard guild rank follows the existing level rule in both Character and Tracker. Special ranks remain unchanged, and the profile's Main/Clerk slot is not overwritten.

The original Sheets rank-floor formulas, including the two-game Aday rule and the dynamic Uzman pool, are not automatically recalculated by report processing. Imported and manually assigned rank XP remains a snapshot; the guild pool page can also show an older manually saved value. Do not use that displayed value to overwrite existing XP. A report change affecting an already transferred predecessor is blocked for manual review.

For an empty XP Tracker with previously imported historical reports, administrators can preview `php artisan xp:reconcile-historical "C:\path\to\Player XP Tracker.json"` and add `--apply` to apply the result. Back up the database first and deploy the XP rounding, pending-status and archived-profile migrations. The operation retains existing character owners and XP, creates missing characters with disabled Unknown owners, links unambiguous historical participants and reports conflicts for manual review. It uses Tracker totals as historical snapshots instead of adding those report awards again. Reports without a Tracker entry use the sum of their recorded historical awards. An already-applied snapshot cannot be reapplied, and existing active tracker records or distributed reports block the operation.

After that operation, `php artisan xp:reconcile-legacy-unknowns` previews unambiguous conflicts belonging to the legacy seeder's shared placeholder account; add `--apply` to assign them disabled Unknown owners and link their snapshots. Existing XP, profiles, ambiguous names and distributed reports prevent unsafe changes.

After deploying the inheritance predecessor migration, a player can select an owned KIA/MIA predecessor while claiming a character or apply it to an already owned character in the claim dialog. The transfer is the floored 50% (KIA) or 90% (MIA) of quest, report and previous inheritance XP; Wiki and Bailiff XP are excluded. Each predecessor can be transferred once. A matching existing EX snapshot can be linked without adding it again; a different snapshot is not replaced. When an earlier predecessor is linked, consistent linked descendants and death snapshots are recalculated transactionally, regardless of linking order. Cycles or conflicting snapshots require manual review. Linked XP imports and tracker edits, and report XP changes affecting a transferred predecessor, require manual review.

New Main characters may select a starting level; its XP threshold is recorded as rank-floor XP, without quest or report awards. A new Clerk starts at level 3 with 3,300 rank XP. On a first claim, a starting level can be selected only when rank and inheritance XP are not already present and character and tracker values agree. Existing report awards remain unchanged; conflicting snapshots require manual review.

Administrators can use **Delete All XP Records** to clear the tracker without deleting characters or quest reports. Deletion is blocked if records are linked to distributed quest XP or managed user balances exist. Records are soft-deleted, and an empty tracker is not automatically repopulated with sample data.

Deploy the required migrations after a database backup and review of pending migrations. On a shared database do not run all pending migrations blindly; apply the specifically approved migration paths.

Quest report JSON uploads are administrator-only. Before importing a valid file, the server runs only the quest report XP migrations; unrelated pending migrations are left for deployment. If a required migration fails, the import is stopped and the error is logged. Completed migrations are not rolled back if the subsequent import fails. Back up the database before deploying migrations. Imported numeric depot deductions are preserved; the supported sheet formula `=IF(F2="✗",E2*0.2,0)` is calculated using the row's depot status and XP.

After importing quest reports and XP Tracker records, administrators can use **Link Report XP** on the XP Tracker to link existing reports to uniquely matching characters and tracker records. Repeat this after importing or correcting records. Historical amounts are snapshots only: they are unverified and do not change existing XP totals. Missing or ambiguous matches and reports without a unique quest are reported for review; the response includes the complete lists. New reports maintain their links when XP is pending, distributed, edited, or deleted.
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
