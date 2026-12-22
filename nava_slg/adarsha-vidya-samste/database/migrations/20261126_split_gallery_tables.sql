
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

INSERT IGNORE INTO campus_gallery
  (id,institution_id,title,description,image_path,alt_text,event_date,active,created_at)
SELECT id,institution_id,title,description,image_path,alt_text,event_date,active,created_at
FROM gallery
WHERE category='campus';

INSERT IGNORE INTO activities_gallery
  (id,institution_id,title,description,image_path,alt_text,event_date,active,created_at)
SELECT id,institution_id,title,description,image_path,alt_text,event_date,active,created_at
FROM gallery
WHERE category='activities';
