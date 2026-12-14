-- iSchool hosted demo migrations. Run after database/ischool_portal.sql.
-- This bundle targets the hosted ischool_portal database and does not include local data.
USE ischool_portal;

-- ===== Begin migrate_matatag_kinder_curriculum.sql =====
-- Structured curriculum data extracted from the user-provided MATATAG Kindergarten CG (August 2023).
-- The guide groups learning competencies by theme. It does not assign competencies to quarters or weeks.
-- Quarter/week values are stored only when a teacher associates a competency with a lesson plan.

CREATE TABLE IF NOT EXISTS curriculum_guides (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  guide_key VARCHAR(120) NOT NULL,
  title VARCHAR(220) NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  version_label VARCHAR(80) NOT NULL,
  source_filename VARCHAR(255) NOT NULL,
  source_sha256 CHAR(64) NULL,
  source_pages SMALLINT UNSIGNED NOT NULL,
  source_note TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_guide_key (guide_key),
  KEY idx_curriculum_guide_active (grade_level, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_themes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  guide_id BIGINT UNSIGNED NOT NULL,
  theme_no TINYINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  content_standard TEXT NOT NULL,
  performance_standard TEXT NOT NULL,
  source_page_start SMALLINT UNSIGNED NOT NULL,
  source_page_end SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_theme_number (guide_id, theme_no),
  CONSTRAINT fk_curriculum_themes_guide FOREIGN KEY (guide_id) REFERENCES curriculum_guides(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_competencies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  guide_id BIGINT UNSIGNED NOT NULL,
  theme_id BIGINT UNSIGNED NOT NULL,
  competency_no SMALLINT UNSIGNED NOT NULL,
  competency_text TEXT NOT NULL,
  source_page SMALLINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_competency_number (guide_id, competency_no),
  KEY idx_curriculum_competency_theme (theme_id, competency_no),
  CONSTRAINT fk_curriculum_competencies_guide FOREIGN KEY (guide_id) REFERENCES curriculum_guides(id) ON DELETE CASCADE,
  CONSTRAINT fk_curriculum_competencies_theme FOREIGN KEY (theme_id) REFERENCES curriculum_themes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_subthemes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  guide_id BIGINT UNSIGNED NOT NULL,
  theme_id BIGINT UNSIGNED NOT NULL,
  subtheme_no SMALLINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  suggested_contents_json LONGTEXT NOT NULL,
  source_page SMALLINT UNSIGNED NOT NULL,
  is_across_quarters TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_subtheme_number (theme_id, subtheme_no),
  CONSTRAINT fk_curriculum_subthemes_guide FOREIGN KEY (guide_id) REFERENCES curriculum_guides(id) ON DELETE CASCADE,
  CONSTRAINT fk_curriculum_subthemes_theme FOREIGN KEY (theme_id) REFERENCES curriculum_themes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_theme_area_counts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  theme_id BIGINT UNSIGNED NOT NULL,
  learning_area VARCHAR(100) NOT NULL,
  competency_count SMALLINT UNSIGNED NOT NULL,
  source_page SMALLINT UNSIGNED NOT NULL DEFAULT 24,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_theme_area (theme_id, learning_area),
  CONSTRAINT fk_curriculum_area_counts_theme FOREIGN KEY (theme_id) REFERENCES curriculum_themes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lesson_plan_curriculum_targets (
  lesson_plan_id BIGINT UNSIGNED NOT NULL,
  competency_id BIGINT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  quarter_no TINYINT UNSIGNED NOT NULL,
  week_no TINYINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (lesson_plan_id, competency_id),
  KEY idx_lesson_curriculum_period (school_year, quarter_no, week_no),
  KEY idx_lesson_curriculum_competency (competency_id),
  CONSTRAINT fk_lesson_curriculum_lesson FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_lesson_curriculum_competency FOREIGN KEY (competency_id) REFERENCES curriculum_competencies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO curriculum_guides
  (guide_key, title, grade_level, version_label, source_filename, source_sha256, source_pages, source_note, is_active)
VALUES
  ('matatag-k-to-10-kindergarten-aug-2023', 'MATATAG K to 10 Curriculum: Kindergarten', 'Kindergarten', 'August 2023', 'FINAL MATATAG Kindergarten CG.PDF', 'c357055be32435180c0af2536b18601e4602ac6ecc743fb24d881b7b633e1155', 37,
   'Structured from the Kindergarten Curriculum Guide and suggested contents on pages 18-32. The guide numbers 46 competencies under four themes and lists suggested contents taught within a school year, including content taught across quarters. It does not prescribe quarter/week assignments; those are school pacing choices.', 1)
ON DUPLICATE KEY UPDATE
  id = LAST_INSERT_ID(id), title = VALUES(title), grade_level = VALUES(grade_level),
  version_label = VALUES(version_label), source_filename = VALUES(source_filename),
  source_sha256 = VALUES(source_sha256), source_pages = VALUES(source_pages),
  source_note = VALUES(source_note), is_active = VALUES(is_active);

SET @matatag_kinder_guide_id = LAST_INSERT_ID();

INSERT INTO curriculum_themes
  (guide_id, theme_no, title, content_standard, performance_standard, source_page_start, source_page_end)
VALUES
  (@matatag_kinder_guide_id, 1, 'Knowing Who We Are and Our Families',
   'The learners demonstrate understanding of attitude, emotions, similarities and differences of oneself and others including the concept of family, and of importance of physical health, safety, and appropriate movement concepts.',
   'The learners manage emotions, make decisions, recognize similarities and differences of people, and express oneself based on personal experiences; participate actively in various physical activities; use hands in creating models; perform coordinated body movements; and take care of one’s physical health and safety.', 18, 19),
  (@matatag_kinder_guide_id, 2, 'Exploring Our Community',
   'The learners understand the value of discipline, honesty, respect, friendship, and care and concern.',
   'The learners demonstrate proper discipline, honesty, respect, friendship, and care towards other people.', 20, 21),
  (@matatag_kinder_guide_id, 3, 'Appreciating Our Country',
   'The learners demonstrate understanding of one’s identity, rights, and responsibilities as a Filipino citizen.',
   'The learners show appreciation for one’s culture; understand one’s right as a Filipino citizen; and demonstrate a sense of responsibility as a Filipino citizen.', 22, 22),
  (@matatag_kinder_guide_id, 4, 'Caring for Our World',
   'The learners appreciate the beauty of the environment through creative expressions.',
   'The learners express thoughts, feelings, attitudes, and imagination through creative expressions.', 23, 23)
ON DUPLICATE KEY UPDATE
  title = VALUES(title), content_standard = VALUES(content_standard),
  performance_standard = VALUES(performance_standard), source_page_start = VALUES(source_page_start),
  source_page_end = VALUES(source_page_end);

INSERT INTO curriculum_competencies (guide_id, theme_id, competency_no, competency_text, source_page)
SELECT @matatag_kinder_guide_id, t.id, v.competency_no, v.competency_text, v.source_page
FROM (
  SELECT 1 theme_no, 1 competency_no, 'Recognize oneself as a member of a family.' competency_text, 18 source_page UNION ALL
  SELECT 1, 2, 'Express oneself through music, arts, and movement.', 18 UNION ALL
  SELECT 1, 3, 'Demonstrate ability to respond appropriately in different situations and events.', 18 UNION ALL
  SELECT 1, 4, 'Demonstrate locomotor and non-locomotor movements.', 18 UNION ALL
  SELECT 1, 5, 'Recognize one’s rights as a child.', 18 UNION ALL
  SELECT 1, 6, 'Create artworks using local and available materials.', 18 UNION ALL
  SELECT 1, 7, 'Identify one’s given name, friends’ names, their family members, and common things they use that are found at home.', 19 UNION ALL
  SELECT 1, 8, 'Produce the sound of the letter it stands for.', 19 UNION ALL
  SELECT 1, 9, 'Write the letters of the alphabet in uppercase and lowercase form.', 19 UNION ALL
  SELECT 1, 10, 'Narrate one’s personal experiences.', 19 UNION ALL
  SELECT 1, 11, 'Use polite greetings and courteous expressions in appropriate situations.', 19 UNION ALL
  SELECT 1, 12, 'Identify the body parts and their functions.', 19 UNION ALL
  SELECT 1, 13, 'Describe objects based on attributes (shapes, sizes, uses, etc.) using senses and body parts.', 19 UNION ALL
  SELECT 1, 14, 'Practice ways of caring for and protecting one’s body.', 19 UNION ALL
  SELECT 1, 15, 'Use communication tools properly and technology appropriately.', 19 UNION ALL
  SELECT 1, 16, 'Match numerals to a set of concrete objects around me.', 19 UNION ALL
  SELECT 1, 17, 'Compare quantities using one-to-one correspondence to determine which has more, less, or equal.', 19 UNION ALL
  SELECT 1, 18, 'Use non-standard measuring tools.', 19 UNION ALL
  SELECT 1, 19, 'Demonstrate respectful attitude towards oneself, parents, and other members of the family.', 19 UNION ALL
  SELECT 1, 20, 'Recognize the importance of having a positive attitude in dealing with different circumstances.', 19 UNION ALL
  SELECT 2, 21, 'Follow rules and regulations in going to different places.', 20 UNION ALL
  SELECT 2, 22, 'Demonstrate proper ways of caring for and protecting one’s community.', 20 UNION ALL
  SELECT 2, 23, 'Recognize that sounding off letters form words.', 20 UNION ALL
  SELECT 2, 24, 'Identify familiar sounds in the environment.', 20 UNION ALL
  SELECT 2, 25, 'Describe the different places and persons belonging in one’s community.', 20 UNION ALL
  SELECT 2, 26, 'Give the correct sequence of events in a local text listened to.', 20 UNION ALL
  SELECT 2, 27, 'Tell the names of the days in a week and months in a year.', 20 UNION ALL
  SELECT 2, 28, 'Recognize different modes of transportation on land, water, and air used in the community.', 20 UNION ALL
  SELECT 2, 29, 'Classify common objects in the environment according to colors and shapes.', 20 UNION ALL
  SELECT 2, 30, 'Create own patterns using local concrete objects.', 20 UNION ALL
  SELECT 2, 31, 'Identify the positions (in, on, over, under, top, and bottom) and directions (left and right, front and back) of objects in one’s environment.', 21 UNION ALL
  SELECT 2, 32, 'Demonstrate proper behavior in various situations and places in the community.', 21 UNION ALL
  SELECT 3, 33, 'Show appreciation of one’s culture and traditions.', 22 UNION ALL
  SELECT 3, 34, 'Participate in dialogues or conversations about familiar events.', 22 UNION ALL
  SELECT 3, 35, 'Identify solutions to a problem based on a local text listened to.', 22 UNION ALL
  SELECT 3, 36, 'Appreciate the natural and physical environment in the country.', 22 UNION ALL
  SELECT 3, 37, 'Apply basic mathematical operations (formal and non-formal applications) using locally available materials.', 22 UNION ALL
  SELECT 3, 38, 'Recognize Philippine coins and bills and their importance.', 22 UNION ALL
  SELECT 3, 39, 'Show respect and concern for our country.', 22 UNION ALL
  SELECT 4, 40, 'Show ways of caring for and protecting our environment.', 23 UNION ALL
  SELECT 4, 41, 'Predict outcomes based on any given situation.', 23 UNION ALL
  SELECT 4, 42, 'Observe the changes in the weather daily (temperature, time, etc.).', 23 UNION ALL
  SELECT 4, 43, 'Classify objects based on observable properties.', 23 UNION ALL
  SELECT 4, 44, 'Demonstrate preparedness during emergencies and disasters.', 23 UNION ALL
  SELECT 4, 45, 'Create visual representations of simple concepts (pictographs, pictures, illustrations, etc.).', 23 UNION ALL
  SELECT 4, 46, 'Demonstrate awareness of uniqueness including but not limited to language, gender, color, culture (dress, habits, beliefs and faith, etc.), status in life, and ability.', 23
) AS v
JOIN curriculum_themes t ON t.guide_id = @matatag_kinder_guide_id AND t.theme_no = v.theme_no
ON DUPLICATE KEY UPDATE
  theme_id = VALUES(theme_id), competency_text = VALUES(competency_text), source_page = VALUES(source_page);

INSERT INTO curriculum_subthemes
  (guide_id, theme_id, subtheme_no, title, suggested_contents_json, source_page, is_across_quarters)
SELECT @matatag_kinder_guide_id, t.id, v.subtheme_no, v.title, v.suggested_contents_json, v.source_page, v.is_across_quarters
FROM (
  SELECT 1 theme_no, 1 subtheme_no, 'We are unique.' title, '["Basic information about oneself (likes and dislikes, favorite things, etc.)"]' suggested_contents_json, 25 source_page, 0 is_across_quarters UNION ALL
  SELECT 1, 2, 'We have feelings.', '["Basic emotions (sad, happy, surprised, etc.)"]', 25, 0 UNION ALL
  SELECT 1, 3, 'We have different body parts and senses.', '["Body parts and their functions", "Senses and their functions"]', 25, 0 UNION ALL
  SELECT 1, 4, 'We can do many things with our body.', '["Non-standard measurement using body parts"]', 25, 0 UNION ALL
  SELECT 1, 5, 'We belong to a family.', '["Uniqueness of one’s family", "The members of one’s family", "The roles of each family member"]', 25, 0 UNION ALL
  SELECT 1, 6, 'We have basic needs.', '["Needs: food, shelter, clothing", "Go, grow, and glow foods"]', 25, 0 UNION ALL
  SELECT 1, 7, 'We celebrate special occasions.', '["Celebrations (birthdays, monthly events, holidays, etc.)", "Sequencing of events and following directions"]', 25, 0 UNION ALL
  SELECT 1, 8, 'We are healthy and safe.', '["Parts of the house", "Common things found at home", "Safety measures at home"]', 25, 0 UNION ALL
  SELECT 1, 0, 'Content taught across quarters', '["Alphabet (letter names and letter sounds)", "Numbers (number names, quantities, and symbols)", "Communication tools and technology", "Locomotor and non-locomotor movements", "Music (singing songs and reciting nursery rhymes)", "Arts (fine motor activities)", "Rights and responsibilities", "Personal experiences", "Polite greetings and courteous expressions", "One-to-one correspondence", "Independence and agency (self-regulation)"]', 26, 1 UNION ALL
  SELECT 2, 1, 'We belong to a class.', '["My teacher, my classmates, and I", "Classroom rules", "Things I do and celebrate in school (Family Day, Buwan ng Wika, United Nations, etc.)", "Non-standard measurement using common objects"]', 27, 0 UNION ALL
  SELECT 2, 2, 'We love our school.', '["Places in my school", "People in my school", "Familiar sounds in school"]', 27, 0 UNION ALL
  SELECT 2, 3, 'We belong to a community.', '["Places in the community", "Community helpers", "Roles and responsibilities of the community helpers", "Patterns I see around me", "Caring for and protecting one’s community"]', 27, 0 UNION ALL
  SELECT 2, 4, 'We go to different places.', '["Directions and positions", "Modes of transportation (land, water, and air)"]', 27, 0 UNION ALL
  SELECT 2, 0, 'Content taught across quarters', '["Alphabet (letter names, letter sounds, and blending)", "Numbers (number names, quantities, and symbols)", "Communication tools and technology", "Locomotor and non-locomotor movements", "Music (singing songs and reciting nursery rhymes)", "Arts (fine motor activities)", "Rights and responsibilities", "Personal experiences", "Polite greetings and courteous expressions", "One-to-one correspondence", "Independence and agency (self-regulation)"]', 27, 1 UNION ALL
  SELECT 3, 1, 'We are Filipino children.', '["Identity (culture and traditions)", "Rights and responsibilities", "Respect and concern for our country", "Philippine coins and bills"]', 29, 0 UNION ALL
  SELECT 3, 2, 'We can see plants everywhere.', '["Common plants", "Parts of a plant", "Classification of common plants", "Uses of plants", "Caring for plants", "Grouping and ungrouping of sets"]', 29, 0 UNION ALL
  SELECT 3, 3, 'We know animals around us.', '["Common animals", "Parts of an animal", "Classification of common animals", "Habitats", "Animals and their young", "How animals help us", "Caring for animals"]', 29, 0 UNION ALL
  SELECT 3, 0, 'Content taught across quarters', '["Alphabet (letter names, letter sounds, and blending)", "Numbers (number names, quantities, and symbols)", "Communication tools and technology", "Locomotor and non-locomotor movements", "Music (singing songs and reciting nursery rhymes)", "Arts (fine motor activities)", "Rights and responsibilities", "Personal experiences", "Polite greetings and courteous expressions", "One-to-one correspondence", "Independence and agency (self-regulation)", "Match numerals to a set of concrete objects around me", "Recognize the importance of having a positive attitude in dealing with different circumstances", "Show appreciation of one’s culture and traditions", "Participate in dialogues or conversations about familiar events", "Basic mathematical operations: putting together, taking away, and mathematical estimations (more, less, greater than, less than)"]', 30, 1 UNION ALL
  SELECT 4, 1, 'We live in a beautiful world.', '["Weather", "Telling time", "Properties of objects", "Visual representations: pictographs, pictures, and illustrations"]', 31, 0 UNION ALL
  SELECT 4, 2, 'We are citizens of the world.', '["Accepting uniqueness"]', 31, 0 UNION ALL
  SELECT 4, 3, 'We care for our world.', '["Preparedness in disasters and emergencies", "Predicting outcomes in a text (cause and effect)"]', 31, 0 UNION ALL
  SELECT 4, 0, 'Content taught across quarters', '["Alphabet (letter names, letter sounds, and blending)", "Numbers (number names, quantities, and symbols)", "Communication tools and technology", "Locomotor and non-locomotor movements", "Music (singing songs and reciting nursery rhymes)", "Arts (fine motor activities)", "Rights and responsibilities", "Personal experiences", "Polite greetings and courteous expressions", "One-to-one correspondence", "Independence and agency (self-regulation)", "Match numerals to a set of concrete objects around me", "Recognize the importance of having a positive attitude in dealing with different circumstances", "Show appreciation of one’s culture and traditions", "Participate in dialogues or conversations about familiar events", "Basic mathematical operations: putting together, taking away, and mathematical estimations (more, less, greater than, less than)"]', 31, 1
) AS v
JOIN curriculum_themes t ON t.guide_id = @matatag_kinder_guide_id AND t.theme_no = v.theme_no
ON DUPLICATE KEY UPDATE
  title = VALUES(title), suggested_contents_json = VALUES(suggested_contents_json),
  source_page = VALUES(source_page), is_across_quarters = VALUES(is_across_quarters);

INSERT INTO curriculum_theme_area_counts (theme_id, learning_area, competency_count, source_page)
SELECT t.id, v.learning_area, v.competency_count, 24
FROM (
  SELECT 1 theme_no, 'Makabansa' learning_area, 6 competency_count UNION ALL
  SELECT 1, 'Languages', 5 UNION ALL SELECT 1, 'Physical and Natural Environment', 4 UNION ALL SELECT 1, 'Mathematics', 3 UNION ALL SELECT 1, 'Good Manners and Right Conduct', 2 UNION ALL
  SELECT 2, 'Makabansa', 2 UNION ALL SELECT 2, 'Languages', 5 UNION ALL SELECT 2, 'Physical and Natural Environment', 1 UNION ALL SELECT 2, 'Mathematics', 3 UNION ALL SELECT 2, 'Good Manners and Right Conduct', 1 UNION ALL
  SELECT 3, 'Makabansa', 1 UNION ALL SELECT 3, 'Languages', 2 UNION ALL SELECT 3, 'Physical and Natural Environment', 1 UNION ALL SELECT 3, 'Mathematics', 2 UNION ALL SELECT 3, 'Good Manners and Right Conduct', 1 UNION ALL
  SELECT 4, 'Makabansa', 1 UNION ALL SELECT 4, 'Languages', 1 UNION ALL SELECT 4, 'Physical and Natural Environment', 3 UNION ALL SELECT 4, 'Mathematics', 1 UNION ALL SELECT 4, 'Good Manners and Right Conduct', 1
) AS v
JOIN curriculum_themes t ON t.guide_id = @matatag_kinder_guide_id AND t.theme_no = v.theme_no
ON DUPLICATE KEY UPDATE competency_count = VALUES(competency_count), source_page = VALUES(source_page);


-- ===== End migrate_matatag_kinder_curriculum.sql =====

-- ===== Begin migrate_teacher_subject_scorebook.sql =====
-- Add teacher-managed subjects, score types, score activities, and score records.
-- Run this in phpMyAdmin against ischool_portal for an existing installation.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_subjects (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_subject_name (teacher_id, subject_name),
  CONSTRAINT fk_teacher_subjects_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_subject_sections (
  subject_id BIGINT UNSIGNED NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  PRIMARY KEY (subject_id, grade_level, section_name),
  CONSTRAINT fk_subject_sections_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS teacher_score_types (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  type_name VARCHAR(80) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_score_type_name (subject_id, type_name),
  KEY idx_teacher_score_types_teacher (teacher_id),
  CONSTRAINT fk_teacher_score_types_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_types_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_score_type_sections (
  score_type_id BIGINT UNSIGNED NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  PRIMARY KEY (score_type_id, grade_level, section_name),
  CONSTRAINT fk_score_type_sections_type FOREIGN KEY (score_type_id) REFERENCES teacher_score_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS teacher_score_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  score_type_id BIGINT UNSIGNED NOT NULL,
  quarter_number TINYINT UNSIGNED NULL,
  title VARCHAR(180) NOT NULL,
  total_points DECIMAL(8,2) NOT NULL,
  activity_date DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_score_item_quarter (subject_id, score_type_id, quarter_number, title),
  KEY idx_teacher_score_items_teacher (teacher_id, created_at),
  CONSTRAINT fk_teacher_score_items_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_items_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_items_type FOREIGN KEY (score_type_id) REFERENCES teacher_score_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_score_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  score_item_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  score DECIMAL(8,2) NOT NULL,
  remarks VARCHAR(500) NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_score_item_learner (score_item_id, learner_user_id),
  KEY idx_teacher_score_records_learner (learner_user_id),
  CONSTRAINT fk_teacher_score_records_item FOREIGN KEY (score_item_id) REFERENCES teacher_score_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_records_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_records_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Preserve subjects already used in lesson plans and give each the standard types.
INSERT IGNORE INTO teacher_subjects (teacher_id, subject_name)
SELECT DISTINCT teacher_id, TRIM(subject)
FROM lesson_plans
WHERE TRIM(subject) <> '';

INSERT IGNORE INTO teacher_score_types (teacher_id, subject_id, type_name)
SELECT subjects.teacher_id, subjects.id, defaults.type_name
FROM teacher_subjects subjects
CROSS JOIN (
  SELECT 'Quiz' AS type_name
  UNION ALL SELECT 'Midterm Exam'
  UNION ALL SELECT 'Final Exam'
  UNION ALL SELECT 'Oral Presentation'
) AS defaults;

SELECT 'Teacher subject scorebook is ready.' AS migration_result;

-- ===== End migrate_teacher_subject_scorebook.sql =====

-- ===== Begin migrate_teacher_score_quarters.sql =====
-- Add quarter labels to subject score activities and seed K-12 assessment types.
-- Run this in phpMyAdmin against ischool_portal after the subject scorebook migration.
USE ischool_portal;

SET @teacher_score_quarter_sql = IF(
  (SELECT COUNT(*)
   FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'teacher_score_items'
     AND COLUMN_NAME = 'quarter_number') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN quarter_number TINYINT UNSIGNED NULL AFTER score_type_id',
  'SELECT 1'
);
PREPARE teacher_score_quarter_statement FROM @teacher_score_quarter_sql;
EXECUTE teacher_score_quarter_statement;
DEALLOCATE PREPARE teacher_score_quarter_statement;

SET @teacher_score_quarter_index_sql = IF(
  (SELECT COUNT(*)
   FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'teacher_score_items'
     AND INDEX_NAME = 'uq_teacher_score_item_quarter') = 0,
  IF(
    (SELECT COUNT(*)
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'teacher_score_items'
       AND INDEX_NAME = 'uq_teacher_score_item') > 0,
    'ALTER TABLE teacher_score_items DROP INDEX uq_teacher_score_item, ADD UNIQUE KEY uq_teacher_score_item_quarter (subject_id, score_type_id, quarter_number, title)',
    'ALTER TABLE teacher_score_items ADD UNIQUE KEY uq_teacher_score_item_quarter (subject_id, score_type_id, quarter_number, title)'
  ),
  'SELECT 1'
);
PREPARE teacher_score_quarter_index_statement FROM @teacher_score_quarter_index_sql;
EXECUTE teacher_score_quarter_index_statement;
DEALLOCATE PREPARE teacher_score_quarter_index_statement;

-- Keep old Exam/Other categories so previously entered activities and scores remain intact.
-- New activities should use the quarter-specific K-12 assessment types below.
INSERT IGNORE INTO teacher_score_types (teacher_id, subject_id, type_name)
SELECT subjects.teacher_id, subjects.id, defaults.type_name
FROM teacher_subjects subjects
CROSS JOIN (
  SELECT 'Quiz' AS type_name
  UNION ALL SELECT 'Midterm Exam'
  UNION ALL SELECT 'Final Exam'
  UNION ALL SELECT 'Oral Presentation'
) AS defaults;

SELECT 'K-12 score quarters are ready.' AS migration_result;

-- ===== End migrate_teacher_score_quarters.sql =====

-- ===== Begin migrate_teacher_class_record.sql =====
-- Adds term-based class-record metadata without changing legacy quarter data.
-- Run in phpMyAdmin against ischool_portal after migrate_teacher_subject_scorebook.sql
-- and migrate_teacher_score_quarters.sql. Safe to rerun; existing quarter rows are preserved.
USE ischool_portal;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_score_items' AND COLUMN_NAME = 'term_number') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN term_number TINYINT UNSIGNED NULL AFTER quarter_number',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_score_items' AND COLUMN_NAME = 'school_year') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN school_year VARCHAR(9) NULL AFTER term_number',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_score_items' AND COLUMN_NAME = 'grade_component') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN grade_component ENUM(''WW'',''PT'',''EX'') NULL AFTER school_year',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessments' AND COLUMN_NAME = 'term_number') = 0,
  'ALTER TABLE assessments ADD COLUMN term_number TINYINT UNSIGNED NULL AFTER due_date',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessments' AND COLUMN_NAME = 'school_year') = 0,
  'ALTER TABLE assessments ADD COLUMN school_year VARCHAR(9) NULL AFTER term_number',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessments' AND COLUMN_NAME = 'grade_component') = 0,
  'ALTER TABLE assessments ADD COLUMN grade_component ENUM(''WW'',''PT'',''EX'') NULL AFTER school_year',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

CREATE TABLE IF NOT EXISTS teacher_class_record_weights (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  profile_key VARCHAR(40) NOT NULL,
  written_work_weight DECIMAL(5,2) NOT NULL,
  performance_task_weight DECIMAL(5,2) NOT NULL,
  examination_weight DECIMAL(5,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_class_record_weight (teacher_id, school_year, grade_level, subject_id),
  KEY idx_teacher_class_record_weight_subject (subject_id),
  CONSTRAINT fk_class_record_weight_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_class_record_weight_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Term-based Class Record metadata is ready. Existing quarter values were preserved.' AS migration_result;

-- ===== End migrate_teacher_class_record.sql =====

-- ===== Begin migrate_teacher_attendance_workflow.sql =====
-- Session-based teacher attendance with manual review, history, and SMS delivery tracking.
-- Apply once to ischool_portal after migrate_teacher_subject_scorebook.sql.
-- Existing attendance rows are preserved as legacy date-only records (session_id remains NULL).
USE ischool_portal;

-- The subject-owner key may already exist in databases that received this
-- prerequisite in an earlier migration or a previous attendance setup attempt.
SET @has_teacher_subject_owner_key = (
  SELECT COUNT(*)
  FROM information_schema.statistics
  WHERE table_schema = DATABASE()
    AND table_name = 'teacher_subjects'
    AND index_name = 'uq_teacher_subject_id_owner'
);
SET @sql_teacher_subject_owner_key = IF(
  @has_teacher_subject_owner_key = 0,
  'ALTER TABLE teacher_subjects ADD UNIQUE KEY uq_teacher_subject_id_owner (id, teacher_id)',
  'SELECT 1'
);
PREPARE stmt_teacher_subject_owner_key FROM @sql_teacher_subject_owner_key;
EXECUTE stmt_teacher_subject_owner_key;
DEALLOCATE PREPARE stmt_teacher_subject_owner_key;

CREATE TABLE IF NOT EXISTS teacher_classes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_name VARCHAR(120) NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_class_name (teacher_id, class_name),
  UNIQUE KEY uq_teacher_class_id_owner (id, teacher_id),
  CONSTRAINT fk_teacher_classes_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_class_learners (
  class_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  enrolled_by BIGINT UNSIGNED NOT NULL,
  enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at DATETIME NULL,
  PRIMARY KEY (class_id, learner_user_id),
  KEY idx_class_learners_learner (learner_user_id, is_active),
  CONSTRAINT fk_class_learners_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_class_learners_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_class_learners_enroller FOREIGN KEY (enrolled_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_class_subjects (
  class_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id, subject_id),
  UNIQUE KEY uq_class_subject_teacher (class_id, subject_id, teacher_id),
  CONSTRAINT fk_class_subjects_class_owner FOREIGN KEY (class_id, teacher_id) REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_class_subjects_subject_owner FOREIGN KEY (subject_id, teacher_id) REFERENCES teacher_subjects(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_attendance_settings (
  teacher_id BIGINT UNSIGNED NOT NULL,
  late_after_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (teacher_id),
  CONSTRAINT fk_attendance_settings_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_attendance_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  session_name VARCHAR(100) NOT NULL,
  starts_at TIME NOT NULL,
  cutoff_at TIME NOT NULL,
  session_state ENUM('open','finalized') NOT NULL DEFAULT 'open',
  created_by BIGINT UNSIGNED NOT NULL,
  finalized_by BIGINT UNSIGNED NULL,
  finalized_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_attendance_session (teacher_id, class_id, subject_id, session_date, session_name),
  UNIQUE KEY uq_attendance_session_date (id, session_date),
  UNIQUE KEY uq_attendance_session_class (id, class_id),
  KEY idx_teacher_attendance_session_date (teacher_id, session_date, session_state),
  CONSTRAINT fk_attendance_sessions_class_subject FOREIGN KEY (class_id, subject_id, teacher_id) REFERENCES teacher_class_subjects(class_id, subject_id, teacher_id) ON DELETE RESTRICT,
  CONSTRAINT fk_attendance_sessions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_attendance_sessions_finalizer FOREIGN KEY (finalized_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Store the roster present when the session was scheduled so later class edits
-- cannot silently change the students whose attendance is being finalized.
CREATE TABLE IF NOT EXISTS teacher_attendance_session_learners (
  session_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  rostered_at DATETIME NOT NULL,
  PRIMARY KEY (session_id, learner_user_id),
  KEY idx_attendance_session_learners_learner (learner_user_id),
  CONSTRAINT fk_attendance_session_learners_session FOREIGN KEY (session_id) REFERENCES teacher_attendance_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_session_learners_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS learner_guardian_contacts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  guardian_name VARCHAR(120) NOT NULL,
  phone_e164 VARCHAR(20) NOT NULL,
  sms_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  consent_updated_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_guardian_contact_learner_phone (learner_user_id, phone_e164),
  KEY idx_guardian_contacts_learner (learner_user_id, is_active, sms_opt_in),
  CONSTRAINT fk_guardian_contacts_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_guardian_contacts_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Keep the existing attendance table and learner history, while allowing multiple
-- class sessions on one date. New sessions always provide a non-NULL session_id.
ALTER TABLE attendance
  DROP INDEX uq_attendance_learner_date,
  ADD COLUMN session_id BIGINT UNSIGNED NULL AFTER learner_user_id,
  ADD COLUMN recorded_at DATETIME NULL AFTER attendance_date,
  ADD COLUMN arrival_at DATETIME NULL AFTER recorded_at,
  ADD COLUMN source_system VARCHAR(80) NULL COMMENT 'Reserved for a future trusted attendance source; unused by manual attendance.',
  ADD COLUMN external_event_id VARCHAR(191) NULL COMMENT 'Optional future provider event ID for reconciliation; no integration is implemented.',
  ADD COLUMN external_event_at DATETIME NULL COMMENT 'Optional timestamp supplied by a future event source; manual records leave it NULL.',
  ADD UNIQUE KEY uq_attendance_session_learner (session_id, learner_user_id),
  ADD UNIQUE KEY uq_attendance_external_event (source_system, external_event_id),
  ADD KEY idx_attendance_session_status (session_id, status),
  -- Retain an index beginning with learner_user_id for the existing learner FK.
  ADD KEY idx_attendance_learner (learner_user_id),
  ADD CONSTRAINT fk_attendance_session_date FOREIGN KEY (session_id, attendance_date) REFERENCES teacher_attendance_sessions(id, session_date) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS attendance_audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attendance_id BIGINT UNSIGNED NOT NULL,
  previous_status VARCHAR(24) NULL,
  new_status ENUM('present','late','absent') NOT NULL,
  previous_arrival_at DATETIME NULL,
  new_arrival_at DATETIME NULL,
  reason VARCHAR(500) NOT NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_attendance_audit_record (attendance_id, changed_at),
  CONSTRAINT fk_attendance_audit_record FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_audit_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_sms_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attendance_id BIGINT UNSIGNED NOT NULL,
  guardian_contact_id BIGINT UNSIGNED NOT NULL,
  template_key VARCHAR(80) NOT NULL,
  recipient_phone VARCHAR(20) NOT NULL COMMENT 'Protected recipient snapshot used for this one finalization notification.',
  delivery_status ENUM('pending','accepted','delivered','failed','not_configured','cancelled') NOT NULL DEFAULT 'pending',
  provider_message_id VARCHAR(191) NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_attempt_at DATETIME NULL,
  accepted_at DATETIME NULL,
  delivered_at DATETIME NULL,
  error_detail VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attendance_guardian_template (attendance_id, guardian_contact_id, template_key),
  UNIQUE KEY uq_attendance_sms_provider_message (provider_message_id),
  KEY idx_attendance_sms_status (delivery_status, updated_at),
  CONSTRAINT fk_attendance_sms_record FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_sms_guardian FOREIGN KEY (guardian_contact_id) REFERENCES learner_guardian_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

SELECT 'Teacher attendance workflow schema is ready.' AS migration_result;

-- ===== End migrate_teacher_attendance_workflow.sql =====

-- ===== Begin migrate_teacher_sf1_classes.sql =====
-- Class-first SF1 roster setup and teacher school identity.
-- Apply once to ischool_portal after migrate_teacher_attendance_workflow.sql.
USE ischool_portal;

-- Existing teacher classes and class rosters are reused by attendance and learning tools.
SET @has_school_year = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'teacher_classes' AND column_name = 'school_year'
);
SET @sql_school_year = IF(@has_school_year = 0,
  'ALTER TABLE teacher_classes ADD COLUMN school_year VARCHAR(20) NULL DEFAULT NULL AFTER section_name',
  'SELECT 1'
);
PREPARE stmt_school_year FROM @sql_school_year;
EXECUTE stmt_school_year;
DEALLOCATE PREPARE stmt_school_year;

SET @has_track = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'teacher_classes' AND column_name = 'track'
);
SET @sql_track = IF(@has_track = 0,
  'ALTER TABLE teacher_classes ADD COLUMN track VARCHAR(100) NULL AFTER school_year',
  'SELECT 1'
);
PREPARE stmt_track FROM @sql_track;
EXECUTE stmt_track;
DEALLOCATE PREPARE stmt_track;

CREATE TABLE IF NOT EXISTS teacher_school_profiles (
  teacher_id BIGINT UNSIGNED NOT NULL,
  school_id VARCHAR(30) NULL,
  school_name VARCHAR(180) NOT NULL,
  district VARCHAR(120) NULL,
  division VARCHAR(120) NULL,
  region VARCHAR(120) NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (teacher_id),
  CONSTRAINT fk_teacher_school_profiles_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===== End migrate_teacher_sf1_classes.sql =====

-- ===== Begin migrate_teacher_announcements.sql =====
-- Class-scoped announcements from teachers to their active learners.
-- Apply once after migrate_teacher_attendance_workflow.sql and
-- migrate_teacher_sf1_classes.sql.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_announcements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  body TEXT NOT NULL,
  published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_announcements_class_published (class_id, published_at, id),
  CONSTRAINT fk_teacher_announcements_class_owner
    FOREIGN KEY (class_id, teacher_id) REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_announcement_recipients (
  announcement_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  delivered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (announcement_id, learner_user_id),
  KEY idx_teacher_announcement_recipient_unread (learner_user_id, read_at, announcement_id),
  CONSTRAINT fk_teacher_announcement_recipient_announcement
    FOREIGN KEY (announcement_id) REFERENCES teacher_announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_announcement_recipient_learner
    FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Teacher-to-learner announcements are ready.' AS migration_result;

-- ===== End migrate_teacher_announcements.sql =====

-- ===== Begin migrate_assessment_phase.sql =====
-- Add assessment phase support used by the TOS and assessment builder.
-- Run once against ischool_portal for an existing installation.
USE ischool_portal;

ALTER TABLE assessments
  ADD COLUMN IF NOT EXISTS assessment_phase VARCHAR(80) NOT NULL DEFAULT 'practice' AFTER assessment_type;

SELECT 'Assessment phase support is ready.' AS migration_result;

-- ===== End migrate_assessment_phase.sql =====

-- ===== Begin migrate_staff_announcements.sql =====
-- School head announcements delivered to active teachers and subject coordinators.
-- Import once into ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS school_head_announcements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  author_user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  body TEXT NOT NULL,
  published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_school_head_announcements_published (published_at, id),
  CONSTRAINT fk_school_head_announcements_author FOREIGN KEY (author_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_head_announcement_recipients (
  announcement_id BIGINT UNSIGNED NOT NULL,
  recipient_user_id BIGINT UNSIGNED NOT NULL,
  delivered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (announcement_id, recipient_user_id),
  KEY idx_school_head_announcement_recipient_unread (recipient_user_id, read_at, announcement_id),
  CONSTRAINT fk_school_head_announcement_recipients_announcement FOREIGN KEY (announcement_id) REFERENCES school_head_announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_school_head_announcement_recipients_user FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'School head announcements are ready.' AS migration_result;

-- ===== End migrate_staff_announcements.sql =====

-- ===== Begin migrate_staff_messaging.sql =====
-- Create private one-to-one messaging for staff and teacher roster learners.
-- Import once into ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS staff_message_threads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_one_id BIGINT UNSIGNED NOT NULL,
  user_two_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_message_pair (user_one_id, user_two_id),
  KEY idx_staff_message_threads_one_updated (user_one_id, updated_at),
  KEY idx_staff_message_threads_two_updated (user_two_id, updated_at),
  CONSTRAINT fk_staff_message_threads_user_one FOREIGN KEY (user_one_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_message_threads_user_two FOREIGN KEY (user_two_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  thread_id BIGINT UNSIGNED NOT NULL,
  sender_user_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_staff_messages_thread (thread_id, id),
  KEY idx_staff_messages_sender (sender_user_id),
  KEY idx_staff_messages_unread (thread_id, read_at, sender_user_id),
  CONSTRAINT fk_staff_messages_thread FOREIGN KEY (thread_id) REFERENCES staff_message_threads(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Staff messaging is ready.' AS migration_result;

-- ===== End migrate_staff_messaging.sql =====

-- ===== Begin migrate_app_sessions.sql =====
CREATE TABLE IF NOT EXISTS app_sessions (
    session_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    session_data MEDIUMBLOB NOT NULL,
    last_activity BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (session_id),
    KEY idx_app_sessions_last_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== End migrate_app_sessions.sql =====

-- ===== Begin migrate_staff_school_identity.sql =====
SET @has_school_id = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'school_id'
);
SET @sql_school_id = IF(@has_school_id = 0,
  'ALTER TABLE users ADD COLUMN school_id VARCHAR(30) NULL AFTER email',
  'SELECT 1'
);
PREPARE stmt_school_id FROM @sql_school_id;
EXECUTE stmt_school_id;
DEALLOCATE PREPARE stmt_school_id;

SET @has_school_name = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'school_name'
);
SET @sql_school_name = IF(@has_school_name = 0,
  'ALTER TABLE users ADD COLUMN school_name VARCHAR(180) NULL AFTER school_id',
  'SELECT 1'
);
PREPARE stmt_school_name FROM @sql_school_name;
EXECUTE stmt_school_name;
DEALLOCATE PREPARE stmt_school_name;

UPDATE users u JOIN teacher_school_profiles p ON p.teacher_id = u.id
SET u.school_id = COALESCE(NULLIF(u.school_id, ''), p.school_id),
    u.school_name = COALESCE(NULLIF(u.school_name, ''), p.school_name)
WHERE u.role = 'teacher';
-- ===== End migrate_staff_school_identity.sql =====

-- ===== Begin migrate_user_presence.sql =====
CREATE TABLE IF NOT EXISTS user_presence (
  user_id BIGINT UNSIGNED NOT NULL,
  last_seen_at BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id),
  KEY idx_user_presence_last_seen (last_seen_at),
  CONSTRAINT fk_user_presence_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ===== End migrate_user_presence.sql =====

-- ===== Begin migrate_teacher_dashboard_metrics.sql =====
ALTER TABLE attendance
  ADD KEY idx_attendance_recorder_date (recorded_by, attendance_date);

ALTER TABLE academic_grades
  ADD KEY idx_academic_grades_recorder_updated (recorded_by, updated_at);

ALTER TABLE assessment_scores
  ADD KEY idx_assessment_scores_recorder_updated (recorded_by, updated_at, assessment_id);

ALTER TABLE teacher_score_records
  ADD KEY idx_teacher_score_records_recorder_updated (recorded_by, updated_at, score_item_id);
-- ===== End migrate_teacher_dashboard_metrics.sql =====
