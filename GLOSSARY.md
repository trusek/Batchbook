# Batch journal

A home journal of wine and beer making: what was started, when and with what, and what happened to it later.

## Terms

**Batch** (Polish UI: *nastaw*):
One lot of a drink in production, from the day it is started to the end. It has a name, a type, an optional start date and a description.
_Avoid_: lot, brew, run

**Batch type** (code: `BatchType`; Polish UI: *typ*):
The kind of drink in the batch: wine or beer. Mead, cider and the like are recorded as wine.
_Avoid_: category, kind

**Entry** (Polish UI: *wpis*):
A dated note belonging to a batch, in one of the statuses: **planned**, **done** or **cancelled**. An entry added with today's or an earlier date is done straight away; one with a later date is a **Plan**.
"Today" is always the calendar day in Poland, no matter where the Owner, the Guest or the server is.
_Avoid_: note, log, future entry

**Plan** (Polish UI: *plan*):
An **Entry** in the planned status: something the Owner intends to do on a given day. It stops being a plan only when the Owner marks it as done (its date then changes to the day of marking) or cancelled; the mere passage of time changes nothing.
_Avoid_: step, task, todo

**Overdue Plan** (Polish UI: *zaległy*):
A **Plan** whose date has already passed and which has been neither done nor cancelled.
_Avoid_: expired, late

**Journal** (Polish UI: *dziennik*):
All entries of a batch in chronological order, including the cancelled ones.
_Avoid_: history, timeline

**Reminder** (Polish UI: *przypomnienie*):
A morning Discord message listing the **Plans** whose day is 3 calendar days or 1 calendar day away, and all **Overdue Plans**. At most one a day; when there are no such plans, it is not created. It changes nothing in the entries by itself, but the Owner can use it to mark a **Plan** as done or cancelled.
_Avoid_: notification, alert, notice

**Service Health** (Polish UI: *stan usług*):
The result of checking the services the application depends on: database backups, feedback (the GitHub token), Discord and login (the password hash and the Owner's **Security Key**). Each service either works or does not, with a description of what to fix. Only the Owner sees it: as a dot in the sidebar, a message on the dashboard (when not everything works) and the Service Health page; problems are also reported on Discord once a day.
_Avoid_: health check, monitoring (in the UI)

**Version** (Polish UI: *wersja*):
The release number of the application (e.g. 1.0), given by a tag at release; deploying again does not change it. Only the Owner sees it, on the Service Health page.
_Avoid_: release, build

**Owner** (Polish UI: *Właściciel*):
The person who keeps the journal, the only one allowed to write. After logging in with a password or a **Security Key** they create, edit and delete batches and entries, report feedback and see Service Health. On Discord they are recognised by their account and can only mark **Plans** from a **Reminder** as done or cancelled.
_Avoid_: admin, administrator, user, account

**Security Key** (Polish UI: *Klucz*):
A physical USB device (e.g. a YubiKey) with which the Owner logs in by touching it instead of typing the password. The password and the Security Key work independently: either one is enough to log in.
_Avoid_: U2F, passkey, token, second factor

**Guest** (Polish: *Gość*):
Anyone who views the journal without logging in. They see batches and their entries but change nothing.
_Avoid_: anonymous, unauthenticated user
