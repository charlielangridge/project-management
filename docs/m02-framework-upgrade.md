# M02: PHP and Laravel upgrade

The preserved baseline is `v2-0` at `ac327ba97e86909c388d5fc1ef38c3932d13577a`. Apply M02 on top of the separate `v2-orb-setup` checkout, not on the baseline.

## Runtime and dependency decisions

- The application and orb setup require PHP 8.5. Composer locks Laravel 13, Tinker 3 and PHPUnit 12 with stable packages only.
- Filament 5 and its matching Spatie plugins move with Laravel 13; Livewire 4 follows from Filament’s requirements. The Guava icon picker uses the new namespace, and the theme includes its templates. Refresh tracked panel assets with `php artisan filament:upgrade` after changes to panel dependencies.
- Excel 4 replaces Excel 3 because the latter's patched PhpSpreadsheet line does not support PHP 8.5. Preserve the existing export formats. Laravel's request-forgery middleware replaces the old alias in the panel and Sanctum config. Session and cache naming stay as configured; this change does not opt existing sessions into JSON serialization.
- Vite remains at its current major for this slice. Complete the frontend and custom Livewire interaction upgrades in M03. Reverb remains M04 work; the legacy Docker/deployment workflow is not validated by this slice.

## Rehearse before rollout

Use an isolated copy of a populated beta database. Back up the database and upload storage; retain the existing application key. On PHP 8.5, run `composer install`, `php artisan filament:upgrade`, `npm ci`, `npm run build`, `php artisan migrate --pretend` and `php artisan migrate`. Run `php artisan config:clear` if a previous config cache might point to the wrong database. Do not run `db:seed` against an existing database. Run `vendor/bin/phpunit --fail-on-deprecation`, which uses in-memory SQLite, and check a guest redirect, authenticated panel, ticket and existing file links in the rehearsal environment. The orb bootstrap is for disposable data only.

The M02 local check used PHP 8.5.13, Laravel 13.45.0, Filament 5.12.4 and Livewire 4.4.11. Migration of a copied MariaDB 11.8 beta fixture had no pending schema changes; ordered data dumps matched before and after, including the fictional project and its three tickets. This is not verification of Oracle MySQL 8 or a live-data upgrade. Full Kanban workflow parity and production deployment are outside this slice.
