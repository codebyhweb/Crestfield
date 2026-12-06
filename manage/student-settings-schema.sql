-- Re-architected Student Settings Table
CREATE TABLE IF NOT EXISTS student_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_group ENUM('dropdown', 'section_toggle') NOT NULL,
    setting_key VARCHAR(100) NOT NULL, -- e.g. 'house', 'club', 'show_medical'
    setting_value VARCHAR(255),        -- e.g. 'Red House', 'yes', 'no'
    display_title VARCHAR(100),         -- e.g. 'Science Club', 'Medical Information'
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Seed Data for Sections Control
INSERT INTO student_settings (setting_group, setting_key, display_title, setting_value) VALUES 
('section_toggle', 'show_basic_info', 'Basic Information', 'yes'),
('section_toggle', 'show_academic_info', 'Academic Information', 'yes'),
('section_toggle', 'show_parent_details', 'Parent/Guardian Details', 'yes'),
('section_toggle', 'show_medical_info', 'Medical Information', 'yes'),
('section_toggle', 'show_financial_link', 'Financial Link', 'yes'),
('section_toggle', 'show_contact_identity', 'Contact & Identity', 'yes'),
('section_toggle', 'show_school_details', 'School Specifics', 'yes');

-- Seed Data for Dropdowns
INSERT INTO student_settings (setting_group, setting_key, setting_value) VALUES 
('dropdown', 'house', 'Red House'),
('dropdown', 'house', 'Blue House'),
('dropdown', 'club', 'Press Club'),
('dropdown', 'class', 'JSS 1'),
('dropdown', 'arm', 'Gold');
