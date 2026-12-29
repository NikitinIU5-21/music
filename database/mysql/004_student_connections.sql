ALTER TABLE mvd_teacher_students
    ADD COLUMN phone VARBINARY(256) NULL,
    ADD COLUMN email VARBINARY(1536) NULL,
    ADD COLUMN teacher_note BLOB NULL,
    ADD COLUMN linked_subject_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN invitation_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN invitation_expires_at BIGINT UNSIGNED NULL,
    ADD COLUMN invited_subject_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD UNIQUE KEY mvd_student_global_id (application_id, student_id),
    ADD UNIQUE KEY mvd_student_teacher_account (application_id, teacher_subject_id, linked_subject_id),
    ADD UNIQUE KEY mvd_student_invitation_hash (application_id, invitation_hash),
    ADD KEY mvd_student_invited (application_id, invited_subject_id),
    ADD KEY mvd_student_linked (application_id, linked_subject_id),
    ADD CONSTRAINT mvd_linked_profile FOREIGN KEY (application_id,linked_subject_id)
        REFERENCES mvd_registration_profiles (application_id,subject_id) ON DELETE RESTRICT,
    ADD CONSTRAINT mvd_invited_profile FOREIGN KEY (application_id,invited_subject_id)
        REFERENCES mvd_registration_profiles (application_id,subject_id) ON DELETE RESTRICT;
