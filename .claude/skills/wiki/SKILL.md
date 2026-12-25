---
name: wiki
description: Pull the latest state of the project's GitHub wiki (dirkpeter/watch-bucketlist.wiki) into ./wiki and re-read it, so the spec in context is current. Use when the user says "/wiki", asks to update/refresh/pull the wiki or spec, or when the spec might have changed since the session started.
---

# Refresh the wiki

The spec lives in the GitHub wiki `dirkpeter/watch-bucketlist.wiki`, cloned into `./wiki`
(a separate git repo, ignored by the main repo). CLAUDE.md's wiki imports are only
loaded at session start, so after a pull the new text must be read explicitly.

## Steps

1. **Pull.** Note `git -C wiki rev-parse HEAD`, then run `.claude/hooks/load-wiki.sh`
   from the repo root. It pulls (or clones) `wiki/`, regenerates
   `.claude/wiki-pages.md` and prints the new/changed pages. If it reports a failed
   pull because of local changes or diverged history, stop and tell the user. Do not
   reset, stash, or force anything in `wiki/`.
2. **Show what changed.** If the commit moved, run `git -C wiki log --oneline <old>..HEAD`
   and `git -C wiki diff --stat <old>..HEAD`. If nothing changed, say so and stop.
3. **Re-read** every page the hook listed, in full, plus any changed on-demand page
   you already read this session. From now on the freshly read text is the spec.
4. **Summarize briefly**: new commits and substantive spec changes (new or changed
   behaviour, rules, data model, open points). Point out anything that conflicts
   with code already in the repo.

## Rules

- Keep the wiki in sync with decisions made in sessions: update affected pages without
  asking, then commit and push the wiki. Pushing changes the live GitHub wiki.
  When adding, renaming or removing a page, update the index on Home.md and `_Sidebar.md` too.
