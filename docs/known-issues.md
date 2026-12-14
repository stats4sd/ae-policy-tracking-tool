# Known issues (for later review)

Issues found but not fixed yet. Add new ones at the top. Move an entry to "Resolved" when it is fixed.

## Open

### 1. Old search terms are stored as plain text, so the Edit form shows blank fields

- **Found:** 2026-12-14, while manually testing per-assessment priority actions (item 9). Not caused by that work.
- **Where:** Setup > Search Terms > Edit (`SearchTermsTable`, the `editSearchTerms` action).
- **What happens:** `search_terms.phrase` should be translatable JSON, for example `{"en":"agroecology","fr":"agroécologie"}`. Some old rows hold plain text, for example `local context`. The Edit form reads them with `getTranslations('phrase')`, which returns nothing for plain text, so each term shows as an empty field. The number of fields is right, the text is missing.
- **Scale (dev copy `ae_rehearsal`):** 92 of 402 rows, in assessments 6, 10, 11, 12, 13 and 14. Assessments 16 and 17 are fine (JSON).
- **Risk:** no data is lost today. If someone types into a blank field and submits, the old plain text is overwritten. The list view still shows the terms because of the fallback.
- **Proposed fix:** a data migration that wraps each plain-text `phrase` as `{"<assessment language>": "<text>"}`. Decide the language per assessment first. Note that assessment 10 has `language_id` `EN` (upper case) while the others use lower case (`en`).
- **Suggested handling:** a separate small PR, unrelated to priority actions.
- **To check on staging:** whether it has the same plain-text rows (run `SELECT assessment_id, COUNT(*) FROM search_terms WHERE phrase NOT LIKE '{%' GROUP BY assessment_id`).

### 2. `StatementExport::map` returns 6 values for 7 headings

- **Found:** earlier in 2026-12, while updating exports. Existing issue, not touched yet.
- **Where:** `app/Exports/AssessmentDataExport/StatementExport.php`.
- **Effect:** the exported sheet columns can be misaligned with the headings.

## Resolved

(none yet)
