# The server sends feedback through the GitHub API

The "Report feedback" button creates an issue in `trusek/Batchbook` with the `needs-triage` label. This is done by the application server through the GitHub REST API, with a fine-grained token (only "Issues: write" for this repository) in the `GITHUB_TOKEN` variable in `.env`.

We rejected the simpler way: a link to the "New issue" form on github.com with the title, body and label filled in. It needs neither a token nor server-side code, but it takes you out of the application and requires being logged in to GitHub in the browser, also on the phone. We wanted a form in the application and sending with one click.

## Consequences

- The application has its first secret besides `APP_SECRET` and its first external service. The token is entered by hand into `.env` on the server, and the deployment script does not touch it. It reaches the container through the `environment:` section in `compose.yaml`, just like `APP_SECRET`.
- The token expires (after a year at the latest). The application recognises an expired token, missing permissions and GitHub being unavailable, and shows a separate message for each case. Without a token the dialog says straight away that feedback is not configured.
- The repository is public, so only the page path goes into the issue, without batch data.
