# Known issues (for later review)

Issues found but not fixed yet. Add new ones at the top. Move an entry to "Resolved" when it is fixed.

## Open

### 1. Old extracts still have no page number (the data, not the code)

- **Found:** 2026-12-14, by rendering every page, relation manager, table action modal and export against the dev database.
- **State:** in the dev copy, 3,683 of 4,563 extracts have no `page_number` (old automatic extracts of assessments 10, 11, 12 and 14, created before pages existed). The code now copes with this: the Review Extracts page, the exports and the viewer API work, and the page column is empty for these extracts.
- **Decision (2026-12-14):** leave these extracts as they are. They are old test data and the code copes with them.
- **If it is ever needed, to fix the data:** run `php artisan app:migrate-extracts-to-pages`. It needs the original PDF files and the Python environment (`venv`), deletes and re-creates the page records of each document, and converts the offsets. Run it on a copy first.
- **To check on staging:** `SELECT COUNT(*) FROM extracts WHERE page_number IS NULL`, and `SELECT COUNT(*) FROM policy_documents WHERE language_id IS NULL`.

## Resolved

2026-12-14, in branch `fix-current-issues`:

- **Extracts without a page number crashed the Review Extracts page and two exports.** The `end_page` attribute of `Extract` is now nullable and `page_range` is an empty string for them.
- **The viewer extracts API failed for documents without a language.** A document now uses its own language, else the assessment's, else English (`PolicyDocument::searchLanguage()`).
- **The "Finalized At" column of the assessment summary export was always empty.** The export read `finalized_at`; the column is `finalised_at`.
- **Auto search used the wrong fallback language.** It passed a language code to a boolean parameter. It now looks for the term in the document language, then the assessment language, then English (`PolicyDocument::searchTermText()`).
- **Old search terms were saved as plain text and showed as empty fields in the Edit form.** A migration (`2026_12_14_100000_...`) wraps each as `{"<assessment language>": "<text>"}` and changes upper case language codes ("EN") to lower case on assessments and documents. It can be run again safely. It is not reversible.
- **`StatementExport` had 7 headings and 6 values**, which shifted every column. The heading "Type of Statement" is removed: statements have no type. A test now checks headings against values on every sheet of every export.
- **`PolicyDocumentTest` failed now and then.** The page factory picked random page numbers that could repeat within one document. It now picks unique ones.
- **The Assessment factory failed on MySQL** (no `title`). Fixed. All factories were checked on a strict MySQL connection.
- **`app:import-default-search-terms` failed after emptying the default search terms** (caused by the priority action work). It now deletes and inserts in one transaction, sends the old 4.4 to 4.5, and has tests.
