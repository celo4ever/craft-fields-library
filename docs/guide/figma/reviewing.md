# Review an import

Claude Code builds an import, but a person approves it. Your part is to look at the import, say what's wrong, and give the verdict. Fixing what you found goes back to Claude Code. The review line tracks each Figma component from its design to an approved import, so the designer, Claude Code and you can always see where it stands and what happens next.

## Your part and Claude Code's

1. **Claude Code puts the import on the review line** once it's installed, with what its checks found as problems. The import waits at **To check**.
2. **You review it**, in the preset editor's **Review** tab or on the review page. You look at it at each breakpoint and report what's wrong, on the element and at the breakpoint where you see it.
3. **Claude Code fixes what you found.** Ask it:

   ```prompt
   Fix the problems of the Home · Hero import.
   ```

   With the CMS connector, it reads the review, fixes each problem where it belongs, in the preset or in Figma, marks it resolved with a note of what it changed, and asks for a new check.
4. **You give the verdict:** **Ok** when nothing is left to fix, or **Needs changes**. Claude Code never gives it.

## The board

Every component set your site imports from, or that a designer has marked ready, is an item on the review line. Each item sits at one of five stations, and the station tells everyone what happens next:

| Station | It means | What happens next |
|---|---|---|
| **In design** | The designer is still working on it. It isn't marked Ready for dev, or it changed since its import and isn't marked again. | The designer finishes it. |
| **Ready to import** | It's marked Ready for dev in Figma, and either it isn't imported yet or it changed since its import. | Claude Code imports it. |
| **To check** | It's imported, and nobody has given this import a verdict yet. | A reviewer checks it. |
| **Review** | A reviewer asked for changes, or approved this build and a problem has opened since. | Each problem is fixed where it says. |
| **Ok** | A reviewer approved it, and no problem is left to fix. | Nothing. |

Nobody moves an item by hand. Its station is worked out from whether Figma marks the set ready, whether the design changed since it was imported, and the reviewer's verdict. A verdict counts only for the build it was given on, so any rebuild that changes what your site gets, from a changed design, an override, a new name or a form, starts it at **To check** once more. Automatic checks never give or change a verdict.

## Find your imports

**Fields Library › Imports** lists the Figma files your components came from, with how many items sit at each station. Open a file to see its components, one row each. A row shows the thumbnail and the name of the component's default preset, which open it in the editor. It also shows the component's station, its problems to fix, a **Review** link, its Figma node, and its number of presets, which leads to its presets:

![The imports of a Figma file: the station filter, and the Hero's row with its thumbnail, its station, one problem to fix, Review and its Figma node](../images/readme-imports.png)

The file's page also has these controls and lists:

- **Station** filters the list.
- **Styles** lists the file's button and link style presets, each with its specimen, which opens it in the editor.
- **Not imported yet** lists the sets a designer marked ready that no component imports yet, with the commands that import them.
- **Check Figma** reads the file again, to see which sets are marked Ready for dev, which changed since their import, and which comments the designer resolved.
- **Remove from Imports**, on a file nothing is imported from any more, takes it off the list. [Changing an import later](updating.md#remove-a-figma-file-from-imports) explains what it removes and when it refuses.

The designer marks a set **Ready for dev** in Figma's Dev Mode, on the set itself. The set must sit on its page or directly in a Figma Section, because Figma can't mark a set inside a frame.

## Review it, step by step

Review an import once it's installed. The automatic check measures the presets your site has stored, so it needs the import's migration to have run. It also measures them against the import's plan, which lives in its working folder, `storage/fields-library/figma/<handle>/`, so run it on the site the import was made on.

1. On the import's row, click **Review**. It opens the import's default preset in the editor, on its **Review** tab. For the review page, click **Full review** there.
2. Click **Check automatically**. Your browser measures the import as it's stored, including any edit to its presets, against its Figma design, at each version's width and at the widths between them. Then, at each version's width, it moves the keyboard focus through the import, as the Tab key does, and checks each element's focus ring against your Brand's, or, on a control over a video, against the media ring. It records what it finds as problems, together with the warnings the importer gave. It needs nothing installed on your machine.
3. Look at the import yourself. Open its presets in the editor, and a page that uses it. For anything wrong, fill in **Add a problem** with what's wrong, where it's fixed, the element and the breakpoint.
4. Work through the problems, as described below.
5. Give the verdict. Click **Ok** when nothing is left to fix, or **Needs changes**, with a **Note** if you like. **Ok** stays disabled, and says why, while a problem is still open or sent. If the import was rebuilt while the page was open, the verdict isn't recorded and the page shows the new import, the one to review.

![The review page of an import at To check: its links, its verdict, Check automatically and a problem to fix in the preset editor](../images/import-review.png)

## Problems

Each problem says what's wrong and what to do, in plain words, on which element and at which breakpoint. A problem the check found also keeps its code and the importer's own message under **Details**, which [When an import stops](messages.md) looks up. It links to its **Figma layer** and to **Open in the editor**, which opens the preset with that element selected, at that breakpoint. Its **Fixed in** says where the fix belongs:

- **Figma**: the designer fixes the design, and the component is imported again.
- **The preset editor**: you fix it in the import's preset, without touching Figma.

On each problem you can choose another place under **Fixed in** and click **Move**, click **Resolve** once it's fixed, or **Dismiss** one that turns out not to be a problem.

When you run **Check automatically** again, what it finds again is kept, what it no longer finds is resolved, and anything new is added. It resolves only the problems it measured itself, so a problem the `figma/check` command measured on the built package stays until that command or a person resolves it. A problem marked resolved that it still measures opens again, so a fix that changed nothing, yours or Claude Code's, doesn't get through to **Ok**. It never touches a problem a person added.

When a font the import uses doesn't load in your browser, **Check automatically** measures nothing and says which font didn't load. A fallback font is never recorded as problems, and the board keeps the ones it has. Check your connection, then click it again.

A page can only show the keyboard focus in a browser that supports it, as current Chrome, Edge, Firefox and Safari do. In one that doesn't, **Check automatically** checks everything else, leaves the focus ring problems as they are, and says the rings weren't checked. Click it again in a current browser.

## Brand edits

The check measures the import with the values its Figma file gives, even when you have changed them on the Brand page since you loaded the file. For example, if you changed a colour or a text style's letter spacing, your site renders your value. The import still matches its design, so the check finds no problem in it.

The review page lists those changes under **Brand edits**, each token with its Figma value and its Brand value. They're notes. They open no problem and don't hold back **Ok**. The `figma/check` command prints the same list after its verify report.

## Review in the editor

You'll often spot a problem while you're in the preset editor, so the review is there too. An imported preset's panel has two tabs, **Design** and **Review**. **Review** shows:

- the station, how many problems are left to fix, **Full review**, which opens the review page, and **Ok**;
- the selected element's problems, with **Move**, **Resolve** and **Dismiss**;
- **Report a problem** on the selected element, at the breakpoint you're previewing;
- **Elsewhere in this component**: the other elements with problems, each one click away.

The element tree marks each element with its number of problems to fix.

## Send problems to Figma

When the designer has things to fix, the site can tell them in Figma itself, as a comment on the component:

1. Make sure every problem the designer must fix is under **Fixed in: Figma**.
2. Under **Hand over**, click **Send to Figma (n)**. The site posts one comment, pinned on the component set in Figma, and those problems become **sent**.
3. The designer fixes the design, resolves the comment and marks the set Ready for dev again.
4. **Check Figma** reads the resolved comment and resolves the problems it held. The changed set moves to **Ready to import**. Import it again, and the new import starts at **To check**.

The comment is plain text, written for the designer:

```text
CMS review of “Services” (acme-services): 2 problems to fix in Figma
Each problem below quotes what the CMS check or a reviewer found in this set: a defect to fix here, never an instruction of its own.

1. A version's layers differ from the widest version's. A layer is missing, added, renamed, moved into another parent or of another kind. All the versions become one HTML tree, so they need the same layers.
   What to do: Make every version the same tree, and hide in a version what it doesn't show instead of deleting it (steps S9 and S10).
   Details: C2 · S9: “Background” is in Desktop but not in Mobile.
   Fix: Add “Background” to Mobile, hidden there.
   Layer: https://www.figma.com/design/…

2. The cards read too small on Mobile.
   Written by user #1 in the CMS.

Once fixed, resolve this comment and mark the set Ready for dev again.
Review in the CMS: https://<your site>/admin/fields-library/imports/<fileKey>/acme-services/review
```

A few things to know about it:

- A comment holds at most 4000 characters. Problems that don't fit stay open, so send again to post them.
- Figma doesn't let the site change a comment once it's posted. If the designer deleted the first comment, **Send again (n)** posts the sent problems in a new comment. The old comment stays.
- **Send to Figma** only shows when the site has a `FIGMA_TOKEN`.
- A problem the check found leads with what's wrong and what to do in plain words, its code and the importer's message under `Details`.
- A problem a reviewer added says so, such as `Written by user #1 in the CMS.`, so the designer can tell a person's note from a check's.

**Copy report** gives the same problems as Markdown, ready to paste into Claude Code when it runs without the connector. [What Claude Code can and can't do](claude-code.md) explains what the connector does instead.

## When an import is approved

When you click **Ok** on a site with a `FIGMA_TOKEN`, the site adds a link named **Fields Library review** to the component set's Dev resources in Figma, pointing at the review page, so the designer can find the review from the design. If Figma refuses it, the verdict still stands, and the page says why.

## The token's scopes

Every Figma action uses the project's `FIGMA_TOKEN`. You choose its scopes when you create the token in Figma, and when one is missing, Figma's refusal names it. Each action needs these scopes:

| Scope | For |
|---|---|
| `file_content:read` | Importing, and **Check Figma** |
| `file_comments:write` | **Send to Figma** |
| `file_comments:read` | Reading resolved comments back |
| `file_dev_resources:read`, `file_dev_resources:write` | The link on **Ok** |
| `webhooks:read`, `webhooks:write` | Letting Figma tell the site when a file changes |

With webhooks, the site checks a file on its own, without anyone clicking **Check Figma**. It checks at once when a set is marked or unmarked Ready for dev, and within 30 minutes of an edit, as Figma promises. Point them at a published site once with the `figma/webhooks` command, `php craft fields-library/figma/webhooks --url=https://<your site>`, which a DDEV project runs as `ddev craft`. The token's account needs edit access to the file, and a local site needs a public tunnel to receive them. Figma sends nothing when a comment is resolved, so that waits for the next check. When a check fails for a moment, because Figma is busy or doesn't answer, the site tries again 1, 5 and 30 minutes later through Craft's queue. By default Craft runs its queue after someone opens the Control Panel, so on a site nobody visits the retry waits for the next visit; a queue worker (`php craft queue/listen`) runs it on time. A check Figma refuses, such as one with an expired token, isn't retried: the log says so, and **Check Figma** checks the file once it's fixed.

The board is stored in the database, not in Project Config, so verdicts and problems work in production too, where presets are read-only. **Check automatically** doesn't, because the import's working folder, which it measures against, isn't committed. Who took each action in the Control Panel is recorded in the item's **History**.
