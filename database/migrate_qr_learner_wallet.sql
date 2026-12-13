-- Store active learner QR tokens encrypted so the owner can view/print them from the learner dashboard.
-- Apply after migrate_qr_attendance.sql. Existing credentials stay valid but need teacher reissue to populate ciphertext.

SET @has_qr_credential_ciphertext = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'learner_qr_credentials' AND column_name = 'credential_ciphertext'
);
SET @sql_qr_credential_ciphertext = IF(
  @has_qr_credential_ciphertext = 0,
  'ALTER TABLE learner_qr_credentials ADD COLUMN credential_ciphertext VARBINARY(256) NULL AFTER credential_hash',
  'SELECT 1'
);
PREPARE stmt_qr_credential_ciphertext FROM @sql_qr_credential_ciphertext;
EXECUTE stmt_qr_credential_ciphertext;
DEALLOCATE PREPARE stmt_qr_credential_ciphertext;

SELECT 'Learner QR wallet storage is ready.' AS migration_result;
