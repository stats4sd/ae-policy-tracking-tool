# Atlas.ti import tool - draft notes for a specification

## 1. Goal

To enable teams to import data from assessments already completed in Atlas.ti into the platform, so that all the required information is present in the platform to be able to fully review the assessment. Imported assessment data should end up in the same format as an assessment conducted manually through the platform.

## 2. Format

A `.atlasti` file is basically a zip file. It should include all the pdf documents that were assessed along with all the project data. A single .atlasti file is a single assessment.

What we need from the atlas project is:

- all the reviewed documents
- all the extracts:
  - linked to the priority actions (and recommendations, via the priority action), and scores.
- the project-specific list of priority actions.

We think that each assessment may have slight variation on priority actions. The 5 CFS Policy Recommendations remains the same for everyone, and the priority actions will be mostly the same with a few differences. My suggestion is that we do a similar thing to the "keywords" list - we have a default list that is managed by platform admins, and when a new assessment is created, that list is copied into a new table and that clone becomes editable by the project admins.

## 3. Scores

The current seeders are out of date - we need to have scores from -4 to +5, with a final option of "constraint" which has no value and is sort of a 'null' or 'n/a' entry. See the Scoring write up file.

## 4. Todos

Apart from updating the scoring (easy) and making priority actions variable per assessment (harder), there is one major challenge with the imports: getting the extracts and storing them so that they render correctly on the platform.

This is described in detail in the Claude-written spec doc (Part 7)

The summary is:

 - the extracts in the database are linked to a single page (the starting page), while the extracts in Atlas are multi-page.
 - the extracts in the database have an offset to say when to start the highlighting; that part of the tool is annoyingly over-complicated and based on the process used to actually render the full text and highlights on the page. Altlas.ti handles this very differently, so we can't just easily import the exact position of the extract. The spec doc describes a process to identify the extract's position by searching for the exact text on the page.
 - This feels to me like a workaround to fix a workaround. My sense is that it would be cleaner if we could rework our database and text highlighting system to work more closely to how Atlas.ti does it, so we don't have to do this complicated text matching to try and guess where the extract starts and ends.

I have not started this review yet, and I think it would be worth trying to do before building the whole importer.

