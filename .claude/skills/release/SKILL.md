---
name: release
description: Release a new Version - release notes, tag, GitHub Release and deployment to the home server.
disable-model-invocation: true
---

# Releasing a new Version

Go through the steps of ["Releasing a new Version"](../../../docs/releases.md#releasing-a-new-version) from `docs/releases.md` in order. Finish each one with its "Done when" condition; when it is not met, stop and show the Owner the result.

**Gate: step 4.** Show the Owner the Version number and the full release notes and end your turn. Do the commit, tag, push, GitHub Release and deployment only after they reply approving that number and that content. Invoking `/release`, even with a number, is a request to prepare the release, not that approval.

At the end give the Version number, the address of the GitHub Release, the line from the deployment log and the return steps the deployment printed.
