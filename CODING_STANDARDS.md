# Coding standards

Judgement calls for review. Mechanical rules live in `composer check` (README: „Sprawdzenia przed commitem”), not here.

## Comments

DRY for knowledge: a comment that narrates what the code already says (what a method does, what data it assembles, where a form posts, which HTTP status a branch returns) is a duplicate and will drift from the code. A comment answers *why*: a business rule, the reason behind a decision, an external constraint (Turbo, cron, Discord, law). When a line seems to need a *what* comment, rename or extract a method instead. A docblock tag's description stays only when it adds meaning the type cannot carry (a format, what `null` means); PHP CS Fixer removes tags the signature already expresses.
