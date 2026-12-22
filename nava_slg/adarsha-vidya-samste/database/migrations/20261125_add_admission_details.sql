
ALTER TABLE admission_enquiries
  ADD COLUMN gender VARCHAR(32) NULL AFTER sslc_percentage,
  ADD COLUMN date_of_birth DATE NULL AFTER gender,
  ADD COLUMN state VARCHAR(100) NULL AFTER date_of_birth,
  ADD COLUMN district VARCHAR(100) NULL AFTER state;
