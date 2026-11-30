# Workspace layout: the same six pages, every time

A design file has one fixed set of working pages, named and ordered the same way on every project. Not a convention to improvise per file: three real jobs (Ilumnia, Area, the Web landing) each organised their workspace differently — one page per job's whim, one lumped everything into a single page named after the project, one split "Items", "Sections", "Base" without a QA page at all. Fix it here instead, so the next job needs no judgement call.

`<Context>` is the project's short name, the one already used elsewhere (a `--name` prefix, a Brand file name): `Web`, `Ilumnia`, `Area`.

| # | Page | Holds | Created |
|---|---|---|---|
| 1 | `<Context> / Archive` | The original design, **renamed only — never touched again** from this point on. It is the "before" every later diff renders against (`verification.md`'s "work in a copy, keep the original untouched"). | Always — it already exists; only rename it |
| 2 | `<Context> / Foundations` | Visual specimens of every bound colour, spacing and type variable, and every text style — swatches and labelled type samples to review by eye. Not the Figma variables panel, which shows names and values but not how they read together. | Always |
| 3 | `<Context> / Base` | Atomic components: buttons, links, icon components, labels. Nothing here nests another prepared component. | Always |
| 4 | `<Context> / Items` | Repeated item components: cards, list rows, tab triggers and panels. Instances of `Base` components live inside these. | Always |
| 5 | `<Context> / Sections` | Section-level component sets, ready to import. Instances of `Items` and `Base` live inside these. | Always |
| 6 | `<Context> / QA` | Range-check instances, one row per section, one column per width (`verification.md`'s range-check table: 360/390/767/1023 for Mobile, 768/1023 for Tablet, 1024/1279 for Laptop, 1024/1440 for Desktop). | Always |

Optional, **never by default**: `<Context> / Pages` — only when the file truly composes several full-page layouts out of the sections above (a multi-page site with more than one distinct page template). A single landing page, a style guide, a component library file: no `Pages` page. Adding it "just in case" is exactly the drift this layout exists to stop; create it only once a second real page composition is needed, or when the job asks for a site's live page drawn in Figma (`live-page.md`).

## Why these six and not something else

They are not invented: Archive is the source every diff needs, never built, only renamed. The rest are the build phases `existing-design-checklist.md`'s "Order that worked" already prescribes, one page per phase — base components, then repeated items, then sections — plus Foundations for the variable and style specimens that phase binds values against, plus the QA page `verification.md` already calls for. Missing versions (Mobile, Tablet, Laptop) get no page of their own: they are built as new variants inside the Items and Sections pages' own sets, next to the Desktop they extend. This file only gives each phase one fixed page name, so the organisation a job ends up with no longer depends on which job it is.

## Rules

- **Create all six at the start** (the new step 0 of the workflow in `SKILL.md`), even the ones a small job will barely use. An empty `Items` page for a job with no repeated elements is fine; a missing one is not — the next session, or the next person, should find the same six pages on every file.
- **Never rename or merge them.** `Base`/`Items`/`Sections` stay three pages even when a job is small enough that cramming everything into one would "feel" simpler — that feeling is exactly what produced three different layouts across three jobs.
- **Never add a page outside this list** except the one optional `Pages` page under its stated condition. A new need ("a scratch page for a one-off experiment") is a frame inside an existing page, not a new page.
- **`Archive` is read-only from the moment it is renamed.** No further structural work happens there; every node id on it stays stable for the life of the job, so a diff against it is always meaningful.
