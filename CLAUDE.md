Running, tests and Docker-on-Windows pitfalls: `docs/agents/dev-environment.md`.
Home server (deployment, logs, production database, sudo): `docs/agents/server.md`.
Coding standards (comments say *why*, not *what*): `CODING_STANDARDS.md`.

## PhpStorm MCP

Symbol usages, navigation, inspections and refactoring: use the PhpStorm MCP tools (`mcp__phpstorm__*`, deferred: load with ToolSearch) when connected; the IDE index understands PHP and Twig.

## Agent skills

### Issue tracker

Before picking up a ticket, creating a branch or opening a PR, read `docs/agents/issue-tracker.md` (GitHub Issues in `trusek/Batchbook`, via `gh`).

### Triage labels

Uses the five default triage labels (needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix), applied as GitHub labels. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and `docs/adr/` at the project root. See `docs/agents/domain.md`.
