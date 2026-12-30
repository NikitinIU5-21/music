ALTER TABLE mvd_teacher_lessons MODIFY COLUMN status ENUM('scheduled','cancelled','pending') NOT NULL DEFAULT 'scheduled';
