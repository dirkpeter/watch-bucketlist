# Flimmer

A shared watchlist for movies and series (PWA) at `https://flimmer.dirk-peter.de`,
built on the same stack and patterns as Paul (`dirkpeter/paul`). The project's spec
lives in the GitHub wiki (`dirkpeter/watch-bucketlist.wiki`). Orca's setup script
(`orca.yaml`) clones it into `./wiki` in every worktree. That folder is a separate
git repo and is ignored here.

## Spec

@wiki/Home.md

@.claude/wiki-pages.md

- The wiki is the source of truth for scope, behaviour, architecture and work
  packages. Its pages describe the current state per aspect (Grundlagen,
  Funktionen, Gestaltung, Betrieb); there is no decision log.
- `wiki/Home.md` holds the vital info, open points and an index of all other pages.
  `Konventionen.md` is always loaded as well. Pages listed under "Not loaded" in the
  imported page list are not in context: read the ones relevant to the task (per the
  index) before relying on the spec.
- Wiki links `[[Page Name]]` point to `wiki/Page-Name.md` (spaces become dashes).
- A SessionStart hook (`.claude/hooks/load-wiki.sh`) pulls `wiki/` at every session
  start and regenerates `.claude/wiki-pages.md` (git-ignored): imports for the pages
  in `.claude/wiki-core.txt`, a list of the rest. Pages it reports as new or changed
  are not in context yet: read them.
- To refresh mid-session, use `/wiki`.
- Keep the wiki in sync with decisions made in sessions: write them into the affected
  pages as current state (and remove outdated statements) without asking, then commit
  and push the wiki. Pushing changes the live GitHub wiki. When adding, renaming or
  removing a page, update the index on Home.md and `_Sidebar.md` too. Write the wiki
  in German.
- The wiki overrules the design boards: designs are guidelines; where they differ
  from a definition in the wiki, the wiki wins (see Konventionen, "Wiki und Design").
- Paul is the reference implementation for shared building blocks (API skeleton,
  auth, sessions, rate limits, invites, migrator, setup, deploy). Reuse its code and
  adapt it rather than reinventing; the wiki page "Architektur" says what differs.
