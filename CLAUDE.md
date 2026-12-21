Running, tests and Docker-on-Windows pitfalls: `docs/agents/dev-environment.md`.
Home server (deployment, logs, production database, sudo): `docs/agents/server.md`.
Coding standards (comments say *why*, not *what*): `CODING_STANDARDS.md`.

## PhpStorm MCP

When a PhpStorm MCP server is available (`mcp__phpstorm__*` or `mcp__jetbrains_air_ide__*`), prefer its tools over Grep/Glob/Read for searching code, finding symbols and usages, navigation, inspections and refactoring — the IDE index understands PHP and Twig semantics that text search misses. These tools are deferred: load them with ToolSearch first. Fall back to Grep/Glob only when no IDE tool covers the task or the server is not connected.

## Agent skills

### Issue tracker

Before picking up a ticket, creating a branch or opening a PR, read `docs/agents/issue-tracker.md` (GitHub Issues in `trusek/Batchbook`, via `gh`).

### Triage labels

Uses the five default triage labels (needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix), applied as GitHub labels. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and `docs/adr/` at the project root. See `docs/agents/domain.md`.
