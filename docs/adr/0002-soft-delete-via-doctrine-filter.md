# A global Doctrine filter takes care of soft delete

Deleted batches and entries stay in the database with a `deletedAt` mark. They are skipped by the SQL filter `soft_delete` (`src/Doctrine/SoftDeleteFilter.php`), enabled by default for every Doctrine query: DQL, `findBy`/`findOneBy`, `count`, loading relations. An entry of a deleted batch has no mark of its own, so the entry condition also checks the batch.

We rejected manual `deletedAt IS NULL` conditions in the repositories, which the application used until #12. Every new query had to remember them, and a review had already caught one omission (`findLastEntryDates` counted entries of deleted batches).

## Consequences

- `find()` bypasses the filter: an entity already in the identity map is returned without a query, even when it is deleted. Lookup by id goes through `findOneBy(['id' => …])`. The PHPStan rule `tools/PHPStan/NoFindRule.php` reports `find()` on repositories and the entity manager.
- A view that is meant to show deleted records (e.g. a trash or restoring) disables the filter explicitly: `$em->getFilters()->disable('soft_delete')`.
- The filter has no access to the `Batch` metadata, so the name of the batches table is hard-coded in it. Renaming the table requires changing the filter.
