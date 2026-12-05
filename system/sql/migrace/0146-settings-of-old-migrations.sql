-- 4.0 (SCHEMA-3): settings rows only the data migrations of 3.x and their resumable runs used. 4.0 runs only on a database
-- whose 3.x data migrations have all finished (Migration::baselineProblem, read before any migration), so nothing reads
-- them any more: the state of the import recheck (0074), of the move of job applications (0120) and of the sealing of the
-- private files from before 3.46 (0134), the continuation list of resumable data migrations, and the time of the update
-- probe they waited for. A missing row reads as empty, so the statements can run again.
DELETE FROM ka_nastaveni WHERE promenna IN ('imported_recheck', 'applications_move_until', 'applications_move_deferred', 'applications_probe_seen',
    'private_files_probe_seen', 'private_files_unsealed', 'data_migrations_unfinished', 'update_probe_at');
-- The scheduler's row of the job import_recheck (Core\ImportRecheck, gone with 0074 in 4.0) goes with them.
DELETE FROM ka_jobs WHERE name = 'import_recheck';
