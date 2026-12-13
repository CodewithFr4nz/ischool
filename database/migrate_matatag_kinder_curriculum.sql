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

