CREATE TABLE mvd_teacher_lessons (
    application_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    teacher_subject_id VARCHAR(256) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    lesson_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    student_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('scheduled','cancelled') NOT NULL DEFAULT 'scheduled',
    created_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (application_id, teacher_subject_id, lesson_id),
    KEY mvd_lessons_period (application_id, teacher_subject_id, starts_at),
    KEY mvd_lessons_student (application_id, teacher_subject_id, student_id),
    CONSTRAINT mvd_lessons_student_card FOREIGN KEY (application_id, teacher_subject_id, student_id)
        REFERENCES mvd_teacher_students (application_id, teacher_subject_id, student_id) ON DELETE CASCADE,
    CONSTRAINT mvd_lessons_positive CHECK (ends_at > starts_at)
) ENGINE=InnoDB;
