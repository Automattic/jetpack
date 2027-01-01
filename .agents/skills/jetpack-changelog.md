---
description: Create a changelog entry for a Jetpack project using the changelogger tool
---

Create a changelog entry for a Jetpack project.

Instructions:
1. Check git changes to identify which project was modified: `git diff --name-only trunk..HEAD`
2. Analyze the changes to determine:
   - Which project was modified (look at file paths)
   - Significance level (patch for bug fixes, minor for features, major for breaking changes)
   - Type based on the nature of changes and project type
   - Description by summarizing the changes
3. Run the changelog command via the Jetpack CLI:
   ```bash
   jetpack changelog add <project> \
     --no-interaction \
     --significance={significance} \
     --type={type} \
     --entry="{description}"
   ```
   Where `<project>` is the slug, e.g. `plugins/jetpack`.
4. If the change is in a shared project (e.g. `packages/*` or `js-packages/*`) and is user-facing, consider whether to add an entry to each plugin whose users would notice it. The command above never prompts for these. See `AGENTS.md` § "User-Facing Changes Outside a Plugin Also May Need Plugin Entries" for how to choose the plugins and word the entries.
5. Stage the generated changelog files with `git add`

Types:
- `plugins/jetpack`: major, enhancement, compat, bugfix, other (defined in its `composer.json` at `.extra.changelogger.types`)
- Everything else: added, changed, deprecated, removed, fixed, security

Deduce everything from the git changes - do not ask the user for input.
