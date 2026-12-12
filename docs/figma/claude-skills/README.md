# Claude Code skills for Figma → CMS work

The canonical copies of the skills Claude Code uses with this plugin. They live in the plugin so they travel with it to every project and are versioned with the code they describe.

| Skill | What it does |
|---|---|
| `figma-prepare/` | Prepares a Figma file so the importer translates it without guessing: structure, foundations, missing versions, fluid Desktop, spacing, range checks. Holds the knowledge the work produced (`references/`) and the verification scripts (`scripts/`). |
| `figma-import/` | Runs the importer on a prepared component (doctor, import, verify, install) and its review on the import line. |
| `figma-importer-dev/` | For the plugin's makers: improves the importer's modules, its goldens, bench and fixtures. Not installed in projects. |

The worked example is `../records/ilumnia-preparation-log.md`, the log of the first preparation, which the references cite.

The Figma skills for Figma's own agent (`cms-disenar`, `cms-preparar`) are in `../figma-skills/`; they are uploaded to Figma, not to Claude Code.

## Install

**In a project:** `php craft fields-library/skills/install` copies `figma-prepare` and `figma-import` (with `fields-library-component`) into the project's `.claude/skills`, written for any project; commit them so every developer has them. Running it again after an update updates every file the project never changed (a version the plugin shipped, listed in `src/skills/shipped.json`) and keeps the ones it changed: `--dry-run` lists them and `--force` takes the plugin's.

**The plugin's makers** link the checkout they develop in, so an edit here is the skill everywhere, `figma-importer-dev` included:

```bash
mkdir -p ~/.claude/skills
for skill in figma-prepare figma-import figma-importer-dev; do
  ln -sfn "$(pwd)/docs/figma/claude-skills/$skill" ~/.claude/skills/$skill   # run from the plugin root
done
```

## Keep them growing

Every piece of work adds to them:
- a Plugin API behaviour → `figma-prepare/references/plugin-api.md`;
- a design decision with its reason → `references/design-rules.md`;
- a recurring problem of existing designs → `references/existing-design-checklist.md`;
- a tested script block → `references/snippets.js`.

Write each one generically, with the project as an example, and commit it with the plugin, after `php scripts/build-skill-hashes.php`: it lists the new version in `src/skills/shipped.json`, so `skills/install` updates a project's untouched copy (`tests/SkillCopyTest.php` fails until it does). `figma-importer-dev` stays in this repository and is not listed.
