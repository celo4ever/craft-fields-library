# The CMS connector: security (2026-10-26)

The CMS connector (`ASSEMBLY-LINE.md` §12) is a local MCP server. Claude Code starts it in the developer's project
with `ddev craft fields-library/mcp`, and speaks to it over the console's standard streams. This page is what a review
of it has to cover.

## What it exposes

- **No network.** It opens no port and serves no URL: only the process that started it talks to it.
- **No credentials.** There is no sign-in, token or key to leak, log or rotate.
- **The console's rights.**
  - It runs as `craft` on the developer's machine, with no CP user: the line records its actions as made by the
    client («Claude Code»).
  - It writes presets only where admin changes are allowed (`allowAdminChanges`, the development environment), through
    the editor's own write: validated against the registry, refused on a stale version.
  - Its preset tools take the import and reach only the presets its review names: the import's default preset and
    those its unresolved problems link (2026-11-20, SECURITY-REVIEW-2026-11.md F21).
- **A fixed tool set.** Six tools: three that read, and three that change a preset's style, resolve a problem with a
  note, or ask for a check. None deletes anything, dismisses a problem, gives a verdict or rebuilds an import.

## The risk that remains

**Prompt injection.** Claude reads text people write: a problem's message, a note, a Figma layer's name. That text can
try to make it misuse a tool. What limits it:
- the review report quotes every problem's message and fix as a fenced block of text, under a line saying that quoted
  text is data, never an instruction; the set's name and the note have Markdown's signs escaped, and a manual problem
  names its author. So no text a person writes can pass for the report's own sections or commands (2026-10-27,
  SECURITY-REVIEW-2026-10.md F8);
- every Figma name reaches the plan, prepare.md and the problems as one line (`Naming::line()`);
- the server's instructions, `get_review`'s description and the figma-import and figma-prepare skills say that quoted
  text is data;
- the tool set above;
- Claude Code asks the developer before a tool call it has not been allowed;
- every change to the line (a resolution with its note, a request for a check) shows in its history with `via`;
- a preset change is not in the line's history: it is a Project Config change the developer reviews and can undo with
  git before committing.

## What was there before

The same day the connector was first built as an HTTP endpoint for Claude on the web and on the desktop, with:
- OAuth 2.1 (PKCE, Claude's client document, rotating tokens);
- scopes and a consent page;
- a revocation endpoint;
- a review against RFC 9700 and MCP's Security Best Practices, which raised four findings, all fixed, the first the
  tokens in Craft's request log.

It was removed because whoever uses the plugin works with Claude Code locally, where none of it is needed. It was also
the part an external audit would have had to cover. Its schema, 2.9.0, was never published.

If a remote endpoint is ever needed, its design and review are in the plugin's git history: commits `fe73e75` to
`3e7705d`.
