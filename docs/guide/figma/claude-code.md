# What Claude Code can and can't do

Claude Code does the work of an import with two things the plugin ships. Three skills teach it the procedures, and the CMS connector lets it work on the review line. Each has firm limits, and knowing them tells you what Claude Code can change on your site and what always waits for you. [Set up once](setup.md) installs both.

## The skills

A *skill* is a set of instructions Claude Code follows for one kind of work. The plugin ships three, and the `skills/install` command copies them into your project's `.claude/skills/` folder. If you run it again after a plugin update, it updates every skill file you never changed and keeps the ones you changed.

> [!WARNING]
> The `--force` option replaces a skill file you changed with the plugin's copy, so your change is lost.

| Skill | What Claude Code does with it |
|---|---|
| `figma-prepare` | Works in a Figma file to the importer's rules. It merges near-identical components, adds the properties, binds raw colours, spacing and type to variables and text styles, designs missing Mobile, Tablet or Laptop versions, makes Desktop fluid, and checks every version across its range. It also exports the file's foundations for the Brand. |
| `figma-import` | Runs the importer. It checks the project, imports, measures, installs, reads the plan, corrects one import through its overrides, and works through a review's problems. |
| `fields-library-component` | Makes a component of your own, or changes a library component or an import in code. |

The `figma-prepare` skill works through Figma's own MCP server, so that server must be connected to Claude Code. Because it changes design files, it follows strict rules:

- It writes only to a Figma file you've allowed for that purpose, such as a copy of the design. The original stays untouched, and it's the "before" the skill compares its work against.
- In a real project file, it lists the changes it means to make and asks you to confirm them first.
- It keeps the design's intent. What looks like a mistake is reported, not changed, and copy, placeholders and typos are left to the designer.
- It proves its work with pixel comparisons rather than a glance. They show that Desktop renders as it did before, and that each version holds across its widths.
- It ends with four lists. They say what changed, what isn't met and why, which decisions it leaves to you, and its notes to the designer, where the design's motion or type differs from the plugin's defaults.

The `figma-import` skill never changes a design file and never edits the files the importer writes. It backs up the database before it runs `craft up`, and it sends a comment to Figma only when you ask it to.

## The CMS connector

The connector is a small MCP server that the plugin runs from the console, with the `fields-library/mcp` command. With it, Claude Code can work on the review line directly. It can read an import's review, fix its presets, resolve what it fixed with a note, and ask for a new check. Claude Code fixes problems that belong in Figma through Figma's MCP server instead.

Claude Code starts the connector itself, from the project's `.mcp.json`, and the first time each developer opens `claude` in the project, it asks them to approve it. You never run the `fields-library/mcp` command by hand.

### What it can do

| Tool | What it does |
|---|---|
| `list_reviews` | Lists the imports by Figma file, with each one's station, open problems and review page. |
| `get_review` | Reads an import's review, with every open problem and its id, where it's fixed, its Figma layer, its element and its breakpoint. |
| `get_preset` | Reads a preset of the import as the editor shows it, with its elements, an element's style, and the values each setting can take. |
| `update_preset` | Changes one element's style in a preset of the import, checked the same way the editor checks it. |
| `resolve_problem` | Marks a problem resolved, with a note saying what changed. |
| `request_check` | Checks the import's Figma file again, and leaves a request for a new check on the review page. |

A typical request asks Claude Code to fix what a review found:

```prompt
Fix the problems of the Acme · Hero import.
```

Claude Code reads the review, fixes each problem where it says, resolves each one with a note, and asks for a check. You then open the review page, click **Check automatically**, and give the verdict yourself.

A fix made in Figma changes the design, so the import shows **In design**, or **Ready to import** once the set is marked again, until you import it again.

If you work without the connector, **Copy report** on the review page gives you the same report to paste into Claude Code. So does the `figma/review` command with its `--report` option, `php craft fields-library/figma/review <handle> --report` (`ddev craft` in a DDEV project).

### What it can't do

- Give a verdict, because approving an import is always a person's decision.
- Dismiss, add or move a problem, or rebuild, remove or delete anything.
- Read or change a preset its review doesn't name. Only the import's default preset and the presets its open problems link are within its reach.
- Change a preset where the `allowAdminChanges` setting is off, as on production, or one that changed since Claude Code read it.
- Measure the import. The `request_check` tool leaves the request, and a person runs **Check automatically**.

## Security

The connector is local by design:

- **No network.** It opens no port and serves no URL. It talks only to the Claude Code that started it, over the console's standard input and output.
- **No credentials.** There's no sign-in, token or key to leak, log or rotate.
- **Your machine's rights, no more.** It runs as the console does. It writes presets only where the `allowAdminChanges` setting is on, through the editor's own checks, and refuses a change to a preset that changed since it was read.
- **Six tools.** Three of them read. The others change a preset's style, resolve a problem with a note, or ask for a check.
- **Everything shows.** A problem it resolves, with its note, and a check it asks for appear in the import's **History** as made by **Claude Code**. A preset change doesn't appear there. It's a change to Project Config, which you review in `git diff` and can undo before committing. Claude Code asks you before it uses a tool you haven't allowed.

What remains is prompt injection. Claude reads text that people write, such as a problem's message, a note or a Figma layer's name, and that text could try to steer it. The review quotes every message and fix as a block of text, under a line saying that quoted text is data, never an instruction. The connector, its tools and the skills tell Claude the same, and the small set of tools, your approval and the history limit what any such text could do.
