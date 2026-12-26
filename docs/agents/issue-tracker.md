# Issue tracker: GitHub Issues

Issues and specs live in GitHub Issues of `trusek/Batchbook`. Use the `gh` CLI for every operation.

## Conventions

- **Spec** (PRD): one issue per feature, label `spec` alone; triage labels go on its tickets. Implementation tickets link to it with `Part of #<spec>` in the body.
- **Ticket**: one issue per vertical slice. Dependencies as a `Blocked by: #N, #M` line near the top of the body; a ticket is unblocked when every listed issue is closed.
- **Triage state**: a label from `triage-labels.md`.
- **Comments and conversation history**: issue comments (`gh issue comment <n> --body-file <file>`).
- **Branch**: one per ticket, from fresh `origin/main`, named `<kind>/<n>-<slug>`: `feature/12-soft-delete-filter`, `adr/37-feedback-github`, `retro/12-ci`, `deploy/29-home-server`, `docs/9-dev-environment`. Before starting, check that the branch you're on is not an already merged one (`gh pr list --head <branch> --state all`).
- **Changelog**: a PR with a notable change adds it to "Unreleased" in `CHANGELOG.md`, by the rules at the top of that file. Exception: until version 1.0 is released, leave "Initial release" alone.
- **Closing**: the PR that implements a ticket says `Closes #N` in its body; merging it into `main` closes the ticket. Close by hand (`gh issue close <n> --comment "<commit or reason>"`) only for work that lands without a PR.

## When a skill says "publish to the issue tracker"

`gh issue create --title "<title>" --body-file <file> --label <label>`. Write the body to a file first; Markdown and non-ASCII characters survive that way.

## When a skill says "fetch the relevant ticket"

`gh issue view <n> --json title,body,comments,labels,state`. The user normally passes the issue number. Plain `gh issue view <n> --comments` printed nothing in Git Bash.

## Frontier

`gh issue list --label ready-for-agent --state open --search "-label:spec"`, then drop issues whose `Blocked by:` issues are still open. Lowest number wins.

## History

The MVP was tracked as markdown files under `.scratch/mvp/` before the move to GitHub. Its spec and tickets were copied into issues; the files are in git history (commit `8dbee4d`).
