# Agroecology Policy Tracking Tool

A tool for assessing how far a country's (or other jurisdiction's) policy documents align with the CFS policy recommendations on agroecological and other innovative approaches. A team uploads policy documents, takes extracts from them, links each extract to priority actions with a score, groups the evidence into themes and summary statements, and reads the result on a summary page.

Built with Laravel 11, Filament 4 and a Vue 3 document viewer.

## How it is organised

### The framework (shared by every assessment)

- **Recommendations**: the five CFS policy recommendations.
- **Default priority actions**: the priority actions under each recommendation, with default search terms in several languages.
- **Scores**: the scoring scale an extract gets for a priority action (alignment, going beyond, perverse incentive, constraint). See `docs/CFS Policy Tracking Scoring System.md`.
- **Document types**, **languages**, **countries** and **jurisdictions**.
- **Agroecology principles**: listed for reference only.

Admins manage these in the admin panel at `/admin`.

### An assessment

An assessment belongs to a jurisdiction and has a team of users. It is the tenant of the app panel at `/app`. When an assessment is created it gets its own copy of the default priority actions and search terms, which the team can then change.

The app panel follows the order of the work:

| Menu | What happens there |
|---|---|
| Home | Progress of the team and what to do next |
| 0. Setup | Assessment details, team members and invitations, priority actions, search terms, imports |
| 1. Search Documents | Upload policy documents (PDF). Each is split into pages and searched for the search terms, which creates automatic extracts |
| 2. Review Extracts | Per priority action: verify automatic extracts, score them, link them to themes, write summary statements |
| 3. Review Statements | Summary statements per recommendation and priority action |
| 4. Summary | Scores, evidence and recommended actions, with Excel exports |

In the document viewer (opened from a document) a user selects text to make an extract by hand and gives it a score for each priority action.

### Imports

An assessment can import an ATLAS.ti project: its documents, codes and quotations become policy documents, priority actions, scores and extracts. The import is staged (parse, map, build), can be reviewed, and can be rolled back. See `docs/specs/`.

## Setup for local development

Requirements: PHP 8.2 or later, Composer, Node, MySQL, Python 3.

1. Clone the repository.
2. Copy `.env.example` to `.env` and add your database credentials.
3. Create the database, for example `mysql -u root -e "CREATE DATABASE ae_policy_tracking_tool;"`.
4. `composer install`
5. `npm install`
6. `php artisan key:generate`
7. `./deploy-python.sh` to create the Python environment in `venv/` (see below).
8. `php artisan migrate --seed`
9. `npm run dev`
10. With Laravel Valet or Herd, open `http://ae-policy-tracking-tool.test`. Otherwise run `php artisan serve`.

In the `local` environment the seeders also create an admin user (`test@example.com`, password `password`) and two test assessments.

### Python environment

Text is extracted from PDFs by `scripts/extract_with_pymupdf.py`, which the app runs with `venv/bin/python3`. `./deploy-python.sh` creates the virtual environment and installs `requirements.txt`. Run it again after `requirements.txt` changes.

### Queues and live updates

- Document processing, automatic search and imports run as queued jobs. With `QUEUE_CONNECTION=sync` they run in the request; for anything large use a real queue and `php artisan queue:work`.
- The document list updates live while a document is processed. This uses Laravel Reverb: set `BROADCAST_CONNECTION=reverb` and the `REVERB_*` keys in `.env`, then run `php artisan reverb:start`. Without it the app works, but the list needs a manual refresh.

## Seeding and roles

`php artisan migrate:fresh --seed` builds the database and loads the framework data. Default search terms are loaded from `database/data/search_terms_combined.csv`.

The only role is `admin`, created by the seeders in every environment. An admin can open the admin panel and every assessment. Outside `local` no user is created: register a user, then give them the role, for example in `php artisan tinker`:

```php
App\Models\User::where('email', 'someone@example.com')->first()->assignRole('admin');
```

## Useful commands

| Command | Purpose |
|---|---|
| `php artisan app:import-default-search-terms` | Replace the default search terms from the CSV |
| `php artisan import:run` | Import a project file into an assessment (parse stage) |
| `php artisan import:map` | Show the proposed mapping of an import |
| `php artisan import:build` | Build the documents and extracts of an import whose mapping is confirmed |
| `php artisan import:rollback` | Roll an import back |
| `php artisan import:prune-uploads` | Delete unfinished browser uploads (scheduled daily) |
| `php artisan import:anchor-benchmark` | Measure how well a project file's quotations are located in the page text |
| `php artisan app:purge-telescope-entries` | Delete Telescope entries older than a week |

## Tests and code style

```
php artisan test --compact
vendor/bin/pint
```

Tests run on SQLite in memory. A few import tests need a real ATLAS.ti project file and are skipped when it is absent.

## Documentation

- `docs/specs/`: design notes for the import tool and the document viewer.
- `docs/CFS Policy Tracking Scoring System.md`: the scoring scale.
- `docs/known-issues.md`: known issues and what was decided about them.
