CREATE TABLE IF NOT EXISTS teacher_research_document_recipients (
  document_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (document_id, learner_user_id),
  KEY idx_teacher_research_document_recipient_learner (learner_user_id, document_id),
  CONSTRAINT fk_teacher_research_document_recipients_document
    FOREIGN KEY (document_id) REFERENCES teacher_research_documents(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_research_document_recipients_learner
    FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Individual learner sharing for teacher resources is ready.' AS migration_result;
