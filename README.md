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

Administrators can upload the JSON using **Import Data** on the XP Tracker, or run `php artisan xp:import "C:\path\to\Player XP Tracker.json"` to import both tables. Existing characters and users are matched by name; unmatched records, including Unknown entries, remain visible. The page shows their count, and the command lists them. The import does not create users or characters or change existing character XP. Re-running it updates imported tracker values; the transaction rolls back if a record has distributed quest-report XP. XP values are rounded to the nearest integer for tracker fields. Resetting the tracker to defaults replaces imported records with sample data.

Administrators can use **Delete All XP Records** to clear the tracker without deleting characters or quest reports. Deletion is blocked if records are linked to distributed quest XP. Records are soft-deleted, and an empty tracker is not automatically repopulated with sample data.

Run `php artisan migrate --force` as part of deployment to create the quest XP distribution, report XP entry, and guild settings tables.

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
