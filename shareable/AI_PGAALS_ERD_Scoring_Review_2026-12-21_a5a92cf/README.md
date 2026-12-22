# AI-PGAALS: ERD and Scoring Review Handoff

- **Source commit:** `a5a92cfe029f9edb9ed1002162372e1bcc02fd80` (same revision on `main` and `deployment` when checked on December 21, 2026).
- **Repository:** https://github.com/mileslopez166-dev/Capstone
- **Pinned source:** https://github.com/mileslopez166-dev/Capstone/tree/a5a92cfe029f9edb9ed1002162372e1bcc02fd80
- **Purpose:** Complete the ERD and inspect storage types, decimal handling, deterministic levels and supplementary ML classification.

## What to open

1. [CODE_MAP.md](CODE_MAP.md): exact files and functions for the reviewer.
2. [SCORING_AND_CLASSIFICATION.md](SCORING_AND_CLASSIFICATION.md): current formulas, rounding, thresholds, JSON storage and boundary examples.
3. [Laravel_Project/database/migrations](Laravel_Project/database/migrations): all **44 migrations**.
4. [mysql_structure_only.sql](database_review/mysql_structure_only.sql): **37 tables**, **387 columns**, **58 foreign-key relationships**, no data rows. Import was verified in a second empty database.
5. [columns.csv](database_review/columns.csv), [foreign_keys.csv](database_review/foreign_keys.csv), [indexes.csv](database_review/indexes.csv) and [tables.csv](database_review/tables.csv): machine-readable ERD inputs.
6. [ERD_FOREIGN_KEYS.mmd](database_review/ERD_FOREIGN_KEYS.mmd): Mermaid source for the physical PK/FK diagram. The CSV/SQL contains all other fields.
7. [NUMERIC_STORAGE.md](database_review/NUMERIC_STORAGE.md): decimal/float SQL columns and their interpretation.
8. [synthetic_decimal_boundary_examples.csv](database_review/synthetic_decimal_boundary_examples.csv): generated examples, not actual pupil scores.

## Included source

- Laravel application/controllers/models/support classes, complete migrations, routes, views, source styles/scripts, curriculum definitions and existing tests.
- Composer/npm manifests and lockfiles; Python API, training/evaluation/preprocessing code and requirements including the locked runtime.
- A sanitized `.env.example` with blank credentials and disabled external services.
- Generic test factories and synthetic test inputs. Educational passages and fictional problem characters are source content, not exported learner records.

Scoring, classification and migration files are copied unchanged from the commit. Only the packaged environment example is sanitized. The original working project, its `.env` and its databases were not modified by packaging. `SOURCE_MANIFEST.json` records included source paths and checksums.

## Excluded

- Real `.env` files, application keys, service tokens, passwords, Git history, compiled configuration, runtime storage/logs, uploads, SQL data dumps and backups.
- Learner account/result exports, school rosters, raw/processed training data, trained `.pkl` artifacts and evaluation exports.
- Installed dependencies (`vendor`, `node_modules`), binary art/audio/fonts, mobile build files, manuscripts and unrelated ZIP/PDF packages.

This is a compact **source-review package**, not a production deployment image. Missing binary assets can affect visual rendering; they do not affect the supplied source review or structure-only import. The Python service needs a separately supplied trusted model to produce actual predictions. GitHub repository access may require the owner's permission; the ZIP is self-contained for source/schema inspection.

## Optional local inspection

- For ERD tools, create a **new empty MySQL 8.0 database** and import `database_review/mysql_structure_only.sql`. The export contains no `CREATE DATABASE`, `USE`, data `INSERT`, or `DROP TABLE` statements. Do not import it into an existing school database.
- To rebuild from migrations, use PHP 8.3+, Composer 2, and a new empty review database. Install dependencies from the supplied lock; copy the sanitized example to a new local `.env`; configure only that disposable database; generate a **new review-only** Laravel key; run `php artisan migrate` **without seeding**. Never replace the live system's existing key or point this example at its database.
- Frontend dependencies need Node 22.12+ or another compatible supported version. Compiled assets and binary media are omitted.
- The SQL/CSV files and source can be reviewed without installing or running the application.

## Scope of verification

The schema was produced from current migrations in a new empty local database, exported with MySQL's `--no-data` option, imported into a second empty database, and checked for matching table/column/foreign-key counts and zero rows. Both temporary databases were removed. No learner records were read or copied for the export. Synthetic decimal examples were evaluated using the existing PHP classes.
