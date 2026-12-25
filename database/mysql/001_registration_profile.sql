CREATE TABLE mvd_registration_profiles (
    application_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subject_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    requested_role ENUM('teacher','student','both') NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (application_id, subject_id)
) ENGINE=InnoDB;
