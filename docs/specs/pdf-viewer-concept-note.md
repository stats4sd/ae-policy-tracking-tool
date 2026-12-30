# Showing the original PDF in the viewer: concept note

*   **Status:** idea for later, 2026-12-29. Nothing here is agreed or scheduled.
*   **Related:** `atlas-ti-import-tool-claude.md`, sections 5.6 and 7. This is "option D" from the discussion about PDF text extraction.

## 1\. The idea

Today the viewer shows markdown that pymupdf4llm rebuilds from the PDF. Extracts are character offsets into that markdown.

Instead:

*   Show the real PDF page.
*   Store the plain text of each page, extracted with PDFium, plus a rectangle for every character. Atlas.ti stores the same two things.
*   Store an extract as a range of characters in that text, and draw its highlight from the rectangles.

### What it would improve

*   Users see the document as published: tables, columns, figures and headings.
*   Imported Atlas.ti extracts land in the right place, without fuzzy text matching.
*   Overlapping extracts can be drawn properly. The current renderer nests HTML tags, so when two extracts partly overlap it can close the wrong one.
*   The fragile step that maps browser text back to markdown (`markdownMap.ts`) is no longer needed.

### What it would cost

*   A new document area in the viewer: display, selection, highlighting, search.
*   A new extraction step and more stored data.
*   A plan for existing documents and extracts.

## 2\. The main question: adding and editing extracts by hand

**Short answer: it works, but the viewer should do its own text selection and not rely on the browser's.** What gets saved barely changes.

### Two ways to select text on a PDF page

| | A. Invisible text over the page | B. Pick characters by rectangle |
| --- | --- | --- |
| How it works | Transparent text is laid over the page image and the browser selects it. This is the usual pdf.js method. | The viewer takes the mouse position and finds the nearest character rectangle. |
| Accuracy | Approximate: the browser's font has different letter widths from the PDF's. | Exact, because the rectangles are the source of the offsets. |
| Sideways text and tables | Needs special handling. | Works without special handling. |
| Copying, touch, keyboard, screen readers | Mostly provided by the browser. | We have to build or supplement them. |

A small test on the National Agroecology Strategy, dragging the mouse between random characters and comparing the offsets that came back:

| Page | A. Exact | A. One character out | A. Wrong | B. Exact |
| --- | --- | --- | --- | --- |
| 21 (ordinary text) | 29 of 60 | 28 | 3 | 100 of 100 |
| 48 (SWOT table) | 34 of 60 | 22 | 4 | 100 of 100 |
| 97 (sideways table) | 12 of 60 | 6 | 42 | 100 of 100 |
| 100 (sideways table) | not tested | | | 100 of 100 |

*   Method A was a simple version. Careful tuning would improve it, and snapping to whole words would hide most one-character errors.
*   Method B was tested on characters that are visible on the page (see "Hidden text" in section 4), in one document and one browser, with a mouse.

**Recommendation:** B for selecting, plus an invisible text layer for copying and screen readers.

### Adding an extract

1.  The user drags across the page. The highlight follows the mouse, drawn from the rectangles.
2.  On release, the viewer has a start and end character. It snaps to whole words by default, with a way to turn this off.
3.  The existing form opens with the selected text, priority actions and scores. "Expand to full sentence" works on the page text, so it can cross line breaks, which the current version cannot.
4.  Saving sends the same position fields as now: `page_number`, `start_offset`, `end_page_number`, `end_offset`. The server should cut the extract text from the stored page itself, so text and position can never disagree.

A selection across pages works the same way: a start on one page and an end on another.

### Editing an extract

*   **Priority actions and scores:** no change. Clicking a highlight opens the same form.
*   **Changing where an extract starts or ends:** not possible today; the user has to delete and re-create it. With rectangles we can add a drag handle at each end. The update endpoint would need to accept positions, which it currently ignores.
*   **Clicking where extracts overlap:** show a short list to choose from.

### Where users may be surprised

*   **Selection follows the order of the text in the PDF.** Dragging down one column usually works, but dragging across columns or table cells can include text in between. Atlas.ti has the same limit. A live highlight makes it visible before saving.
*   **Line breaks:** the stored text breaks where the PDF does. Extract lists already tidy this up (`formattedExtract`); exports need checking.
*   **Small screens:** a PDF page does not reflow like markdown, so users will need zoom.

## 3\. How it could be built

| Part | Suggestion |
| --- | --- |
| Text and rectangles | PDFium, through the Python package `pypdfium2`, in the existing extraction job. Its text matched Atlas.ti's letters and digits on 5,971 of 5,975 Kenya pages, and it uses the same page coordinates. |
| Showing the page | pdf.js (`pdfjs-dist`, Apache 2.0) for sharp zooming, or page images made on the server for a simpler viewer. Decide in the prototype. |
| Highlights and search results | Coloured boxes over the page, with rectangles merged per line. |
| Storage | Page text in the database. Rectangles in a compressed file per document, sent page by page. At Atlas's 16 bytes per character, an average Kenya page needs about 30 KB before compression. |
| Large documents | Only draw pages near the visible area. The current viewer renders every page at once. |
| Access | The PDF, images and rectangles need the same access check as `PolicyDocumentController`. |

**Keep offsets stable.** They only stay valid while the page text stays the same. Record the extractor and its version on each document, and never re-extract a document that has extracts without moving those extracts too.

### Effect on other features

*   **Automatic search:** search terms must match across line breaks, because phrases will often be split over two lines. The current search looks for the exact string. Full text search in the viewer needs the same change.
*   **Headers and footers** will be part of the text. They would need filtering out of automatic search.
*   **Page types** (title, contents) are partly worked out from markdown tables, so those rules need checking.

## 4\. Main difficulties

*   **Scanned documents.** 255 of the 5,975 Kenya pages have no text, and three documents have none at all. We would need OCR that also returns word positions. Selection there would be by word. This is the largest unknown.
*   **Hidden text.** Some PDFs contain text outside the visible page, often left over from a neighbouring page. PDFium found this on 208 pages in 19 Kenya documents, and on page 97 of the strategy it is nearly half of the letters and digits. It must stay in the stored text to keep positions in line with Atlas.ti, but be left out of selection and search.
*   **Existing extracts** are tied to markdown. Moving them needs the same kind of text matching as the current import, with its failures.
*   **Right-to-left documents** are supported by the platform and have not been tested with this approach.

## 5\. Moving over gradually

Mark each document with the text it uses: markdown or PDF. The viewer opens the right display for each.

*   New and imported documents could use the PDF view first.
*   Existing documents stay as they are until someone chooses to convert them.
*   The cost is keeping two viewers for a while. Agree an end date for the old one before starting.

## 6\. Relation to the Atlas.ti importer

The importer can go ahead as specified. To keep this option open, it should:

*   keep the original PDF with each imported document;
*   keep each quotation's Atlas.ti page and character positions, as already planned in staging;
*   keep Atlas.ti's page text, as already planned.

Rectangles can be regenerated from the PDF, so they do not need to be stored now. Atlas.ti positions can then be moved to PDFium text by lining up letters and digits, since only spacing and some punctuation differ.

## 7\. Suggested first step

A throwaway prototype, outside the main viewer, with three documents: one ordinary, one with many tables, one scanned.

It should answer:

1.  Can assessors add, adjust and delete extracts at least as quickly as now?
2.  Is selecting in tables and columns acceptable to them?
3.  Is OCR with word positions good enough on the scanned Kenya documents?
4.  Does a 400-page document load and scroll well?
5.  pdf.js or server-made page images?

**Go ahead only if** assessors prefer it for real work and scanned documents have a workable answer.

## 8\. Questions for the team

*   Do assessors miss the original layout today, or is the reflowed text easier to read?
*   How common are scanned documents outside Kenya?
*   Do assessors need to adjust the start and end of extracts?
*   Is work on phones or tablets needed?
