
-- ==========================================
-- TABLE #6: user_sessions table
-- ==========================================

CREATE TABLE IF NOT EXISTS user_sessions (

    -- Primary Key for user_sessions table
    session_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Foreign Key Reference
    user_id INT NOT NULL,

    -- Session Timestamps
    session_start DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    session_end DATETIME DEFAULT NULL,

    -- Session Duration (in seconds)
    session_duration INT DEFAULT NULL,

    -- USER SESSIONS TABLE CONSTRAINTS AND FOREIGN KEYS
    CONSTRAINT fk_user_sessions_user_id
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
