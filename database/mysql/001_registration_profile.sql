CREATE TABLE mvd_registration_profiles (
    application_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subject_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    requested_role ENUM('teacher','student','both') NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (application_id, subject_id)
) ENGINE=InnoDB;

CREATE TABLE mvd_registration_consents (
    application_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subject_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    document_type ENUM('terms','personal_data_consent') NOT NULL,
    document_version VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    document_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    accepted_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (application_id, subject_id, document_type, document_version)
) ENGINE=InnoDB;
