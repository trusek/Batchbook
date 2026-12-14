Running, tests and Docker-on-Windows pitfalls: `docs/agents/dev-environment.md`.
Home server (deployment, logs, production database, sudo): `docs/agents/server.md`.

## Code comments

DRY for knowledge: a comment that narrates what the code already says (what a method does, what data it assembles, where a form posts) is a duplicate and will drift from the code. A comment answers *why*: a business rule, the reason behind a decision, an external constraint (Turbo, cron, Discord, law). When a line seems to need a *what* comment, rename or extract a method instead. Keep `@param`/`@return`/`@var` docblocks only for types a PHP signature cannot express (`list<…>`, `array{…}`).

## Agent skills

### Issue tracker

Before picking up a ticket, creating a branch or opening a PR, read `docs/agents/issue-tracker.md` (GitHub Issues in `trusek/Batchbook`, via `gh`).

### Triage labels

Uses the five default triage labels (needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix), applied as GitHub labels. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and `docs/adr/` at the project root. See `docs/agents/domain.md`.
