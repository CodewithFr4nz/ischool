-- Add the SF1 learner details saved by the editable roster import preview.
-- Run this once in phpMyAdmin against ischool_portal for an existing database.
USE ischool_portal;

ALTER TABLE learner_profiles
  ADD COLUMN birth_date DATE NULL,
  ADD COLUMN age_as_of_june VARCHAR(20) NULL,
  ADD COLUMN birth_place VARCHAR(120) NULL,
  ADD COLUMN mother_tongue VARCHAR(120) NULL,
  ADD COLUMN ip_group VARCHAR(120) NULL,
  ADD COLUMN religion VARCHAR(120) NULL,
  ADD COLUMN house_street_sitio_purok VARCHAR(255) NULL,
  ADD COLUMN barangay VARCHAR(120) NULL,
  ADD COLUMN municipality_city VARCHAR(120) NULL,
  ADD COLUMN province VARCHAR(120) NULL,
  ADD COLUMN father_name VARCHAR(180) NULL,
  ADD COLUMN mother_maiden_name VARCHAR(180) NULL,
  ADD COLUMN guardian_name VARCHAR(180) NULL,
  ADD COLUMN guardian_relationship VARCHAR(120) NULL,
  ADD COLUMN parent_guardian_contact VARCHAR(50) NULL,
  ADD COLUMN sf1_remarks TEXT NULL;
