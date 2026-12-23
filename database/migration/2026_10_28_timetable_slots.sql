CREATE TABLE IF NOT EXISTS timetable_slots (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_subject_id INT(10) UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL COMMENT '1=Mon ... 7=Sun',
    period_no TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    room VARCHAR(40) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_slot (class_subject_id, day_of_week, period_no),
    KEY idx_day_time (day_of_week, start_time),
    CONSTRAINT fk_slot_class_subject
        FOREIGN KEY (class_subject_id)
        REFERENCES class_subjects(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;