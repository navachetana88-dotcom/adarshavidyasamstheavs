CREATE TABLE IF NOT EXISTS institutions (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  slug VARCHAR(80) NOT NULL UNIQUE,
  name VARCHAR(180) NOT NULL,
  institution_type VARCHAR(80) NOT NULL,
  address VARCHAR(255) NOT NULL,
  phone VARCHAR(80),
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS admin_users (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at TIMESTAMP NULL
);
CREATE TABLE IF NOT EXISTS admin_password_reset_codes (
  admin_id BIGINT PRIMARY KEY,
  code_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  requested_at DATETIME NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_admin_reset_user FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS admission_enquiries (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  reference_no VARCHAR(32) NOT NULL UNIQUE,
  student_name VARCHAR(120) NOT NULL,
  guardian_name VARCHAR(120) NOT NULL,
  mobile VARCHAR(18) NOT NULL,
  email VARCHAR(160),
  institution_id BIGINT NOT NULL,
  course VARCHAR(120) NOT NULL,
  subject_combination VARCHAR(20),
  medium_of_instruction VARCHAR(20),
  previous_institution VARCHAR(180),
  sslc_percentage DECIMAL(5,2) NULL,
  gender VARCHAR(32) NOT NULL,
  date_of_birth DATE NOT NULL,
  state VARCHAR(100),
  district VARCHAR(100),
  message TEXT,
  privacy_consent BOOLEAN NOT NULL,
  status ENUM('NEW','CONTACTED','ADMITTED','CLOSED') NOT NULL DEFAULT 'NEW',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_enquiry_institution FOREIGN KEY (institution_id) REFERENCES institutions(id),
  INDEX idx_enquiry_status_created (status, created_at),
  INDEX idx_enquiry_student (student_name),
  INDEX idx_enquiry_mobile (mobile)
);
CREATE TABLE IF NOT EXISTS announcements (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  message VARCHAR(500) NOT NULL,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  sort_order INT NOT NULL DEFAULT 0,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_announcement_active (active, sort_order)
);
CREATE TABLE IF NOT EXISTS achievements (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  institution_id BIGINT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT,
  achievement_date DATE NULL,
  image_path VARCHAR(255),
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_achievement_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE SET NULL
);
CREATE TABLE IF NOT EXISTS campus_gallery (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  institution_id BIGINT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT,
  image_path VARCHAR(255) NOT NULL,
  alt_text VARCHAR(255) NOT NULL,
  event_date DATE NULL,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_campus_gallery_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE SET NULL,
  INDEX idx_campus_gallery_active_date (active, event_date)
);
CREATE TABLE IF NOT EXISTS activities_gallery (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  institution_id BIGINT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT,
  image_path VARCHAR(255) NOT NULL,
  alt_text VARCHAR(255) NOT NULL,
  event_date DATE NULL,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_activities_gallery_institution FOREIGN KEY (institution_id) REFERENCES institutions(id) ON DELETE SET NULL,
  INDEX idx_activities_gallery_active_date (active, event_date)
);
CREATE TABLE IF NOT EXISTS management_profiles (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  designation VARCHAR(160) NOT NULL,
  image_path VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 100,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS contact_settings (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  setting_key VARCHAR(100) NOT NULL UNIQUE,
  setting_value VARCHAR(500) NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS site_settings (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  setting_key VARCHAR(100) NOT NULL UNIQUE,
  setting_value TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

