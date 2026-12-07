
-- ==========================================
-- TABLE #1: members table
-- ==========================================

CREATE TABLE IF NOT EXISTS members (

    -- Primary Key for members table
    member_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Member Information
    member_student_id VARCHAR(50) UNIQUE NOT NULL,
    member_first_name VARCHAR(50) NOT NULL,
    member_last_name VARCHAR(50) NOT NULL,
    member_course VARCHAR(50) NOT NULL,
    member_year_level VARCHAR(20),

    -- Member Role
    member_role ENUM('admin', 'officer', 'member')
        NOT NULL DEFAULT 'member',

    -- Member Status
    member_status ENUM('active', 'inactive')
        NOT NULL DEFAULT 'active',

    -- Member created at timestamp
    member_created_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    -- Member updated at timestamp
    member_updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- ==========================================
-- TABLE #2: activities table
-- ==========================================

CREATE TABLE IF NOT EXISTS activities (

    -- Primary Key for activities table
    activity_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Activity Details
    activity_name VARCHAR(100) NOT NULL,
    activity_description TEXT,
    activity_location VARCHAR(100) NOT NULL,

    -- Activity Schedule
    activity_date DATE NOT NULL,
    activity_start_time TIME NOT NULL,
    activity_end_time TIME NOT NULL,

    -- Activity Status
    activity_status ENUM('upcoming', 'ongoing', 'completed')
        NOT NULL DEFAULT 'upcoming',

    -- Activity created at timestamp
    activity_created_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    -- Activity updated at timestamp
    activity_updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- ==========================================
-- TABLE #3: attendance table
-- ==========================================

CREATE TABLE IF NOT EXISTS attendance (

    -- Primary Key for attendance table
    attendance_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Foreign Key References
    member_id INT NOT NULL,
    activity_id INT NOT NULL,

    -- Attendance Details
    attendance_status ENUM('present', 'absent', 'late', 'excused')
        NOT NULL DEFAULT 'absent',

    attendance_remarks TEXT,

    -- Attendance created at timestamp
    attendance_created_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    -- Attendance updated at timestamp
    attendance_updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    -- Prevent duplicate attendance records
    UNIQUE (member_id, activity_id),

    -- ATTENDANCE TABLE CONSTRAINTS AND FOREIGN KEYS
    CONSTRAINT fk_attendance_member
        FOREIGN KEY (member_id)
        REFERENCES members(member_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_attendance_activity
        FOREIGN KEY (activity_id)
        REFERENCES activities(activity_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- ==========================================
-- INSERT STATEMENT #1: Insert Members
-- ==========================================

INSERT INTO members (
    member_student_id,
    member_first_name,
    member_last_name,
    member_course,
    member_year_level,
    member_role
) VALUES
    ('20240845', 'ARRIEL DENVER', 'CADAVOZ', 'BSIT', '3rd Year', 'admin'),
    ('20241417', 'MEYA', 'DIVINO', 'BSIT', '3rd Year', 'officer'),
    ('20240893', 'EUNACE FAITH', 'EMACTAO', 'BSIT', '3rd Year', 'member');


-- ==========================================
-- INSERT STATEMENT #2: Insert Activities
-- ==========================================

INSERT INTO activities (
    activity_name,
    activity_description,
    activity_location,
    activity_date,
    activity_start_time,
    activity_end_time,
    activity_status
) VALUES
    (
        'IT Mentoring',
        '3-day activity for all IT students.',
        'NBSC Covered Court',
        '2026-11-05',
        '08:00:00',
        '17:00:00',
        'completed'
    ),
    (
        'IT Workshop',
        'Workshop about information technology.',
        'Computer Laboratory',
        '2026-12-07',
        '09:00:00',
        '15:00:00',
        'completed'
    );


-- ==========================================
-- INSERT STATEMENT #3: Insert Attendance
-- ==========================================

INSERT INTO attendance (
    member_id,
    activity_id,
    attendance_status
) VALUES
    (1, 1, 'present'),
    (2, 1, 'present'),
    (3, 1, 'absent'),
    (1, 2, 'present'),
    (2, 2, 'absent'),
    (3, 2, 'present');
