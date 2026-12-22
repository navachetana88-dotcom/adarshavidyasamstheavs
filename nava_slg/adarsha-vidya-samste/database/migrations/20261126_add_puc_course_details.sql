
ALTER TABLE admission_enquiries
  ADD COLUMN subject_combination VARCHAR(20) NULL AFTER course,
  ADD COLUMN medium_of_instruction VARCHAR(20) NULL AFTER subject_combination;
