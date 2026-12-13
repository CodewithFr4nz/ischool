-- Deprecated recovery filename. Do not use the old non-idempotent ALTER TABLE script.
-- Re-run migrate_teacher_attendance_workflow.sql instead; it now checks the existing
-- attendance columns, keys, and constraints before applying missing changes.
SELECT 'Use migrate_teacher_attendance_workflow.sql for attendance migration or recovery.' AS migration_note;
