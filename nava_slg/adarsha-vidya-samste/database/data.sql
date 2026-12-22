INSERT INTO institutions (slug,name,institution_type,address,phone) VALUES
('navachethana','Navachethana Convent','School','Ashoka Nagara, Ring Road, Davanagere-06, Karnataka, India','08192-200465'),
('slg-pu-college','SLG PU College (Commerce and Science)','Pre-University College','Ashoka Nagara, Ring Road, Davanagere-06, Karnataka, India','08192-200465')
ON DUPLICATE KEY UPDATE name=VALUES(name), address=VALUES(address), phone=VALUES(phone);

INSERT INTO announcements (message, active, sort_order) VALUES
('100% SSLC Result.', TRUE, 1),
('100% Free Education for PUC students who score more than 95% in SSLC, subject to eligibility and allocation rules.', TRUE, 2),
('Free Education for eligible orphan children. Contact the office for criteria.', TRUE, 3),
('30% Fee Discount for PUC students scoring 85% to 94% in SSLC.', TRUE, 4),
('Important: only the first 5 eligible students can avail of the free education discount. Confirm precise rules with the office.', TRUE, 5);

INSERT INTO contact_settings (setting_key, setting_value) VALUES
('landline','08192-200465'),
('mobile_1','7259966244'),
('mobile_2','9844624476'),
('mobile_3','9482142624'),
('school_email','navachetana88@gmail.com'),
('college_email','slgpucollege2023@gmail.com')
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);

INSERT INTO site_settings (setting_key, setting_value) VALUES
('trust_name','Sri Mallikarjuna Educational Trust (R.)'),
('address','Ashoka Nagara, Ring Road, Davanagere-06, Karnataka, India'),
('academic_year','2026-2027'),
('puc_free_education_threshold','95'),
('puc_discount_threshold_min','85'),
('puc_discount_threshold_max','94'),
('puc_concession_first_n_students','5'),
('puc_concession_rules','Confirm approved eligibility, documents, and allocation policy with the institution.')
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);
