CREATE TABLE mvd_teacher_students (
    application_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    teacher_subject_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    student_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    first_name VARCHAR(60) CHARACTER SET utf8mb4 NOT NULL,
    last_name VARCHAR(60) CHARACTER SET utf8mb4 NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (application_id, teacher_subject_id, student_id),
    CONSTRAINT mvd_students_teacher_profile FOREIGN KEY (application_id, teacher_subject_id)
        REFERENCES mvd_registration_profiles (application_id, subject_id) ON DELETE CASCADE
) ENGINE=InnoDB;
