# Atlas.ti import tool: draft spec

*   **Status:** draft for discussion, 2026-11-27. Revised 2026-11-30: priority actions become a per-assessment list, and the team's answers to the open questions are applied (summary in section 13). Revised 2026-12-03: the extract model decision (cross-page extracts through a nullable `end_page_number`, offsets stay per page) and a source-independent design (a core plus one source adapter per tool, Atlas.ti first) are applied. See sections 4.1, 5.6, 7, 9 and 14.
*   **Branch:** `importer`
*   **Delivery status:** section 14 (checked against the code on 2026-12-16). Steps 1 to 5 are built, and the build and roll back of step 6 (anchoring service and benchmark, document and extract creation, the `import:build` and `import:rollback` commands, and the Start build, Retry and Roll back buttons on the import page). The review queue and the browser upload are not started.
*   **Reference project:** `documents/Kenya_Policy Analysis_V3 (Beatrice Adoyo (2) 2026-10-05).atlasti` (ATLAS.ti for Windows 26.1.2, file format 26.0.102)
*   **Scoring references:** `docs/CFS Policy Tracking Scoring System.md` (the agreed scoring system, including aggregation), which draws on `documents/Scoring System Doc 1.docx` and `documents/Scoring System Doc 2.docx`

## 1\. Purpose

Bring the results of assessments already carried out in Atlas.ti into the platform, so that a previously coded assessment appears as a normal assessment: policy documents, extracts, priority actions and scores.

One import = one Atlas.ti project file = one assessment.

The import is built as a source-independent core with one source adapter per tool (section 4.1). Atlas.ti is the only adapter in scope now: it is the only tool the ICRAF teams use. Other computer-assisted qualitative data analysis (CAQDAS) tools can be added later as further adapters.

### In scope

*   Reading an `.atlasti` project file directly. No Excel or other export is required from the Atlas user.
*   Creating policy documents from the PDFs embedded in the project.
*   Creating one extract per coded quotation, with its priority actions and score.
*   Setting the assessment's own priority action list from the project's code frame (section 5.3).
*   A code-mapping step and a review step, both done by a person, on every import.
*   Rolling an import back.

### Out of scope

*   Computing summary scores per recommendation. The rule is set out in `docs/CFS Policy Tracking Scoring System.md`. The import must preserve everything that calculation needs. The calculation itself is a separate feature, and the Summary page is still "In Development".
*   Re-importing an updated version of a project into the same assessment and merging the changes. In v1, a re-import means rolling back and importing again.
*   Non-PDF documents in an Atlas project (Word, text, audio, images).
*   Projects whose documents are linked rather than embedded.
*   Exporting from the platform back to Atlas.ti.
*   Source adapters for tools other than Atlas.ti. The core is designed so that one can be added (4.1), but none is built or tested.
*   Atlas memos, networks and code-to-code links. The Kenya project has none.

## 2\. Decisions already made

| Decision | Detail |
| --- | --- |
| Source of truth | The `.atlasti` project file only. The CFRA Excel workbooks are ignored: they are out of step with the project. |
| Per-quotation score scale | \-4 to +5, as in Scoring Doc 1. |
| Sub-level score codes | Kenya's 4.1, 4.2 and 4.3 collapse to 4. |
| Score 5 | Kept as its own value. It is the special case in summarisation, where it adds +1 rather than acting as the highest level. |
| Human steps | Two per import, always: code mapping, then review. Both remain even when every code maps automatically. |
| Recommendations | The five CFS recommendations are fixed and shared by every assessment. Outputs are presented mainly at recommendation level. |
| Recommendation of a priority action | Taken from the leading number of its code: any `5.x` belongs to recommendation 5. If a team's numbering puts an action somewhere unexpected, that is the team's to manage. The mapping step shows it, and the user confirms or goes back and edits the project in Atlas. |
| Priority actions | Each assessment owns its list, and its assessment admins own changes to it. A default list of the 22 published actions is managed centrally and copied to the assessment on creation, as keywords are. The duplicate 4.4 and 4.5 are merged. The link from each copy to its default is kept, although no output currently compares assessments at priority action level. See 5.3. |
| `Constraint` | A score category with no numeric value. See 5.2. |
| Existing data | Does not carry over. Existing assessments will be reviewed and reassessed, so no migration needs to preserve the meaning of existing extracts, scores, statements or themes. |
| Unscored quotations | Acceptable. A priority action with no score imports as an unscored extract and needs no attention. |
| Document type | Becomes a field on policy documents, filled from Atlas document groups. One global list of types. See 5.5. |
| Who imports | Assessment admins, and platform admins. The assessment is created and an admin assigned first. |
| Extract model | Decided 2026-12-03: an extract keeps `page_number` and `start_offset` for its first page and gains a nullable `end_page_number`, with `end_offset` on that page. Offsets stay relative to one page's markdown, so a change in text extraction can only shift positions within a page. Decided 2026-12-08: a score belongs to one priority action on one extract (`extract_priority_action.score_id`), not to the extract. Overlapping quotations are still open. See 5.6 and section 7. |
| Priority action mapping | Confirmed by a person per import. The Atlas code frame becomes the assessment's priority action list. It is not forced onto a global list. |
| Sources | Atlas.ti only for now. The import is a source-independent core plus one adapter per tool (4.1). Other tools are added when a team asks for one and supplies a sample project. |

## 3\. What an `.atlasti` file contains

Verified on the Kenya project. The file is a zip archive.

| Entry | Content |
| --- | --- |
| `project.aprx` | XML (namespace `http://www.atlasti.com/hu/desktop/ns2015`): users, documents, quotations, codes, code groups, document groups, code-to-quotation links. |
| `contents/cnt_<MD5>_<bytes>/content` | The original document as added to Atlas. Here, the PDFs. |
| `contents/cnt_<MD5>_<bytes>/a_<MD5>_<bytes>` | A binary "PLUT" file per PDF: Atlas's own extracted text for every page, plus a rectangle for every character. |
| other small `content` entries | Comment text (type `atext3`) for the project, codes, quotations and relation types. A binary container, not plain UTF-16LE: see "Verified format details" below. |

### Quotation text is recoverable from the project file alone

This was the main open risk and it is resolved. `project.aprx` holds only positions (`pdfIndexLoc`: `sPage`, `ePage`, `sIndex`, `eIndex`), not text. Those positions index into the per-page text stored in the PLUT file, so slicing that text gives the quotation exactly as the coder saw it.

*   `sPage` and `ePage` are 1-based page numbers.
*   `sIndex` and `eIndex` are 1-based, inclusive character positions within the page text. A single-page quotation is `text[sIndex-1 : eIndex]`.
*   A cross-page quotation is the start page from `sIndex` to the end, every page in between in full, and the end page up to `eIndex`.

Validation against the 2,092 quotations whose text and ID are in the CFRA workbook:

| Quotations | Result |
| --- | --- |
| Single page: 1,850 | 1,842 identical after whitespace normalisation |
| Cross page: 242 | 236 identical ignoring whitespace at page joins |
| Remaining 14 | Differ only by bullet glyph or page-join spacing, or the workbook text had been edited by hand |
| All 4,665 in the project | Every position falls inside its page text |

Appendix A gives the byte layout and a reference parser.

### Verified format details (Kenya, 2026-12-15)

Checked by reading every entry of the Kenya file. They refine the table above and the reference parser in Appendix A.

*   **Entry names use uppercase hex.** `cnt_<MD5>_<bytes>` and `a_<MD5>_<bytes>`. Validate names case-insensitively. The byte count in the folder name always equals the size of the `content` entry.
*   **Atlas's MD5 values are not reliable.** `content@md5` and `attachment@md5` differ from the real MD5 of the stored bytes for 34 of 85 PDFs and 34 PLUT files. Sizes always match. Never fail on an MD5 mismatch. Calculate our own hash of the bytes for duplicate detection.
*   **`project.aprx`** starts with a UTF-8 byte order mark. Root element `storedHU`, attributes `version` (`26.0.102`) and `creatorVersion` (`26.1.2.34710`). Date attributes are ISO 8601 UTC (`2026-08-19T10:15:21Z`).
*   **Element names.** Codes are `tags/tag`, code groups `groups/tagGroups/tagGroup`, document groups `groups/documentGroups/documentGroup`, each with `item@target_guid` members. Quotations are `documents/document/layer/quotation` (every document has exactly one `layer`), with `location/pdfIndexLoc` and an optional `comment`. Codings are `links/tagQuotLink`: `source_guid` is the code, `target_guid` is the quotation. `relations/quotQuotRel` and `tagTagRel` are relation type definitions, not data, and are ignored.
*   **Same PDF added twice.** Two `document` elements can point at one `medium`. Kenya has one such pair (86 documents, 85 distinct PDFs). Page totals therefore differ: 6,032 pages counted per document, 5,975 pages stored in the 85 PLUT files.
*   **A PLUT can have zero pages.** One Kenya PDF (NASIP 2026-2027, no quotations) has a 12-byte PLUT: the header and nothing else. It is a valid document without a text layer, not an error.
*   **Cross-page figures.** 300 of the 2,678 coded quotations span pages (10 span three or more). Counting uncoded quotations too, 727 of 4,665 do.
*   **Comments.** The `content` is a container with a 132-byte header. The text is UTF-16LE from the offset in the uint64 at byte 0x18 (132 in all 29 Kenya comments) to the offset in the uint64 at byte 0x20. Formatting data follows and must be ignored. The text ends with U+2029 (paragraph separator), which is removed; any other U+2029 is a paragraph break. Of the 29 comments, 15 belong to quotations, 1 to a code, 1 to the project and 12 to relation types.
*   **Users.** Kenya has 3 users, one of them the `ATLAS.ti` system user. Every quotation and coding was made by one coder.
*   **The `pass` attribute** of `hermUnit` is a project password. It is never read or stored (section 10).

**Caveat:** the PLUT format is undocumented and was reverse-engineered from one project made with one Atlas version. See risks in section 13.

### Kenya project in numbers

| Item | Count |
| --- | --- |
| Documents | 86, backed by 85 distinct PDFs (one PDF was added twice) |
| Pages | 6,032 |
| Document groups | 3: Acts (38), Strategies, Plans and Constitution (29), Policies (19) |
| Quotations | 4,665, all in PDFs |
| Coded quotations | 2,678, across 75 documents |
| Uncoded quotations | 1,987, bulk-created on 2026-05-22 |
| Documents with no coded quotation | 11 |
| Codes | 29: 16 priority action codes, 12 score codes, 1 `Constraint` |
| Codings | 5,653 |
| Quotations with a comment | 15 |
| Atlas users | 3 |

How the 2,678 coded quotations are coded:

| Combination | Quotations |
| --- | --- |
| Priority action + score | 2,190 |
| Priority action + `Constraint` | 418 |
| Priority action only | 60 |
| Score and/or `Constraint`, no priority action | 8 |
| Priority action + score + `Constraint` | 2 |

| Property | Quotations |
| --- | --- |
| One priority action | 2,365 |
| Two or more priority actions | 305 |
| More than one score code | 17, of which 11 become a single score once 4.1 to 4.3 collapse to 4, leaving 6 real conflicts |
| Spanning more than one page | 300 (11%), of which 10 span three or more pages |

## 4\. Mapping to the platform

| Atlas.ti | Platform | Notes |
| --- | --- | --- |
| Project | `assessments` row | The assessment is registered in the normal way first. The import runs inside it. |
| Document + embedded PDF | `policy_documents` + media in `policy-documents` | Name from the Atlas document name. Year suggested from a trailing `_YYYY`. Language defaults to the assessment's. |
| Document group | `policy_documents.document_type_id` | Each group is mapped to a document type in the mapping step (5.5, 6.3). |
| Quotation (coded) | `extracts` row | Text from PLUT. Page from `sPage`. Offsets found by anchoring (section 7). |
| Quotation (uncoded) | not imported | Counted in the import report. |
| Priority action code | assessment `priority_actions` row, then `extract_priority_action` | The code becomes, or is matched to, one of the assessment's own priority actions (5.3, 6.3). |
| Score code | `extract_priority_action.score_id` | Through the confirmed code mapping. The score goes on the quotation's priority action link. Atlas does not record which score goes with which action, so see section 8. |
| `Constraint` | `extract_priority_action.score_id` | The `Constraint` score category, which has no numeric value (5.2). |
| Code group (recommendation) | `priority_actions.recommendation_id` | Pre-fills the recommendation of each priority action. Confirmed by a person in the mapping screen. Recommendations themselves are never created or edited by an import. |
| Quotation comment | import provenance | Shown in review and available to exports. Only 15 in Kenya. |
| Created/modified user and date | import provenance | Atlas users are not matched to platform users. |
| Uncoded search terms, themes, statements | none | Atlas has no equivalent. |

Imported extracts are stored as `automatic = false`, `verified = true`: they are human-coded.

### 4.1 Source-independent core and source adapters

Only the first of three layers depends on Atlas.ti.

| Layer | Content | Depends on the source tool? |
| --- | --- | --- |
| Prerequisites | Cross-page extracts (5.6), score scale (5.1, 5.2), per-assessment priority actions (5.3), document type (5.5), assessment admin policy, `verifiedExtracts` fix (5.4) | No |
| Core | Import state machine and jobs, staging tables (9), code mapping and aliases (6.3), anchoring service (7), build, review queue (8), roll back (6.6), artisan command and upload | No |
| Source adapter | Reads one file format and produces the normalised project below | Yes. Atlas.ti is the first and only adapter. |

**Adapter contract.** An adapter checks that it supports a file and version, parses it, and returns a normalised project. It does not write to the platform's own tables.

```php
interface ProjectParser
{
    public function format(): string;                     // key such as "atlasti"
    public function supports(string $path): bool;         // format and version gate
    public function parse(string $path): ParsedProject;   // normalised, source-neutral
    public function openDocument(string $path, ParsedDocument $d); // stream of the original PDF (the adapter keeps no state, so it needs the path)
}
```

`ParsedProject` carries:

*   Project: source id, source version, name.
*   Documents: source reference and id, name, groups, page count, content hash, optionally the text of each page.
*   Codes: source id, name, groups, description.
*   Quotations: document, start page, end page, optional start and end character index, text, comment, author, dates, and the source's own position in `source_position` (JSON).
*   Codings: which codes are applied to which quotations.

**What an adapter may not assume the core has.** Page numbers are the common ground. Character indexes and whole-page text are optional, because another tool may store positions in a different form (for example, page and rectangle). If a source gives positions but no quotation text, the adapter must recover the text itself. The anchoring service only matches text to the platform's page content. It never reads source positions.

**One adapter now.** Do not build a plug-in system. One interface, one registry and one implementation are enough. Review the interface when the second adapter is written. Source-specific details go in `source_position` and the staging JSON columns rather than in new columns.

**Naming.** Staging columns and screens use "source", not "Atlas", except in the Atlas.ti adapter itself. The patterns used to classify codes (`<n>.<n>_…`, `APIIS <value>_…`, 6.3) are a team's naming habit, not an Atlas.ti feature, and belong in a replaceable classifier.

## 5\. Prerequisites outside the importer

These block a useful import but are not part of the import code.

### 5.1 Score scale

*   `scores` currently holds three rows (1, -1, 2) from the earlier three-level scheme.
*   Needed: nine rows for -4, -3, -2, -1, 1, 2, 3, 4, 5, named as in Scoring Doc 1 (Nominal, Programmatic, Institutionalized, Operationalized, Exemplary, and the four regressive levels).
*   Two places hard-code the old scheme and must change: `app/Filament/App/Resources/Extracts/Tables/ExtractTable.php:63-68` (colours by score value 2 and -1) and `resources/js/components/ExtractsSidebar.vue:61-63` (colours by `score_id` 2 and 3). Both now colour by the score's `group`. Done 2026-12-07.
*   Scores on the old scheme do not translate. The three old rows are replaced, and the score is cleared on any existing extract (the foreign key is set to null when a score is deleted). Existing assessments will be reassessed.
*   `scores` gets a required `group` field: alignment (1 to 4), going beyond (5), perverse incentive (-1 to -4), constraint. Aggregation then does not depend on the sign or size of the value.
*   **Status: built 2026-12-07.** Migration (`group`, `description`, nullable `score`), `ScoreGroup` enum, `ScoresTableSeeder` (the nine scores and `Constraint`, from the scoring document), colours by group in the extracts table and the viewer sidebar, and tests. The `group` column is still nullable in the database, although every seeded row has one. **Deploying:** the seeder replaces the old rows and clears the score on every existing extract, so it must be run once on each environment (`php artisan db:seed --class=ScoresTableSeeder`), after a backup. Production's current scores have not been checked (see `atlas-ti-import-phase1-inputs.md`, D5).

### 5.2 `Constraint`

423 Kenya quotations carry `Constraint`. Scoring Doc 1 treats it as unscored. In Atlas it sits with the score codes, and in practice it replaces a score: 418 of the 423 have no numeric score.

Decided: `Constraint` is a tenth score category with no numeric value. In the Kenya project it is used in place of a score.

*   Make `scores.score` nullable and add a `Constraint` row. Nulls are left out of all aggregation.
*   A priority action on an extract has one score, so it cannot be both scored and a constraint. Five Kenya quotations carry both. They go to the review queue (section 8).

### 5.3 Per-assessment priority actions

Today `priority_actions` is one global table of 23 rows whose primary key is the code itself (`'1.1'`). Extracts, statements, themes, search terms and default search terms all point at it. Proposal: handle priority actions as keywords are handled. A default list is managed centrally, copied to each assessment when it is created, and the copy is then editable by that assessment.

This is a platform change in its own right. The importer depends on it, and it is useful without the importer.

#### Review: does the idea hold?

Yes, and the Kenya project makes the case more strongly than "slight variation" suggests. Comparing Kenya's 16 priority action codes with the platform's list by name (a first reading, to be confirmed by the team):

| Kenya code | Closest platform action | Result |
| --- | --- | --- |
| `1.1_Integrate AE and RA in policies & plans` | 1.1 | Same number, same action |
| `2.1_Data collection, analysis & information sharing` | 2.1 | Same |
| `2.2_Holistic performance assessments` | 2.2 | Same |
| `2.3_Assess agroecology contribution to FSN` | 2.3 | Same |
| `3.1_Diversified production & healthy diets` | 3.1 | Same |
| `4.1_Public & private research investment` | 4.1 | Same |
| `5.2_Inclusive participation in decision-making` | 5.2 | Same |
| `1.2_Enhance policy coherence & coordination` | 1.3 | Different number |
| `3.2_SDGs & climate contributions of AE` | 3.5 | Different number |
| `4.3_CFS-Horizontal knowledge sharing` | 4.5 (and its duplicate 4.4) | Different number |
| `5.1_Address root causes of inequality` | 1.4 | Different number **and different recommendation** |
| `5.3_Harness market mechanisms in policies` | 1.2 | Different number **and different recommendation** |
| `CFS_Alternative to chemical pesticides` | 3.2 | No number in Atlas |
| `CFS_Investment in SMEs` | 3.3 | No number in Atlas |
| `4.2_Participatory research, training & education` | 4.2 or 4.3, unclear | Needs a decision |
| `3.3_Soil health & recycling` | none obvious | New action |

*   About 7 of 16 line up. Six Kenya numbers (1.2, 3.2, 3.3, 4.3, 5.1, 5.3) exist in the platform list and mean a different action there.
*   Around 7 platform actions have no Kenya code at all (2.4, 3.4, 3.6, 5.1, 5.3, 5.4 and one of 4.2/4.3).
*   No single global list fits both Kenya and Senegal, whose codebook follows the published tracker numbering. A per-assessment list removes the question "which code frame is correct?" instead of answering it.
*   Because outputs are mainly at recommendation level and recommendations stay global, assessments with different priority action lists remain comparable where it matters.

Where it does not simply carry over from keywords:

*   **Keywords are leaves. Priority actions are parents.** Nothing points at a search term except the extract pivot. Five tables point at a priority action, and about 60 files reference the model. This is a much larger change than adding `default_search_terms` was.
*   **The primary key is the code.** A per-assessment row cannot use `'1.1'` as its key. Rows need a surrogate ID plus a `code` column that is unique within the assessment. Every foreign key changes type.
*   **A link back to the default is needed.** Keywords keep no record of which default they came from. Priority actions should (`default_priority_action_id`, nullable): to copy default keywords onto the right action, to let import auto-mapping recognise an action that has been renumbered, and to keep priority-action-level comparison across assessments possible later.
*   **The recommendation link becomes the thing that must be right.** If presentation is by recommendation, every priority action must have exactly one recommendation. See below.
*   **Default edits do not reach existing assessments.** Same as keywords. Correcting a typo in the default list will not correct 30 assessments. Accept this, or add an explicit "apply to assessments" admin action later.
*   **A similar link was removed before.** `assessment_priority_action` was dropped in October 2025 (commit `68f4fdc`) for simplicity, when every assessment was thought to use the same list. That is no longer the case, so the reason for removing it does not apply.

**Recommendation of an action.** Kenya's code groups are the same five recommendations with reworded titles, but Kenya places two actions under recommendation 5 that the default list has under recommendation 1 (root causes of inequality, market mechanisms). Decided: the code's leading number sets the recommendation. Kenya's `5.1` and `5.3` therefore count towards recommendation 5 in the Kenya assessment, whatever default they are linked to. The consequence is accepted: recommendation-level results are like for like across assessments only to the extent that teams number their actions consistently, and that is for the assessment teams to manage.

**Alternative considered:** keep the global list and add per-assessment hide, rename and extra rows. Rejected: the same number meaning different actions in different assessments makes shared rows awkward, and every query would need the override logic.

#### Data model

| Table | Change |
| --- | --- |
| `default_priority_actions` | Built 2026-12-10. The default list, managed in the admin panel. Integer `id`, unique `code`, `number`, `name`, `short_name`, `recommendation_id`. |
| `priority_actions` | Built 2026-12-10. `id`, `assessment_id` (cascade on delete), `recommendation_id` (required), `default_priority_action_id` (nullable, null on delete), `code`, `number`, `name`, `short_name`, the two generated `code_and_…` columns. Unique on (`assessment_id`, `code`). `import_id` (nullable, null on delete) was added 2026-12-15 with the mapping backend: it marks the actions that confirming a mapping created. |
| `default_search_terms` | `priority_action_id` becomes `default_priority_action_id` (integer, foreign key to `default_priority_actions`). |
| `search_terms`, `themes`, `statements`, `extract_priority_action` | `priority_action_id` changes from the string code to the integer ID of the assessment's own row, with a real foreign key (cascade on delete and update; `themes` and `statements` had no foreign key before). |

Naming follows the keyword pair (`default_search_terms` / `search_terms`), so the `PriorityAction` model stays the thing extracts link to.

#### Behaviour

*   **On assessment creation:** copy every default priority action into the assessment, then copy default search terms onto the copies through the default link. This replaces the current hook in `Assessment::booted()`, which copies search terms only.
*   **Editing:** assessment admins own their assessment's priority actions. They can add, rename, renumber and delete actions in the Setup area, next to keywords, including after extracts exist. Other members cannot. Platform admins edit the default list.
*   **Code:** required, unique in the assessment, in the form `<recommendation>.<number>` with the recommendation from 1 to 5. Lists sort by code in natural order (so 4.10 follows 4.9), not by ID.
*   **Recommendation:** not chosen separately. `recommendation_id` is set from the code's leading number whenever the code is saved. Renumbering `1.4` to `5.1` moves the action to recommendation 5. The default link plays no part in this.
*   **Deleting:** blocked while the action has extracts, statements or themes. The user reassigns or removes those first. Deleting an action deletes its keywords.
*   **Scoping:** an extract may only be linked to priority actions of its own assessment. Validation in `ExtractController` currently checks only that the ID exists.

#### Decisions made while building (2026-12-10)

*   **The API and the viewer use the integer id**, and show the `code` to people. An id does not change when an admin renumbers an action. The viewer loads recommendations with their priority actions from `GET /policy-documents/{document}/recommendations`. `GET /recommendations` now returns recommendations only.
*   **`number` column.** The part of the code after the dot, set with `recommendation_id` whenever a row is saved. Lists sort by (`recommendation_id`, `number`), which gives natural order with the same query on SQLite and MySQL.
*   **Foreign keys cascade, deletion is guarded in the app.** A `restrict` on `themes` and `statements` blocked deleting an assessment for good (found on a MySQL copy). `PriorityAction::deleting` refuses to delete an action that has extracts, statements or themes.
*   **`Recommendation::priorityActions()` was removed on purpose.** A recommendation has no list of priority actions of its own any more. Use `$assessment->priorityActions()`. There is no global scope, because jobs, exports and the API run without a tenant.
*   **The Extracts page tab (`?tab=`) is the priority action id.** An id that is not a number, or that belongs to another assessment, falls back to the first action of the assessment.
*   **Seeders.** `DefaultPriorityActionsTableSeeder` has the 22 actions (4.4 merged into 4.5). `DefaultSearchTermsSeeder` looks the default action up by code. `ImportDefaultSearchTerms` stops without changing anything when a CSV code is not in the default list.

#### Migrating existing data

*   For every assessment, including soft-deleted ones: copy the default list, then repoint `extract_priority_action`, `statements`, `themes` and `search_terms` from the code to the new row, matching on assessment and code.
*   The default list is the published tracker's 22 actions. The platform's 4.4 and 4.5 are merged into one action, 4.5, as numbered in the tracker. Default keywords and any existing rows on 4.4 move to 4.5.
*   Existing data does not need to survive in a meaningful form, because existing assessments will be reassessed. The repointing above is there so that nothing breaks, not to preserve results. It needs no rehearsal against production beyond a normal backup.
*   One-way migration, in two files. `…100000_create_per_assessment_priority_actions` only adds (new tables and `priority_action_id_new` columns, filled by assessment and code) and can be reversed. It first checks the data and stops, before changing anything, if a row points at an unknown action or an extract has no assessment. `…110000_switch_to_per_assessment_priority_actions` switches the columns, drops the old table and cannot be reversed. MySQL cannot roll back schema changes, so the second file checks what is done at each step and can be run again after a failure.
*   4.4 is merged into 4.5 only when both exist. An extract linked to both keeps one link and its score. The local development database already has 22 actions.
*   Tested: `tests/Feature/Database/PerAssessmentPriorityActionsMigrationTest.php` builds the old structure on a scratch SQLite file and checks every table. Also rehearsed on a MySQL copy of the development database (14 assessments, 5,906 extract links): all counts kept, no link across assessments.
*   **Deploying (staging):** back up the database first. Empty the queue before migrating (queued search jobs hold the old string ids). Ask users to reload after deployment, because an open page still sends the old codes.

#### Code that changes

Found by search, not exhaustive:

*   `Assessment::booted()` creation hook.
*   `PolicyDocumentAutoSearch` (`PriorityAction::all()`) and `PolicyDocumentAutoSearchForPriorityAction`.
*   `AppPanelProvider` navigation (`PriorityAction::orderBy('id')`, and the `?tab=` parameter, which is the code today).
*   `RecommendationController@index` and `resources/js/composables/priorityActions.ts`: `/recommendations` returns the global list and has no assessment in the request. IDs are typed as strings in the front end.
*   `ExtractController`, `PolicyDocumentController`, `ExtractTable`, `StatementEditor`, `ThemesForExtractsTable`, `SearchTermForm`, `AssessmentOverview`.
*   Permissions: `assessment_user.is_admin` exists but nothing in `app/` read it when this was written. Restricting priority action editing and imports to assessment admins needs a policy built on it. Status 2026-12-15: `User::isAssessmentAdmin()` and `Assessment::admins()` exist (2026-12-07) and Setup > Priority Actions uses them. There is no screen that sets the flag, so nobody can be an assessment admin yet (section 14, step 4).
*   Exports: `PriorityActionExport`, `RecommendationExport`, `AllRecommendationsExport`, `DocumentSummaryExport`.
*   Admin panel: `PriorityActionResource` and the two relation managers become the default list. `ImportDefaultSearchTerms` command.
*   Seeders, factories and tests.

Two existing defects go away with this change. Both were found by reading the code and have not been reproduced:

*   `PolicyDocumentAutoSearchForPriorityAction` loads `$this->priorityAction->searchTerms`, which is every assessment's keywords for that action, not only the keywords of the document's assessment. One assessment's keyword edits can change another's automatic search results.
*   `PriorityActionExport` counts themes and extracts per priority action across all assessments, although the sheet is for one assessment.

### 5.4 Existing bug that the import would expose

`PolicyDocument::verifiedExtracts()` chains `->where('verified', true)->orWhere('automatic', false)` without grouping. The generated count query is `(policy_documents.id = extracts.policy_document_id and verified = ? or automatic = ?)`, so every document's "verified extracts" count includes every non-automatic extract in the database. An import adds thousands of non-automatic extracts. Fix by grouping the condition, as `Assessment::verifiedExtracts()` already does.

**Status: fixed 2026-12-04** (`PolicyDocument::verifiedExtracts()` now groups the condition) and tested in `PolicyDocumentTest`.

### 5.5 Document type

Policy documents have no type today. Atlas projects group documents by instrument (Kenya: Acts, Policies, and "Strategies, Plans and Constitution"), and the scoring document leaves open whether aggregation is per instrument.

*   New reference table `document_types` (name): one global list, managed by platform admins like recommendations.
*   Nullable `policy_documents.document_type_id`. Added to the normal document upload and edit forms, to the document list as a column and filter, and to the exports.
*   Proposed seed: Act, Policy, Strategy or plan, Constitution, Other. Kenya's combined group would then need splitting by hand for the constitution. The contents of the list are to be confirmed with the team.
*   **Status: built 2026-12-07.** Tables, `DocumentType` model, `DocumentTypesTableSeeder` with the proposed list, an admin screen (Admin panel > Document types), a select on the document form, a column and a filter on the document list, and a column in the Policy Documents export. The bulk upload page does not ask for a type: documents uploaded there have none until edited. The list itself is not yet confirmed with the team (open question 2). The seeder has to be run on each environment (`php artisan db:seed --class=DocumentTypesTableSeeder`).

### 5.6 Extract model review

Reviewed 2026-12-03. The cross-page question is decided. Two further points are still open and should be settled together with it, so that `extracts` changes once.

The review covered four points:

*   **Cross-page spans. Decided.** An extract belonged to one page. 300 of Kenya's 2,678 coded quotations (11%) span pages. `extracts` gains a nullable `end_page_number`. `page_number` and `start_offset` locate the start, `end_page_number` and `end_offset` the end. A null `end_page_number` means a single-page extract and behaves as today. Offsets stay relative to one page's markdown.
    *   Rejected: document-wide offsets. A change in text extraction (a new pymupdf4llm version, OCR settings) would then shift every later extract. With per-page offsets the effect is confined to one page. Also rejected: a table of segments per extract. It is not needed while an extract is one contiguous range, and it can be derived from this model later.
    *   Code that changes:
        *   Migration: nullable `end_page_number` on `extracts`. Existing rows need no data change.
        *   `ExtractRequest`: `end_page_number` is nullable, an integer, and not less than `page_number`. On one page, `end_offset` must be greater than `start_offset`. Also replace `authorize()`, which returns true (see 10).
        *   `PolicyDocumentController`: include `end_page_number` in the extract JSON.
        *   `resources/js/composables/extracts.ts` (`confirmExtract`): find the start and end pages from the start and end of the selection. Convert each offset against its own page's character map. Today only the start page is looked up, so a selection across pages is stored with wrong offsets. This is an existing defect.
        *   `resources/js/components/Assessment.vue` (`renderPageContent`): for each page, apply the extract from its start offset to the end of the page (first page), over the whole page (middle pages), or from the top to `end_offset` (last page). Filter extracts by page overlap, not `page_number ===`. Include the page in list keys in `ExtractsSidebar.vue`.
        *   `Extract` model: a helper for "extracts overlapping page N". The global ordering by `page_number`, `start_offset` stays.
        *   Display and exports (`ExtractTable`, `ExtractForm`, `ExtractExport`, `ExtractByRecommendationSheet`): show a page range such as "12–13".
        *   Automatic search is unchanged. It only creates single-page extracts.
        *   Tests: `ExtractControllerTest`, `ExtractTest`, and a viewer test for a selection across two and three pages.
*   **What a position is. Decided.** Extracts stay offsets into per-page markdown, anchored by page number. The page is exact, so only the position inside a page depends on matching. Atlas stores positions against the PDF's own text. Section 7 exists only to bridge the two.
*   **A score for each priority action. Decided 2026-12-08.** Atlas allows any number of codes on a quotation. The score now belongs to the link between an extract and a priority action: `extract_priority_action.score_id`, nullable, with a unique pair of `extract_id` and `priority_action_id`. An extract can have a different score for each of its priority actions. A score must belong to a priority action: an extract with no priority action has no score. Like Atlas, a priority action cannot be linked twice to one extract, so it has at most one score on that extract. `extracts.score_id` is removed.
    *   Migration: the old extract score is copied to each of its priority actions, duplicates of the same pair are removed, then the column is dropped.
    *   API: `priority_actions` stays a list of ids. `priority_action_scores` is a map from priority action id to score id. The list endpoint returns both. A score for a priority action that is not on the extract is rejected.
    *   Viewer: the edit form shows one score selector for each chosen priority action. The sidebar colours each priority action by its own score. The score filter matches the scores of the selected priority actions, or any score when none are selected.
    *   Review Extracts table: the score column and the Edit + Verify form show and change the score of the priority action in the current tab.
    *   Exports: score counts read `extract_priority_action.score_id`, so one extract is counted once under each score it has.
    *   What stays open: Atlas does not record which score goes with which priority action on a quotation (section 8).
*   **Overlapping and nested quotations. Open.** Allowed in Atlas. The viewer nests highlights today.

The parser and staging tables (delivery step 1) do not write extracts and do not wait for the review. The build step does, and it depends on the cross-page change above. Sections 7 and 8 describe the import against the model with `end_page_number`. They are revised again only if the two open points change `extracts`.

## 6\. Import workflow

```
upload -> parse -> [1. confirm mapping] -> build -> [2. review] -> complete
                     human step                      human step
```

| Status | Meaning |
| --- | --- |
| `uploaded` | File stored. Parse queued. |
| `parsing` | Reading the project into staging tables. |
| `awaiting_mapping` | Human step 1. |
| `building` | Creating documents, extracting page content, anchoring, creating extracts. |
| `awaiting_review` | Human step 2. |
| `completed` | Review queue has no blocking items and the user has closed the import. |
| `failed` | Parse or build error. Message shown. Can be retried or rolled back. |
| `rolled_back` | Everything the import created has been removed. |

### 6.1 Upload

*   Entry point: an "Import from Atlas.ti" action in the assessment's Policy Documents area, visible to that assessment's admins and to platform admins.
*   Expected sequence: a platform admin creates the assessment and assigns its admin. Either of them then uploads the project.
*   The assessment must already exist, so title, jurisdiction, language, year and team come from the normal registration wizard. It therefore already has its copy of the default priority actions and keywords (5.3).
*   One active import per assessment.
*   Project files are large. Kenya is 420 MB. The standard Filament/Livewire file upload will not cope, so this needs chunked upload.
*   The same pipeline is also started by an artisan command that takes a server path and an assessment. Build this first: it unblocks everything else and covers the case where staff run the legacy imports.
*   Reject a file whose project GUID and content hash match an import already present on the assessment.

### 6.2 Parse (automatic)

*   Done by the source adapter (4.1). For Atlas.ti: check it is a zip with a `project.aprx`, and check the format version and PLUT header. Any 26.x project file version is accepted. A version other than `26.0.102`, or a file not saved by ATLAS.ti for Windows, gives a warning in the import report, because only that combination has been tested. Other major versions and unknown PLUT headers fail with a clear message rather than guessing.
*   Stop if the project has no codes, or no coded quotation that can be read. A changed file format could look like an empty project, so the message names the file version when it is newer than `26.0.102`.
*   Read documents, quotations, codes, code groups, document groups, links and comments into staging tables (section 9).
*   Atlas.ti adapter: recover quotation text for every coded quotation from PLUT, and keep each page's text in `import_document_pages`.
*   Detect duplicate documents by content hash.
*   Produce the import report: counts as in section 3, plus anything unsupported (non-PDF documents, quotations with no text).
*   Run auto-mapping (6.3) and move to `awaiting_mapping`.
*   Nothing is written to `policy_documents`, `extracts` or `priority_actions` at this stage.

### 6.3 Human step 1: confirm mapping

One screen, two parts: codes and documents. Confirming it changes the assessment's priority actions, so it is done by an assessment admin or a platform admin.

#### Codes

Every Atlas code is listed with: name, code group, number of quotations, number of documents, description if any, three sample quotations, a status, and a target.

Target is one of:

*   a priority action of this assessment (detail below)
*   a score
*   `Constraint`, which is one of the scores
*   ignore: the code is dropped, and quotations still import if they have other mapped codes

Type is inferred from the name pattern (`<n>.<n>_…` or `CFS_…` for priority actions, `APIIS <value>_…` for scores in Kenya) and from code group membership. The user can override it. The inference is a replaceable classifier (4.1): these patterns are one team's naming habits, not a property of Atlas.ti.

##### Priority action codes

The project's code frame becomes the assessment's priority action list. Each priority action code is therefore not mapped onto a fixed global list. It is turned into one of the assessment's own actions, with these fields on its row:

| Field | Pre-filled from | Notes |
| --- | --- | --- |
| Code | The number prefix of the Atlas name (`4.3`) | Required, unique in the assessment, in the form `<recommendation>.<number>`. A code with no number (`CFS_…`) must be given one here, or be renamed in Atlas and the project uploaded again. Suggested: the next free number in the recommendation of its code group, or of its linked default if it has no group. |
| Short name | The Atlas name without its prefix | Editable. |
| Full text | The linked default's text, else the Atlas code description, else the short name | Editable. |
| Recommendation | The leading number of the code | Shown, not edited separately: `5.x` is recommendation 5. To move an action, change its code here or in Atlas. |
| Default link | Auto-mapping, below | Optional. Says "this is the assessment's version of default action X". The action already copied into the assessment from that default is updated in place, so its keywords are kept. With no link, a new action is created with no keywords. |

Auto-mapping proposes the default link and gives each code one status:

| Status | Shown as | Rule |
| --- | --- | --- |
| Matched | green | A previously confirmed alias with exactly this code name exists. Or: the number equals a default action's code **and** the name is a close match to that action's name or short name. |
| Suggested | amber | The name is a close match to a default action with a different number, or with no number in Atlas. The link is pre-filled. |
| New | amber | No default action is a close match by name. No link is pre-filled, including when the number happens to match a default. Confirming creates a new action. |

Rules:

*   A number-only match is never green and never pre-fills a link. In Kenya, six of the 14 numbers match a default action that means something else (section 5.3).
*   Amber rows need an explicit confirmation each.
*   A notice, not a block, when the code's recommendation differs from the linked default's recommendation. Kenya's codes 5.1 and 5.3 are the examples: both will count towards recommendation 5. The user confirms, or goes back and renumbers in Atlas.
*   A notice when the code's leading number disagrees with its Atlas code group. The number wins.
*   A code whose number does not start with 1 to 5 cannot be confirmed until it is renumbered.
*   Two Atlas codes may be merged into one action. A warning shows the combined quotation count.
*   Two Atlas codes may not link to the same default unless they are merged.

**Default actions that no Atlas code uses.** They are listed under the codes with their keyword counts. Each has a "remove from this assessment" tick, on by default (decided): an action that was not in the project's code frame was not assessed, and leaving it in would show it as assessed with no evidence. An action that already has extracts, statements or themes cannot be removed here. Removing an action removes its keywords from the assessment.

##### Score codes

| Status | Shown as | Rule |
| --- | --- | --- |
| Matched | green | A previously confirmed alias with exactly this code name exists. Or: the numeric value has a `scores` row. Or: a sub-level code (4.1, 4.2, 4.3) collapsing to its whole-number level. |
| Not mapped | red | No candidate. The user picks a score or chooses ignore. |

##### Confirming

*   Every row is editable whatever its status.
*   The header summarises the state: "All 29 codes matched", or "20 matched, 9 need a decision".
*   "Confirm mapping" is enabled when no row is amber-unconfirmed or red. The user presses it even when everything is green. That press is the human step.
*   On confirmation, in one transaction: a snapshot of the assessment's current priority actions and keywords is stored on the import, then actions are updated, created and removed as confirmed. Created rows carry the `import_id`.
*   Each confirmed code is saved as an alias so that the next project using the same code names maps green. A priority action alias stores the default link, or "new" with its code and names. Aliases never point at another assessment's rows. They can be managed in the admin panel.

Kenya as an example, with the default list as the published tracker. Counts for priority actions follow the name comparison in section 5.3 and will shift with the matching threshold:

*   12 score codes and `Constraint`: matched.
*   7 priority action codes: matched.
*   7 suggested: five numbered codes whose action has a different number in the default list (1.2, 3.2, 4.3, 5.1, 5.3) and the two `CFS_` codes (67 and 47 quotations). 5.1 and 5.3 also carry the recommendation notice, and the two `CFS_` codes need a number.
*   2 new or unclear: `3.3_Soil health & recycling` and `4.2_Participatory research, training & education`.
*   About 7 default actions are unused and offered for removal.

That is the "20 matched, 9 need a decision" case. After confirmation the assessment has 16 priority actions, numbered as the Kenya team numbered them.

#### Documents

*   Each Atlas document group is mapped to a document type (5.5), or to none. Group names that match a type by name are pre-filled. Confirmed group-to-type pairs are remembered as aliases, as codes are.
*   Lists each Atlas document: name, group, document type, pages, coded quotations, duplicate flag.
*   A document's type comes from its group and can be changed per document. A document in no group, or in groups that map to different types, has no type until one is chosen. This does not block confirmation.
*   Default: import all, including the 11 with no coded quotation, since they were part of the assessed set. The user can untick any.
*   Duplicate PDFs are imported once. Quotations from both Atlas documents attach to the one policy document.
*   Editable before build: short title, document type, year, end year, language. These can also be edited afterwards in the normal document screens.

### 6.4 Build (automatic, queued)

Per document, as a queued job:

1.  Create the `policy_documents` row and attach the embedded PDF.
2.  Extract page content with the existing `PolicyDocumentExtractContent` job.
3.  Anchor each coded quotation to the page markdown (section 7).
4.  Create extracts, attach the assessment's priority actions and the score through the confirmed mapping.

Notes:

*   The existing listener `NewPolicyDocumentUploaded` chains content extraction and then the automatic search. Imported documents must skip the automatic search by default: it would add thousands of unverified automatic extracts to an assessment that is already coded. It stays available per document through the existing "run automatic search" action.
*   Requires a real queue. `.env.example` has `QUEUE_CONNECTION=sync`. Page extraction for 86 documents and 6,032 pages will take tens of minutes.
*   Progress is shown per document on the import page. A failed document does not fail the import: it is listed and can be retried.
*   Quotations with a blocking issue (section 8) are not turned into extracts yet. They wait in staging until resolved.

**Built 2026-12-16.** `ImportBuilder` starts the build (assessment admins and platform admins; the mapping must be confirmed) and moves the import to `building`, then to `awaiting_review` when the last document is done. `BuildImportDocumentJob` builds one document through `DocumentBuilder`: the policy document (name, short title and year from a trailing `_YYYY`, assessment language, mapped type, `import_id`), the PDF from the project file, the page content with `PdfPageExtractor` (the same Python step as the upload job, run inside the job so the listener's chain is not needed), then `QuotationExtractBuilder` for its quotations. Things the spec did not say:

*   **A failed document** keeps its error in `import_documents.build_error` and does not stop the others. A job that dies (a killed worker) is marked failed too, so the import is released. "Retry failed documents" builds them again.
*   **Quotations of documents that are not built** (left out, duplicates, no readable PDF) become `skipped` with the flag `document_not_imported`, so nothing stays pending.
*   **Skipped quotations** also include those with empty text (`empty_text`) and those coded only with ignored codes (`only_ignored_codes`).
*   **The pairing rules of section 8** are in `QuotationPairing`. Codes that map to the same score count once, so the 4.1 to 4.3 sub-levels never conflict. A quotation with a blocking flag gets no extract and status `needs_review`; its anchor is kept in staging (`anchor_tier`, `anchor_start_offset`, `anchor_end_offset`) so the review queue can create the extract later through `QuotationExtractBuilder::createExtract` without anchoring again.
*   **Status of a built quotation:** `built` with no flags, `needs_review` when an anchor flag is open.
*   **Page count rule changed.** Section 11 says a document whose page count differs from the platform's gets `anchor_page_only` on all its quotations. The build does not force that: anchoring is by text, so a quotation that is found exactly on its page is right whatever the page count. A quotation whose anchor is approximate or page only on such a document also gets the flag `page_count_mismatch`, as a hint for the reviewer. Confirmed by Dan Tang on 2026-12-16; not yet reviewed by the wider team.
*   Imported documents do not set the document's `processing` flag, so no processing events are broadcast.
*   **Checked on the Kenya file** on a rehearsal database (MySQL): three documents built, 66 coded quotations, 66 extracts (11 across pages), the same tiers as the benchmark (46 exact, 14 high, 4 approximate, 2 page only), every extract with its score. Rolling back deleted them and the documents and PDFs, and put back all 22 priority actions and 272 keywords.

**Roll back** is `ImportRollback`. Besides the spec's rule it: forces the import to `rolled_back` first, so a build job still in the queue stops when it starts; deletes the extracts (also soft-deleted ones) before it looks at the documents and the priority actions, so an action used only by the import is removed; reverts actions in place with the two-phase code swap; puts removed actions back with their ids and keywords; keeps and lists an import-created action that people use now. The aliases saved at confirmation stay. The result is stored in `imports.report`. `php artisan import:build {import} [--retry] [--sync]` and `import:rollback {import} [--force]` do the same from the command line; the import page has the buttons.

### 6.5 Human step 2: review

See section 8.

### 6.6 Complete and roll back

*   **Complete:** allowed when no blocking item is open. Non-blocking items may be left open. The import report is kept.
*   **Roll back:** available at any status. Deletes the extracts the import created, the policy documents it created (unless someone has since added their own extracts to them, in which case those documents are kept and listed), and the staging rows. The assessment itself stays.
*   **Roll back and priority actions:** the assessment's priority actions and keywords are restored from the snapshot taken at mapping confirmation. Actions the import created are deleted, removed ones are put back with their keywords, and changed codes, names and recommendations are reverted. An import-created or import-changed action that has since gained extracts, statements, themes or keywords from outside the import is kept as it is and listed.

## 7\. Anchoring quotations to page content

### The problem

*   The platform shows a document as per-page markdown (`policy_document_pages.content`, produced by pymupdf4llm) and stores an extract as `page_number`, `start_offset`, `end_offset` into that markdown. `start_offset` is inclusive and `end_offset` exclusive.
*   Atlas's page text and the platform's page markdown come from different engines. Atlas text is in content-stream order with CRLF line breaks. The markdown has formatting characters, reflowed tables, layout-based reading order, and headers and footers removed.
*   So the page is known exactly, and the position within the page has to be found by matching text.

### Method

For each page segment of a quotation:

1.  Normalise both the segment and the page markdown: Unicode-fold, lower-case, keep letters and digits only. Keep a map from normalised positions back to raw markdown offsets.
2.  Exact match of the normalised segment in the normalised page. If it occurs once, done. If it occurs more than once, choose the occurrence whose relative position on the page is closest to the Atlas position.
3.  Otherwise match line by line, using the line breaks in the Atlas text, and take the span from the first to the last matched line.
4.  Grade the result:

| Tier | Condition | Outcome |
| --- | --- | --- |
| Exact | Step 2 succeeds | Extract created with offsets. No flag. |
| High | At least 85% of the text found, and the span is no more than 1.5 times the expected length | Extract created with offsets. No flag. |
| Approximate | At least 50% found | Extract created with offsets. Flag `anchor_approximate`. |
| Page only | Less than that | Extract created on the page with `start_offset = end_offset = 0`, so no highlight. Flag `anchor_page_only`. |

The extract's `extract` text is always the Atlas text, whatever the tier. A weak anchor affects only where the highlight is drawn, never what was coded.

### Cross-page quotations

11% of Kenya's coded quotations span pages, 10 of them three or more. Decided (5.6): an extract keeps `page_number` and `start_offset` for its first page and gains a nullable `end_page_number`, with `end_offset` on that page. `end_page_number` is null for a single-page extract.

*   A page segment is the part of a quotation on one page. The first segment runs from its start to the end of the page. Middle pages are whole. The last segment runs from the top of its page to the end. Each segment is anchored separately, by the method above.
*   `start_offset` comes from the first segment and `end_offset` from the last. Middle pages need no offsets.
*   A short segment at a page edge that cannot be found is dropped from the highlight without a flag: it is usually a running header, footer or page number, which the platform's markdown excludes. If the first or last segment cannot be found, the tier follows the remaining segments. If none is found, `anchor_page_only` applies.
*   Staging keeps every quotation's source start and end page and positions, and the source's page text where the adapter provides it (section 9), so anchoring can be run again without the original file.
*   The stored text has running headers and footers removed from page joins where they can be identified.
*   Viewer, API, validation and exports: see 5.6.

### Possible improvement: page-level alignment

The method above matches each quotation's text on its own. A later improvement is to align a source page's text with the platform's page markdown once, which gives a position map for every quotation on that page. It copes better with repeated phrases and with line breaks. Benchmark it on the Kenya set before building it. It cannot recover text that the platform's markdown does not contain (table pages treated as pictures, headers and footers). That limit is the reason 100% mapping cannot be guaranteed.

### Prototype result

Measured on 5 of the 86 Kenya documents (388 pages, 665 coded quotations), using platform-identical page markdown and a quick implementation of the method above:

| Tier | Single page (555) | Cross page (110) |
| --- | --- | --- |
| Exact | 78.9% | 14.5% |
| High | 3.4% | 0.9% |
| Approximate | 5.9% | 36.4% |
| Weak or not found | 11.7% | 48.2% |

*   Expect roughly four in five single-page quotations to highlight correctly with no attention. Cross-page needs a better segment-level method than the prototype's.
*   The sample is small and skewed: the National Agroecology Strategy supplies over half of it and most of the failures, because it is table-heavy.
*   There is a hard limit that better matching cannot remove: text Atlas could see that is not in the platform's page content at all. Causes seen: pymupdf4llm treats some table pages as pictures and `PolicyDocumentExtractContent` strips that "picture text"; headers and footers are excluded.
*   A production implementation should be benchmarked on all 86 documents before the thresholds are fixed.

### Built and benchmarked (2026-12-16)

The anchoring service is built in `app/Imports/Anchoring` (`QuotationAnchorer`, `SegmentMatcher`, `NormalisedText`, `StagedQuotationSegmenter`). It works from text and page numbers only, so it does not depend on the source. Differences from the method above, found while building it:

*   **Offsets are UTF-16 code units.** The viewer uses JavaScript string indexes, so a character outside the Basic Multilingual Plane (an emoji) counts as 2. `NormalisedText` keeps the map in those units, and `end_offset` is just after the last letter or digit found, so trailing punctuation is not highlighted.
*   **Step 2b, stray characters at the ends.** If the whole segment is not found, up to 6 characters are taken off either end (a footnote number, a bullet) and the rest is searched whole (at least 20 characters). It grades as high when 85% or more is left.
*   **Step 3 cuts a missing line in halves** (down to 16 characters) and keeps the matches that stay in the source's order and inside a window of three times the segment's length (dynamic programming). Lines that are still missing are tried in the gap between two matches, with pieces as short as 4 characters.
*   **Running headers and footers.** On a quotation that crosses pages, up to three short lines at the top of the last segment (or the bottom of the first) that are not found are taken out of the denominator, because Atlas read the running header or footer and the platform leaves it out.
*   **Middle pages are not matched**: they are shown whole. A short first or last segment (under 60 letters and digits) that is not found is dropped without a flag. A long one that is not found weakens the tier to approximate.

**Benchmark.** `php artisan import:anchor-benchmark atlasti <file> --cache=<folder> --report=<json>` reads the project, extracts every PDF with the platform's own extraction (`PdfPageExtractor`, shared with the extraction job) and anchors every coded quotation. It does not touch the database. Result on the Kenya file: 74 documents with coded quotations (duplicates counted once), 2,669 coded quotations. Extraction took about 40 minutes on a 20-thread laptop (the Python step uses many cores); anchoring all quotations takes about 3 seconds.

| Tier | Single page (2,370) | Cross page (299) | All (2,669) |
| --- | --- | --- | --- |
| Exact | 81.1% | 10.0% | 73.1% |
| High | 4.3% | 27.4% | 6.9% |
| Approximate | 3.1% | 37.5% | 7.0% |
| Page only | 11.5% | 25.1% | 13.0% |

*   About 85% of single-page quotations get a trusted highlight (exact or high), against 82% in the prototype. Cross-page quotations improved from 15% to 37% trusted. The first version of the cross-page rule gave 28%; the header and footer rule and step 2b account for the rest.
*   **Edge segments must sit at the edge.** The last segment of a cross-page quotation has to start near the top of its page (within 400 letters and digits) and the first one has to end near the bottom; a match elsewhere is treated as not found. Without this, a short running header such as "CAP." matched the word "cap" far down the page and the highlight covered most of the page. The cost is a few cross-page quotations moving from high or approximate to page only.
*   **Most page-only cases are not matching failures.** 145 of the 272 single-page ones and 28 of the 75 cross-page ones are on pages where the platform holds almost no text (pictures or scanned tables that `PolicyDocumentExtractContent` strips, for example the National Agroecology Strategy, where pages 44 to 46 are empty). Of the other 127 single-page cases, 74 have most of their words on the page but in a different order (table cells joined with `<br>` and `|`) or with OCR errors (the Sugar Act scan). The other 53 were not looked at one by one.
*   **Next improvement, if wanted:** a word-level fallback that finds the stretch of the page with the most of the quotation's words would turn most of the reordered-table cases into approximate highlights (about 3% of all quotations). It is not built: the flags already send these to the review queue, and the page-level alignment above would cover them better.
*   The thresholds in the table at the top of this section stay as they are. Dave's review of the approach is still open. Anchoring is one service, so a different approach replaces only it.

## 8\. Review queue

A list of staged quotations with open flags, filterable by flag, document and code. Each item shows: quotation text, document, page, Atlas codes as originally applied, Atlas comment, coder, and a link that opens the document at that page.

### Blocking flags

The meaning of the data is undecided, so no extract exists until a person resolves it.

| Flag | Cause | Kenya | Resolution |
| --- | --- | --- | --- |
| `score_conflict` | More than one distinct score after sub-levels collapse and the pairing with the priority actions is unknown | 6 or fewer, to be counted again with this rule | Pair each score with a priority action |
| `score_and_constraint` | Numeric score and `Constraint` both applied | 5 | Pair each with a priority action, or pick one |
| `no_priority_action` | Coded with a score or `Constraint` but no priority action | 8 | Assign one of the assessment's priority actions, or skip the quotation |

Atlas records codes on a quotation, not which score goes with which priority action. Pairing rules for the build step:

*   One priority action, one score (after sub-levels collapse): the score goes on that priority action.
*   Several priority actions, one score: the same score goes on each of them. This is the common case (305 Kenya quotations have two or more priority actions).
*   One priority action, two distinct scores: a conflict. A person picks one, because one priority action has one score on an extract.
*   Several priority actions, several distinct scores: the pairing is unknown. Never guess, for example by taking the highest. A person pairs each score with a priority action in the review queue.
*   A score and no priority action: `no_priority_action`. A score must belong to a priority action.

### Non-blocking flags

The extract already exists. The flag asks for a look.

| Flag | Cause | Kenya | Resolution |
| --- | --- | --- | --- |
| `anchor_approximate` | Highlight position is a partial match | see section 7 | Accept, or re-select the text in the viewer |
| `anchor_page_only` | Not located on the page | see section 7 | Accept page-level placement, or re-select |

*   Non-blocking flags can be accepted in bulk.
*   Skipping a quotation is always available and is recorded in the import report.
*   A quotation with a priority action and no score (60 in Kenya) is not flagged. Unscored is acceptable. It imports as an extract with no score and is counted in the import report.

### Built 2026-12-17

*   **The queue** is a table on the import page, shown once the build is done. Filters: status, kind (no extract yet or extract exists), flag, document. It lists the quotation, document, page, the Atlas codes, the flags and the highlight tier, with a link to open the document.
*   **Blocking items** have the action "Pair and import": a form with one row for each priority action and its score, pre-filled from the Atlas codes (the score only when Atlas gave one). The extract is made from the anchor stored at build time, so nothing is anchored again. The quotation becomes `resolved`, or stays `needs_review` when it also has an open anchor flag. "Skip" leaves the quotation out.
*   **Non-blocking items** have "Accept" (single, selected, or all with an extract) and "Remove extract", which deletes the extract and skips the quotation. Flags stay on the row as a record.
*   **Complete import** (header action) is refused while any quotation has no extract and needs a decision. Open anchor flags may stay. Completed imports can still be rolled back. Re-selecting the text in the viewer is not part of the queue: the person deletes the extract and makes a new one in the viewer.

## 9\. Data model

### New tables

| Table | Purpose | Main columns |
| --- | --- | --- |
| `imports` | One row per import | `assessment_id`, `user_id`, `status`, `source_format` (`atlasti` for now), original filename, stored path, source project id, content hash, source version, report (JSON), priority action snapshot (JSON, taken at mapping confirmation), error, timestamps for each stage |
| `import_documents` | Source documents | `import_id`, `source_ref` and `source_guid`, name, content hash, group names, `document_type_id`, page count, `include`, `duplicate_of_id`, `policy_document_id` (once built), build status |
| `import_codes` | Source codes and their mapping | `import_id`, source GUID, name, group names, description, quotation count, `target_type` (priority action, score, constraint, ignore, unmapped), proposed priority action fields (code, short name, full text, `default_priority_action_id`, `merge_into_import_code_id`), `priority_action_id` (the assessment's row, set at confirmation), `score_id`, `match_status` (matched, suggested, new, unmapped), `match_reason`, confirmed by and at |
| `import_quotations` | Coded quotations | `import_id`, `import_document_id`, `source_ref` (for Atlas, `document:quotation`), `source_guid`, `start_page`, `end_page`, nullable `start_index` and `end_index`, `source_position` (JSON: the source's own position), text, comment, source author, created and modified dates, anchor tier, flags (JSON), status (pending, built, needs\_review, resolved, skipped), `extract_id` (once built) |
| `import_document_pages` | The source's text for each page, where the adapter provides it | `import_document_id`, `page_number`, nullable `source_text` |
| `import_code_quotation` | Codings | `import_code_id`, `import_quotation_id` |
| `import_code_aliases` | Confirmed mappings reused across imports | normalised code name, `target_type`, `default_priority_action_id` (null means a new action), code, names, `score_id`, source import |
| `import_document_group_aliases` | Confirmed document group to type pairs | normalised group name, `document_type_id`, source import |

Page numbers are the only position every source can be expected to give. Character indexes and page text are optional, and the anchoring service works from the quotation text and page number alone (4.1, 7). `import_document_pages` is kept so anchoring can be run again, or improved (7), without the original project file.

Staging rows are kept after completion. They are the provenance record: the original Atlas code names, including the 4.1 to 4.3 sub-levels that collapse on import, the comments, and who coded what.

### Changes to existing tables

| Table | Change | Why |
| --- | --- | --- |
| `extracts` | nullable `import_quotation_id` | Marks an extract as imported and links to provenance |
| `policy_documents` | nullable `import_id` | Roll back. Lets the upload listener skip the automatic search. |
| `scores` | nine rows replacing the old three, a `Constraint` row, `score` nullable, new `group` column | Sections 5.1, 5.2 |
| `extracts` | nullable `end_page_number` | Section 5.6 |
| `document_types` (new), `policy_documents.document_type_id` | document type | Section 5.5 |
| `priority_actions` and the tables that reference it | per-assessment rows, `import_id` | Section 5.3 |

Status 2026-12-15 of this section:

| Item | Status |
| --- | --- |
| The eight staging tables, with their models, enums and factories | Built (step 1). `imports` already has `priority_action_snapshot`, and the staging tables already have `extract_id`, `policy_document_id` and `build_status` to point at what a build creates. |
| `scores` change, `document_types` and `policy_documents.document_type_id`, `extracts.end_page_number`, per-assessment `priority_actions` | Built (steps 2 to 4) |
| `extracts.import_quotation_id` | Built 2026-12-16 (step 6). Unique, so a retried build cannot create an extract twice. |
| `policy_documents.import_id` | Built 2026-12-16 (step 6). Roll back finds the documents through it, and the upload listener does nothing for a document that has it (no extraction job, no automatic search). `import_documents.build_error` and `import_quotations.anchor_start_offset` and `anchor_end_offset` were added with them. |
| `priority_actions.import_id` | Built 2026-12-15 (step 5 backend). Set on the actions that confirming a mapping creates. |
| Staged codes after parsing | Built 2026-12-15 (step 5 backend). The parse stage now runs auto-mapping, so codes are `matched`, `suggested`, `new` or `unmapped`, and each document has a proposed type. `imports.kept_priority_action_ids` (unused actions that the person chose to keep) and `import_code_aliases.links_to_default` (tells an alias that means "new action" from one whose default was deleted) were added for it. |

`extracts.extract` stays `TEXT`: the longest coded Kenya quotation is 9,759 bytes against a 65,535-byte limit.

## 10\. Implementation notes

*   **Atlas.ti adapter in PHP.** The core does not depend on how an adapter is written. `ZipArchive`, `XMLReader` and `unpack` cover the zip, the XML and the PLUT binary. This keeps the parser in the Laravel code base and the Pest suite. No new Python.
*   **Do not unpack the archive to disk.** Read entries by name. Stream PDFs straight into the media library.
*   **Offsets are in characters, not bytes.** Use `mb_*` functions, as `PolicyDocumentAutoSearchForPriorityAction` does. The viewer slices with JavaScript string indices, which differ from code points for characters outside the Basic Multilingual Plane. This mismatch already exists for automatic extracts and is rare in policy text.
*   **Untrusted input.** Validate entry names against the expected patterns. Cap entry sizes and counts. Parse XML with network access and external entities off. Only pass files with a PDF signature to the media library.
*   **Do not store or display** the `pass` attribute on the project's `hermUnit` element.
*   **Idempotent jobs.** A retried document job must not duplicate extracts: key on `import_quotation_id`.
*   **Who can import.** Starting an import, confirming the mapping, completing and rolling back: the assessment's admins and platform admins. Working through the review queue: any member of the assessment. `assessment_user.is_admin` is the flag. `User::isAssessmentAdmin()` checks it (built, used by Setup > Priority Actions). Nothing can set it from a screen yet, and no import action exists to protect (section 14, steps 4 and 5).

## 11\. Edge cases

| Case | Handling |
| --- | --- |
| Uncoded quotation | Not imported. Counted. |
| Quotation coded only with ignored codes | Not imported. Counted. |
| Same PDF added to Atlas twice | One policy document. Quotations merged onto it. |
| Two quotations with the same position and text after merging duplicates | Import once. Union of codes. |
| Document with no coded quotations | Imported if ticked. No extracts. |
| Quotation text empty or whitespace | Skipped. Listed in the report. |
| Non-PDF document, or PDF with no PLUT file | Document and its quotations reported as unsupported. Rest of the import continues. |
| Atlas file version outside 26.x, or unknown PLUT version | Parse fails with a clear message. |
| Atlas file version 26.x other than `26.0.102`, or a file not saved by ATLAS.ti for Windows | Parsed, with a warning. |
| No codes, or no readable coded quotations | Parse fails with a clear message. |
| Overlapping quotations | Allowed. The viewer already nests highlights. |
| Cross-page quotation | One extract with `end_page_number`. Each page segment is anchored separately (7). |
| Source gives no quotation text | The adapter must recover it. If it cannot, the quotation is reported as unsupported. |
| Page with no extracted content on the platform (scanned page) | Quotations on it get `anchor_page_only`. |
| Page count differs between Atlas and the platform | **Changed 2026-12-16 (confirmed by Dan Tang, not yet reviewed by the wider team):** the quotations are not all forced to `anchor_page_only`. Anchoring matches text, so a quotation found exactly on its page is correct whatever the page count. A quotation on such a document whose anchor is approximate or page only also gets the flag `page_count_mismatch`, as a hint for the reviewer. |
| Project in another language | No effect on parsing. Auto-mapping by name will mostly produce amber or red until aliases exist. |
| Atlas priority action code with no number, or a number outside 1 to 5 | Mapping cannot be confirmed until it has a valid code, given in the mapping screen or in Atlas. |
| Two Atlas priority action codes with the same number | Mapping cannot be confirmed until one is renumbered or they are merged. |
| Atlas priority action code with no quotations | Still becomes an action in the assessment: it was part of the code frame. |
| Assessment's priority actions edited by hand before the import | Auto-mapping matches against the assessment's current list through each row's default link. Actions with no default link are offered as targets by name. |
| Unused action that already has extracts, statements or themes | Cannot be removed in the mapping screen. Kept. |
| Default list changed between two imports | Aliases pointing at a deleted default fall back to "new" and show amber. |

## 12\. Acceptance criteria

Using the Kenya project as the fixture:

*   Parse reports 86 documents (85 distinct PDFs), 4,665 quotations, 2,678 coded, 29 codes, 5,653 codings.
*   Recovered text equals the Atlas text for all 2,678 coded quotations. The CFRA workbook is usable as a test oracle here even though it is not an import source.
    *   Checked 2026-12-15 against the workbook's `Consolidated` sheet (`tests/Unit/Imports/KenyaOracleTest.php`). 2,078 quotations are identical ignoring white space, the figure in section 3. 13 differ: 12 only by a bullet glyph (the workbook shows a symbol-font character, the PLUT file a private-use character) and 1 because the workbook text was shortened by hand. Start and end pages agree for every row where Excel did not turn the reference into a date. Two workbook IDs are no longer coded in the project, and four were turned into times by Excel (for example `87:3`). The workbook is an earlier export.
*   The mapping screen cannot be confirmed while any code is red or amber-unconfirmed, and must be confirmed by a person when every code is green.
*   A number-only match is never green and never pre-fills a default link.
*   After mapping is confirmed, the assessment's priority actions are the 16 from the Kenya code frame, numbered as in Atlas except the two `CFS_` codes, which have the numbers given in mapping. Each sits under the recommendation of its leading number, so `5.1` and `5.3` are under recommendation 5. No other assessment's priority actions, keywords or extracts have changed.
*   Keywords survive on every action that kept a default link, and are gone from removed actions.
*   After build: every included document exists with its PDF and page content, and no automatic extracts were created.
*   Blocking flags raised: 6 `score_conflict`, 8 `no_priority_action`, 5 `score_and_constraint`. The 60 quotations with no score raise no flag and import unscored.
*   418 extracts carry the `Constraint` score after build, before any review item is resolved.
*   Every imported document has the document type mapped from its Atlas group: 38, 29 and 19 documents across Kenya's three groups, less the duplicate PDF.
*   A member who is not an assessment admin cannot start an import, confirm the mapping or roll back.
*   After build, the 300 cross-page quotations exist as extracts with `end_page_number` set and the Atlas text. Single-page extracts have `end_page_number` null. In the viewer, a cross-page extract is highlighted from its start on the first page to its end on the last page, including whole middle pages.
*   After review: 2,678 minus skipped quotations exist as extracts, each with the Atlas text, priority actions belonging to this assessment only, and one score at most for each of its priority actions.
*   Score counts after collapse match Atlas: 302 codings at level 4 (45 + 30 + 53 + 174) before conflict resolution.
*   Rolling back leaves the assessment with no trace of the import, including its priority action list and keywords as they were before mapping was confirmed.
*   A second import of the same project, after the first is confirmed, shows every code green from aliases.

## 13\. Risks and open questions

### Risks

| Risk | Consequence | Mitigation |
| --- | --- | --- |
| PLUT format validated on one project, one Atlas version (Windows 26.1) | Other versions, or Atlas for Mac, may store text differently | Get at least two more project files before finishing the parser: Senegal, and one from a different version or platform. Version gate. Fallback route below. |
| No Senegal `.atlasti` file to hand | Only the codebook CSVs and workbooks are in the shared folder | Request the project file. |
| Anchoring rate lower than the prototype on other document sets | More non-blocking review items | Text and page are always correct regardless. Bulk accept. Benchmark on the full set. |
| Per-assessment priority actions is a wide change (5.3) | Touches about 60 files and every table that references a priority action. Delays the mapping screen. | Parser and staging do not depend on it and go first. Existing data need not survive, which removes most of the migration risk. |
| Assessments number the same action under different recommendations | Recommendation-level results not like for like across assessments | Accepted. The mapping screen shows the notice. Teams manage their own numbering. |
| The open extract model question (overlap) is settled after the cross-page change | A further change to `extracts` | Parser, staging, per-assessment priority actions and the mapping screen do not depend on it. |
| Only one adapter exists | The adapter interface may fit Atlas.ti too closely | Keep source-specific detail in `source_position` and JSON columns. Review the interface when a second adapter is written. |
| Name matching against the default list is weaker than expected | More amber rows per import | Every row is confirmed by a person anyway. Aliases make repeat code frames green. |
| Upload size | Failed uploads | Chunked upload. Artisan route first. |

**Fallback if a project has no usable PLUT data:** ask the Atlas user for a QDPX (REFI-QDA) export of the same project. It is an open standard and should carry quotation text positions. It has not been tested here. A quotation export to Excel is a weaker fallback: the Kenya workbook showed Excel turning IDs such as `1:30` into times.

### Open questions

1.  Aggregation questions listed in `docs/CFS Policy Tracking Scoring System.md`, including whether results are per policy instrument. Left until they are discussed with the team. They do not block the import.
2.  The contents of the document type list. (5.5) The proposed list is seeded and in use. Not yet confirmed with the team.
3.  Extract model: overlapping quotations. (5.6) Cross-page and a score for each priority action are decided.

### Resolved 2026-11-30

| Question | Answer | Where |
| --- | --- | --- |
| May an assessment place an action under a different recommendation from its default? | The code's leading number decides. Shown in mapping. The user confirms or edits in Atlas. | 5.3, 6.3 |
| `Constraint` as a score category or a flag? | Score category with no value. | 5.2 |
| Default list, and the duplicate 4.4? | The 22 published actions. 4.4 and 4.5 merged. | 5.3 |
| How do old three-level scores translate? | They do not. Existing data will be reassessed. Assume none survives. | 5.1, 5.3 |
| Cross-page: schema change or fallback? | Schema change, decided 2026-12-03: nullable `extracts.end_page_number`. Offsets stay per page. | 5.6, 7 |
| One global list of document types? | Yes. | 5.5 |
| Group field on `scores`? | Yes. | 5.1 |
| Document groups as a document type field? | Yes. | 5.5, 6.3 |
| Who may start an import? | Assessment admins and platform admins, after the assessment is created and its admin assigned. | 6.1, 10 |
| Does `no_score` need resolving? | No. Unscored is fine. | 8 |
| Doc 1 and Doc 2 disagree on deductions for the summary | Resolved in `docs/CFS Policy Tracking Scoring System.md`. | scope |
| Remove unused default actions on import? | Yes, by default. | 6.3 |
| Why was `assessment_priority_action` removed? | Simplicity, when one list was assumed. No longer applies. | 5.3 |
| Any output comparing assessments at priority action level? | No. The default link is kept anyway. | 5.3 |
| Who edits an assessment's priority actions? | Its assessment admins. | 5.3 |
| Should Kenya's two `CFS_` codes become priority actions? | Decided per import in the mapping step. They need a number. | 6.3 |

## 14\. Suggested delivery order

1.  **Parser and staging.** The adapter interface and normalised staging tables (4.1, 9), the Atlas.ti adapter with its PLUT reader, the artisan command (`import:run {format} {path} {assessment}`), and the import report. Testable on Kenya with no UI. Does not depend on 5.3 or 5.6. Built 2026-12-15: adapter contract and registry, safe archive reader, PLUT reader, comment decoder, Atlas.ti parser (`app/Imports`), the eight staging tables and models, `ImportStager`, `ImportReportBuilder`, `ImportParseRunner` and `ParseImportJob`, and `import:run` with `--dry-run`, `--json`, `--queue` and `--user`. Decisions taken: a document with a zero-page text file is kept as a document without a text layer; `imports.stored_path` is the path of the file as given (checked again at build); only the project version `26.0.102` is accepted until another sample is tested; duplicate and unsupported documents are staged with `include` off. Not built: any screen (step 5 onward), roll back, upload.
2.  **Per-assessment priority actions** (5.3). Built 2026-12-10 to 2026-12-14: tables, data migration, creation hook, scoping of every query, viewer, admin default list, and the Setup screen for assessment admins (add, rename, renumber, delete; Setup > Priority Actions). Table actions in Filament ignore the resource's canEdit/canDelete, so each action is authorized explicitly. Search term editing stays open to all members.
3.  **Cross-page extracts** (5.6). Migration, API validation, the viewer (including the existing defect with selections across pages), display and exports. Can run alongside step 2. The score for each priority action is done (5.6). Settle overlap at the same time. Must finish before step 6. Done: the migration, API validation, controller output, the viewer (start and end pages from the selection, per-page rendering) and the table and export display were built 2026-12-07. Completed 2026-12-15: the end offset must be greater than the start offset on a single page, offsets cannot be negative, the end page cannot be beyond the document's last page, an end page equal to the start page is stored as null, `Extract::overlappingPage()`, and the page in the sidebar list keys. Not done: an automated viewer test. The project has no JavaScript test runner. Overlap (5.6) is still open.
4.  **Other prerequisites.** Built 2026-12-04 to 2026-12-07, except one item. Done: score scale with `Constraint` and the group field (5.1, 5.2); document type (5.5); the `verifiedExtracts` fix (5.4); authorisation on the extract API and the document endpoints (`ExtractRequest::authorize()`, and update, delete and the document routes check `isAccessibleBy`; tested in `ExtractControllerTest`); `Assessment::admins()` and `User::isAssessmentAdmin()`. **Gap closed 2026-12-15: a way to set the assessment admin flag.** Admin panel > Assessments > Users now shows an "Assessment admin" column and a "Make assessment admin" / "Remove as assessment admin" action (platform admins only, since that is who uses the panel). The policy for the import actions themselves is in `MappingConfirmer` (assessment admins and platform admins) and is applied to the screens when they are built. Also open: the scores and document types seeders have to be run on each environment (5.1, 5.5), and the type list is unconfirmed (open question 2).
5.  **Mapping screen.** Auto-mapping against the default list, creating and updating the assessment's actions, aliases, document list. **Backend built 2026-12-15, screen not started.** Built: `App\Imports\Mapping` with `NameMatcher`, `CodeAutoMapper` (aliases first, then same number and similar name for green, similar name for amber, otherwise new; score and `Constraint` by value; the next free number for a code without one), `DocumentTypeMapper`, `ImportAutoMapper` (run by the parse stage), `MappingPlanner` (every rule of 6.3 and 11 as blocking problems and notices, and what would be removed or kept), `PrioritySnapshot`, and `MappingConfirmer` (one transaction: snapshot, remove unused actions, rename in place with codes that can swap, create new actions with `import_id`, aliases for codes and document groups). Confirming leaves the import `awaiting_mapping` with `mapping_confirmed_at` set: the build takes it from there. `php artisan import:map {import} [--rerun] [--json]` shows the proposal and what blocks confirmation (it never confirms). On the Kenya project the proposal is 20 matched (12 scores, `Constraint`, 7 priority actions), 7 suggested and 2 new, and confirming gives the 16 actions of the spec (tests/Feature/Imports/Mapping/KenyaMappingTest.php). The thresholds are in `config/imports.php`. **Still to build:** the screen (code and document tables, editing every row, confirming amber rows, merge, which unused actions to keep), an alias management page in the admin panel, and choosing an existing action that has no default link as a target by name (the service already honours `priority_action_id` when it is set).
6.  **Build.** Document creation, the anchoring service (independent of the source), extract creation including cross-page quotations, roll back including the priority action snapshot. Benchmark anchoring on all 86 documents. **Not started.** Needs `extracts.import_quotation_id` and `policy_documents.import_id` (migrations), a change to `NewPolicyDocumentUploaded` so imported documents skip the automatic search, the PDF stream from `ProjectParser::openDocument()` (built), and a real queue worker and the Python environment on the server (D7). The anchoring service does not depend on steps 4 and 5 and can be built and benchmarked first. The cross-page model (step 3) is ready for it.
7.  **Review queue.** **Built 2026-12-17.** `ImportReviewer` and the "Review queue" table on the import page (see 8). Not built: opening the document at the quotation's page (the viewer takes no page in the URL, so the table shows the page and links to the document), and access for assessment members who are not admins (the Imports pages are admin only, as for the mapping).
8.  **Browser upload** with chunking. **Built 2026-12-17.** "Upload a project file" on the Imports list; `ChunkedUploads` and `ImportUploadController` (routes `import-uploads.*`); `config/imports.php` `upload` (1 MB pieces, 2 GB limit); `ImportStarter` is shared with `import:run`; `import:prune-uploads` runs daily. Still to check in a browser with the 420 MB Kenya file, and against the production limits (D7).
9.  **Second project.** Run Senegal or another project end to end and adjust. Add a second adapter only when a team asks for it and supplies a sample project, then review the adapter interface. **Not started.** No second sample project has been received (I1, I2).

### Status at 2026-12-15, and what is open

| Step | Status | Open |
| --- | --- | --- |
| 1. Parser and staging | Built | Only version `26.0.102` is accepted. Roll back and upload do not exist yet. |
| 2. Per-assessment priority actions | Built | Search term editing stays open to all members, by decision. |
| 3. Cross-page extracts | Built | Overlap decision (5.6). No automated viewer test: the project has no JavaScript test runner. |
| 4. Other prerequisites | Built | Run the scores and document types seeders on each environment. Confirm the document type list. |
| 5. Mapping screen | Built 2026-12-15 | An "Imports" page, the last item in the sidebar of "0. Setup" (assessment admins and platform admins only; moved there from the top bar on 2026-12-17) lists the assessment's imports. The import page shows the summary, the problems and notices from `MappingPlanner`, and three tables: codes (confirm an amber row, edit any row, merge), documents (include, type, bulk type) and the assessment's priority actions (keep or release the ones no code uses). Header actions: "Propose again" and "Confirm mapping". Not built: an alias page in the admin panel, editing a document's short title, year and language. The name-matching thresholds still need a look on the second project. |
| 6. Build | Built 2026-12-16, except the review queue and upload (steps 7 and 8) | Dave's review of the anchoring and highlighting approach, which may change it (see `atlas-ti-import-tool-dave-notes.md`). Overlap decision. A real queue worker and the Python environment on the server (D7). |
| 7. Review queue | Built 2026-12-17 | Overlap decision. Opening the document at the page. Members who are not admins cannot review. |
| 8. Browser upload | Built 2026-12-17 | Not tried in a browser with a large file. Production request size limits (D7): pieces are 1 MB so the nginx default passes. |
| 9. Second project | Not started | Senegal file and a second Atlas version (I1, I2). |

Outside the numbered steps:

*   **Production set-up (D7).** A queue worker, upload limits, and the Python environment (`venv`, pymupdf4llm) and Tesseract on the server. The existing page extraction job already needs the Python environment, so this is not new for imports, but the volume is (6,032 pages for Kenya).
*   **`docs/specs/atlas-ti-import-tool-claude.zh-TW.md`** is a translation of an earlier version. It has not been kept in step with this file (for example, it still has one score per extract).
*   The existing defects found in 5.3 (keywords of every assessment in the automatic search, theme and extract counts across assessments in `PriorityActionExport`) went away with per-assessment priority actions.

## Appendix A: PLUT file layout

All integers little-endian. Lengths are in 1/1000 of a PDF point.

File header, 12 bytes:

| Offset | Type | Value |
| --- | --- | --- |
| 0 | 4 bytes | `PLUT` |
| 4 | uint16 | 12 |
| 6 | uint16 | 3 |
| 8 | uint32 | 1000 (units per point) |

Then one block per page, in page order:

| Offset in block | Type | Meaning |
| --- | --- | --- |
| 0 | int32 | Block length in bytes, **including these 4 bytes**. -1 on the last page. |
| 4 | uint16 | Header length (38) |
| 6 | uint16 | Page number, 1-based |
| 8 | int32 × 2 | Origin x, y |
| 16 | int32 × 2 | Page width, height |
| 24 | uint16 | Rotation (0 in every Kenya page) |
| 26 | uint32 | `n`: number of characters |
| 30 | uint32 | `a`: number of additional rectangles |
| 34 | uint32 | `tlen`: text length in bytes |
| 38 | 16 bytes × `n` | One rectangle per character: x, y, width, height as int32 |
| then | 16 bytes × `a` | Additional rectangles |
| then | `tlen` bytes | Page text, UTF-8, lines separated by CRLF |
| then | 0 or 1 byte | Padding to an even block length |

Reference parser (Python, as used for the validation in section 3):

```python
import struct

def parse_plut(b: bytes) -> dict[int, str]:
    """Return {page_number: page_text} from an Atlas.ti PLUT attachment."""
    assert b[:4] == b"PLUT"
    pos, pages = 12, {}
    while pos < len(b):
        blen, hlen, page = struct.unpack_from("<iHH", b, pos)
        n, a, tlen = struct.unpack_from("<III", b, pos + 26)
        start = pos + hlen + (n + a) * 16
        pages[page] = b[start:start + tlen].decode("utf-8")
        if blen <= 0:
            break
        pos += blen
    return pages

def quotation_text(pages, s_page, e_page, s_index, e_index) -> str:
    if s_page == e_page:
        return pages[s_page][s_index - 1:e_index]
    middle = "".join(pages[p] for p in range(s_page + 1, e_page))
    return pages[s_page][s_index - 1:] + middle + pages[e_page][:e_index]
```

Notes from the Kenya check:

*   The header length (38) is counted from the start of the block, so the text starts at `block start + 38 + 16 × (n + a)`.
*   In every Kenya page `n` equals the number of characters in the page text.
*   A file that is only the 12-byte header has no pages (see section 3).
*   In PHP, read int32 fields with `V` and convert the sign yourself (`0xFFFFFFFF` is -1). `unpack('l')` depends on the machine's byte order.

Linking a document to its PLUT file: `document@medium` → `medium@content` gives the `cnt_…` folder, which holds both `content` (the PDF) and the `a_…` PLUT file.

The character rectangles are not used by this spec. They would allow highlighting on the PDF itself if the platform ever renders PDFs directly.