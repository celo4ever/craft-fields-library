# Claude Code skills for building with the plugin

The canonical copies of the skills Claude Code uses to extend a site with this plugin, versioned with the code they describe. The Figma skills are in `../figma/claude-skills/`.

| Skill | What it does |
|---|---|
| `fields-library-component/` | Makes or changes a page block of the site's own: a component with presets the CP editor styles (`components/create`, `validate`, `migration`, `remove`), or a plain Craft block rendered by its partial; and customises a library component or an import in code (`components/wrap`, `eject`, `fork`, `check`, `figma/detach`). Its `references/` hold the content model, the manifest, the template, the presets and the customisation ladder. |

## Install

**In a project:** `php craft fields-library/skills/install` copies it into the project's `.claude/skills` with the Figma skills; commit them so every developer has them.

**The plugin's makers** link the checkout they develop in instead, so an edit here is the skill everywhere:

```bash
ln -sfn "$(pwd)/docs/claude-skills/fields-library-component" ~/.claude/skills/fields-library-component   # run from the plugin root
```

## Keep it true

The skill teaches the contract of `../specs/P2-CONTRACTS.md` §1.5, and `tests/Packages/PackagesTest.php` proves on every push that the package `components/create` writes passes `components/validate` and renders. A change to the package contract changes the skill in the same commit, and a change to a skill runs `php scripts/build-skill-hashes.php`, so `skills/install` knows the new version as the plugin's (`tests/SkillCopyTest.php` fails until it does).
