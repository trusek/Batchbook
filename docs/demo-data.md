# Demo data

The application with demo data on a free port, in a separate Compose project `<directory>-demo` (e.g. `wino2-demo`, separate for each working copy) with a disposable volume (the dev database stays untouched). Run it from PowerShell:

```sh
powershell -ExecutionPolicy Bypass -File bin\demo.ps1            # start, prints the address at the end
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Port 8090 # fixed port
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down      # stop and remove the volume
```

The data is created by `php bin/console app:seed-demo` (only in `dev` and `test`): 30 batches, one with more than 50 entries, edge cases, plus a deleted batch and deleted entries. Dates are counted from the current moment. It refuses to run on a non-empty database; `--force` removes all batches and entries before filling it. An agent starts the demo with the `.claude/skills/run-app` skill.
