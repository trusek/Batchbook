# Feedback

The "Report feedback" button at the bottom of the sidebar (only for the Owner) creates an issue in [`trusek/Batchbook`](https://github.com/trusek/Batchbook/issues) with the `needs-triage` label and the path of the page it was reported from ([ADR 0001](adr/0001-feedback-via-github-api.md)). The repository is public: only the title, the description and the path go into the issue, without batch data.

Reporting requires a GitHub token in the `GITHUB_TOKEN` variable. Without it the dialog says that feedback is not configured.

1. On GitHub: *Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token*.
2. *Repository access*: *Only select repositories* → `trusek/Batchbook`.
3. *Permissions → Repository permissions → Issues*: *Read and write*. Nothing more is needed.
4. Set an expiration date (a year at most) and note it down: after it expires the dialog will show that GitHub rejected the token, and a new one has to be generated.
5. Enter the token:
   - on the server add the line `GITHUB_TOKEN=github_pat_…` to `~/batchbook/app.env` and restart the application (`cd ~/batchbook && docker compose up -d`). The deployment script does not change this file, so the token survives later deployments;
   - locally (optional, reports will go to the real repository) add the same line to `.env.dev.local`.

Tests never connect to GitHub: in the `test` environment the HTTP client is replaced with fake services (`tests/Fake/ExternalHttp.php` routes requests to `tests/Fake/GitHubApi.php`).
