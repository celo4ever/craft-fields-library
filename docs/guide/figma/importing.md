# Import a component

Importing a component is a request to Claude Code. You give it the component's Figma link, and it imports the component, measures it against the design and installs it. You review the result and approve it. Claude Code takes the same steps for every import, so you always know where it stops for you and what's left to you at the end.

Before your first import, set the project up and connect the component's Figma file. [Set up once](setup.md) has both steps.

## Ask

Select the component set in Figma, the one whose variants are its versions (Mobile, Desktop…), copy its link, and ask:

```prompt
Import this Figma component as "Home · Hero": <figma link>
```

The name is what editors see in the Control Panel. Give every import of one design system the same prefix, such as `Acme · Hero`, so a section's **Modules** groups them under an **Acme** menu. If you give no name, or leave the prefix out, Claude Code names the import with its design system's prefix, as its skill asks, and tells you the name it chose. Check that name, because it's what editors see.

A header or a footer is imported the same way. When its set says `CMS: global` in Figma, it becomes a global set instead of a block.

## What Claude Code does

It follows the plugin's `figma-import` skill, which takes the same steps in the same order for every import:

| Step | What happens |
|---|---|
| **Checks the project** | Is the token there, was the Brand loaded from this file, are its buttons and links imported, can the site be written? Anything missing is fixed first. |
| **Imports the component** | Reads the set from Figma, checks it against the importer's rules, and writes a new component into your project with the migration that installs it. A design that breaks a rule builds nothing. |
| **Reads the plan** | Goes through the component's elements, its fields and every message the importer gave, and decides what each one needs. |
| **Measures it against Figma** | Renders the component in a browser and compares every element with the design, at each version's width and at the widths in between. |
| **Installs it** | Backs up the database, runs the migration and builds the site's CSS. The component is now an entry type of your site. |
| **Puts it on the review line** | Records what the checks found as problems. The import waits at **To check** until a person reviews it. |

Every check leaves a number that someone else can read, such as "24 of 24 element boxes within 4 px of the design, over both versions", never an impression that it looks right. If you want to see exactly what ran, [Importing by hand](by-hand.md) shows each step's command and what it prints.

## Where it stops and asks you

Claude Code doesn't guess where a decision belongs to you:

- **A design that breaks a rule.** When the importer finds an error, such as a colour typed in by hand instead of bound to a variable, nothing is built. Claude Code tells you what to fix in Figma, step by step. It can make the fix itself with the `figma-prepare` skill, in a Figma file you've allowed it to change. In your real project file, it lists the changes and asks before making them. Then it imports again.
- **A choice the design doesn't make.** Some messages need a decision, not a fix, such as a list whose items have different styles. Claude Code brings it to you instead of choosing.
- **A command your settings don't allow.** Claude Code asks for your permission before it runs one, such as the migration or a change to Project Config.

It never gives the verdict, never changes a Figma file you haven't allowed, and never sends a comment to Figma unless you ask. [What Claude Code can and can't do](claude-code.md) has the full list.

## What it hands you

When it's done, Claude Code tells you what it did, what its checks measured, and what it left for you to decide. The import itself waits in **Fields Library › Imports**, at **To check**.

## What you do

1. **Review it.** Open **Fields Library › Imports**, open the Figma file and click **Review** on the component's row. The preset editor opens on its **Review** tab, next to the component. Look at it at each breakpoint, report a problem on any element that's wrong, and click **Ok** when nothing's left to fix. Only a person can approve an import. [Review an import](reviewing.md) explains every action.
2. **Hand back what you found.** If you reported problems, ask Claude Code to fix them:

   ```prompt
   Fix the problems of the Home · Hero import.
   ```

   It reads the review, fixes each problem where it belongs, in the preset or in Figma, and marks it resolved with a note. Then you check again and give the verdict.
3. **Put it on a page.** In an entry, open a section's **Modules**, click its design system's menu, such as **Home**, and choose the component. A header or a footer becomes your site's in **Fields Library › Settings**, once you've filled in its global. Claude Code can fill a test page with the design's own texts and images, so you see it on the site first, but a page's real content is yours to write.
4. **Deploy it.** The component's folder, its migration and `config/project/` are committed like any change, and other environments install the component when they run the `craft up` command. You never import from Figma on production. [Deploying](../getting-started/deploying.md) explains how a change reaches production.

## When the design changes

Ask Claude Code to import it again:

```prompt
The Home · Hero design changed in Figma. Import it again.
```

It reads the new design, rebuilds the component and installs the change. The import goes back to **To check**, because its design is new, and waits for your review. [Changing an import later](updating.md) covers this case, and also how to correct one import, add a form inside it and remove it.
