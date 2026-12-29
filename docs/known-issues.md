# Known issues (for later review)

Issues found but not fixed yet. Add new ones at the top. Move an entry to "Resolved" when it is fixed.

## Open

### 0. Legacy data crashes pages that were written for the new data

- **Found:** 2026-12-14, by rendering every page, relation manager, table action modal and export against the dev database (14 assessments). None of this is caused by the priority action work. It comes from data created before `page_number`, `end_page_number` and `language_id` were filled in. In the dev copy: 3,683 of 4,563 extracts have no `page_number` (old automatic extracts of assessments 10, 11, 12 and 14), and 17 of 22 policy documents have no `language_id`.
- **a) Review Extracts page and two exports crash for assessments 10, 11, 12 and 14.** `Extract::endPage()` is typed `int` and returns `end_page_number ?? page_number`, which is `null` for these extracts: "Return value must be of type int, null returned". Affects the Review Extracts page (all tabs), `AssessmentExport` and `ExtractByRecommendationExport`. Proposed fix: let `endPage()` and `pageRange()` handle a missing page number (return `?int`, show an empty range).
- **b) The viewer extracts API fails for 17 documents.** `GET /policy-documents/{id}/extracts` calls `getTranslation('phrase', <document language_id>)`, which needs a string, and gets `null` when the document has no language. Proposed fix: fall back to the assessment's language, then `en`. The same line is in `PolicyDocumentController` twice.
- **c) Possible fix for both at once:** a data migration that fills the missing values (page number from the old position, document language from its assessment). The code fixes above are still worth having, because new imports from Atlas.ti can also be missing fields.
- **To check on staging:** whether it has extracts without `page_number` or documents without `language_id`.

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

### 3. The "Finalized At" column of the assessment summary export is always empty

- **Found:** 2026-12-14 by static analysis. `AssessmentSummaryExport` reads `$assessment->finalized_at`, but the column is `finalised_at` (British spelling, as everywhere else).
- **Fix:** one word in `app/Exports/AssessmentDataExport/AssessmentSummaryExport.php`.

### 4. Auto search passes a string where a boolean is expected

- **Found:** 2026-12-14 by static analysis, in `PolicyDocumentAutoSearchForPriorityAction`. `getTranslation('phrase', $documentLanguage, useFallbackLocale: $assessment->language_id)` passes a language code to a boolean parameter, so any non-empty language counts as "true" and the fallback is the app locale, not the assessment's language. Check what was intended before changing it.

## Resolved

- **`app:import-default-search-terms` failed after emptying the default search terms** (found 2026-12-14, caused by the priority action work). The command did not pass the priority action ids into its transaction, and it emptied the table before the transaction. It now deletes and inserts in one transaction, sends the old 4.4 to 4.5, and has tests.
