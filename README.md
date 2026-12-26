# Batch journal

A home journal of wine and beer making. Symfony 7.4 + Doctrine (SQLite), Twig, Symfony UX Turbo/Stimulus, Pico.css through AssetMapper (no Node), a single FrankenPHP container.

Quick start (Docker with Docker Compose is enough): `docker compose up --build`, the application is at <http://localhost:8080>.

## Development

- [Running](docs/running.md): requirements, the `dev` environment, commands in the container.
- [Demo data](docs/demo-data.md): the application with sample batches in a separate Compose project.
- [Tests](docs/tests.md): running the tests and their rules.
- [Pre-commit checks](docs/checks.md): `composer check`, project rules, the pre-commit hook.

## Features and configuration

The interface is in English, with a language switch (English/Polish) in the sidebar; the browser remembers the choice for a year. `APP_LOCALE` (`en` or `pl`, `en` when empty) sets the default language.

- [Login](docs/login.md): Guest and Owner, setting the password and the Security Key, the attempt limit.
- [Feedback](docs/feedback.md): issues created from the application, the GitHub token.
- [Reminders](docs/reminders.md): a daily Discord message about Plans.
- [Service Health](docs/service-health.md): what is checked and when a warning is sent.
- [Logs](docs/logs.md): what goes into the log, its format and rotation.

## Server

- [Deploying to the home server](docs/deployment.md): `bin/deploy.ps1`, images, the [Deployment log](docs/deployment.md#deployment-log).
- [Releases](docs/releases.md): releasing a new Version and returning to the previous one.
- [Internet access](docs/internet-access.md): Tailscale Funnel.
- [Database backups](docs/backups.md): backups on a USB drive and restoring the database.

## Other

- [`GLOSSARY.md`](GLOSSARY.md): the domain vocabulary.
- [`CHANGELOG.md`](CHANGELOG.md): what each Version changed.
- [`CODING_STANDARDS.md`](CODING_STANDARDS.md): coding standards.
- [`docs/adr/`](docs/adr/): architecture decisions.
