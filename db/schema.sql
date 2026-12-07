-- ==========================================
-- TABLE #5: users table
-- ==========================================

CREATE TABLE IF NOT EXISTS users (

    -- Primary Key for users table
    user_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Foreign Key Reference
    member_id INT UNIQUE NOT NULL,

    -- Initial user details
    user_email VARCHAR(100) UNIQUE NOT NULL,
    user_username VARCHAR(50) UNIQUE NOT NULL,
    user_password VARCHAR(255) NOT NULL,

    -- User Account Status
    user_status ENUM('active', 'inactive', 'locked')
        NOT NULL DEFAULT 'active',

    -- User Created Timestamps
    user_created_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    -- User Updated Timestamp
    user_update_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    -- USERS TABLE CONSTRAINTS AND FOREIGN KEYS
    CONSTRAINT fk_users_member_id
        FOREIGN KEY (member_id)
        REFERENCES members(member_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- ==========================================
-- INSERT STATEMENT #4: Insert Users
-- ==========================================

INSERT INTO users (
    member_id,
    user_email,
    user_username,
    user_password
) VALUES
(
    1,
    'arriel@example.com',
    'arriel',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO'
),
(
    2,
    'meya@example.com',
    'meya',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO'
),
(
    3,
    'eunace@example.com',
    'eunace',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO'
);


-- ==========================================
-- TABLE #4: activity_logs table
-- ==========================================

CREATE TABLE IF NOT EXISTS activity_logs (

    -- Primary Key for activity_logs table
    activity_log_id INT AUTO_INCREMENT PRIMARY KEY,

    -- Foreign Key Reference
    user_id INT,

    -- Activity Log Details
    activity_log_action VARCHAR(50) NOT NULL,
    activity_log_description TEXT,

    activity_log_status ENUM('success', 'failed')
        NOT NULL DEFAULT 'success',

    -- CLIENT PARAMETERS
    activity_log_ip_address VARCHAR(45),
    activity_log_user_agent VARCHAR(255),

    -- TIMESTAMP
    activity_log_create_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    -- ACTIVITY LOGS TABLE CONSTRAINTS AND FOREIGN KEYS
    CONSTRAINT fk_activity_logs_user_id
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
