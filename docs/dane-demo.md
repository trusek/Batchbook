# Dane demo

Aplikacja z danymi demo na wolnym porcie, w osobnym projekcie Compose `<katalog>-demo` (np. `wino2-demo`, osobny dla każdej kopii roboczej) z wyrzucalnym wolumenem (baza dev zostaje nietknięta). Uruchamiaj z PowerShella:

```sh
powershell -ExecutionPolicy Bypass -File bin\demo.ps1            # start, na końcu wypisuje adres
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Port 8090 # stały port
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down      # zatrzymanie i usunięcie wolumenu
```

Dane tworzy `php bin/console app:seed-demo` (tylko w `dev` i `test`): 30 nastawów, jeden z ponad 50 wpisami, przypadki brzegowe oraz usunięty nastaw i usunięte wpisy. Daty liczy od bieżącej chwili. Na niepustej bazie odmawia; `--force` usuwa wszystkie nastawy i wpisy przed wypełnieniem. Agent uruchamia demo skillem `.claude/skills/run-app`.
