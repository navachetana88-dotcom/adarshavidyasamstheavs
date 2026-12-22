ALTER TABLE gallery
  ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'activities' AFTER institution_id;
