# Triage Labels

The skills speak in terms of five canonical triage roles. This file maps those roles to the actual label strings used in this repo's issue tracker.

| Label in mattpocock/skills | Label in our tracker | Meaning                                  |
| -------------------------- | -------------------- | ---------------------------------------- |
| `needs-triage`             | `needs-triage`       | Maintainer needs to evaluate this issue  |
| `needs-info`               | `needs-info`         | Waiting on reporter for more information |
| `ready-for-agent`          | `ready-for-agent`    | Fully specified, ready for an AFK agent  |
| `ready-for-human`          | `ready-for-human`    | Requires human implementation            |
| `wontfix`                  | `wontfix`            | Will not be actioned                     |

When a skill mentions a role (e.g. "apply the AFK-ready triage label"), use the corresponding label string from this table.

The labels exist in the GitHub repo; besides them, `spec` marks a feature spec (PRD).

## Before `ready-for-agent`

Each "new test: X" acceptance criterion names a behaviour that is broken before the change, so the test goes red first and proves the change. When the change is a refactor that keeps behaviour, the criterion is "existing tests stay green", and a new test is asked for only where it can fail. #12 asked for a test that passed on the old code too: its behaviour was already covered elsewhere, so the test guarded nothing new.
