# Coding standards

Judgement calls for review. Mechanical rules live in `composer check` (README: "Pre-commit checks"), not here.

## Language

Everything in the repo is in English: code, comments, docs, tests and script messages. Write every UI text in English in the code or template and add its Polish translation to `translations/*.pl.yaml` in the same change. Logs and command output are in English only.

## Comments

DRY for knowledge: a comment that narrates what the code already says (what a method does, what data it assembles, where a form posts, which HTTP status a branch returns) is a duplicate and will drift from the code. A comment answers *why*: a business rule, the reason behind a decision, an external constraint (Turbo, cron, Discord, law). When a line seems to need a *what* comment, rename or extract a method instead. A docblock tag's description stays only when it adds meaning the type cannot carry (a format, what `null` means); PHP CS Fixer removes tags the signature already expresses.
