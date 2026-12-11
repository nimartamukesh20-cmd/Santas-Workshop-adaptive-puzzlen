CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    account_status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    last_login_at DATETIME
);

CREATE TABLE user_profiles (
    user_id INT PRIMARY KEY,
    display_name VARCHAR(100) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE user_preferences (
    user_id INT PRIMARY KEY,
    theme VARCHAR(30) DEFAULT 'winter',
    preferred_board_size INT DEFAULT 4,
    difficulty_preference VARCHAR(20) DEFAULT 'standard',
    music_enabled BOOLEAN DEFAULT FALSE,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE puzzle_configurations (
    puzzle_id INT AUTO_INCREMENT PRIMARY KEY,
    owner_user_id INT,
    board_size INT NOT NULL,
    theme_key VARCHAR(30) NOT NULL,
    initial_board TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_user_id) REFERENCES users(user_id)
);

CREATE TABLE game_sessions (
    session_id CHAR(36) PRIMARY KEY,
    user_id INT NOT NULL,
    puzzle_id INT NOT NULL,
    board_size INT NOT NULL,
    difficulty_at_start VARCHAR(20) NOT NULL,
    status VARCHAR(20) DEFAULT 'active',
    current_board TEXT NOT NULL,
    move_count INT DEFAULT 0,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_move_at DATETIME,
    paused_at DATETIME,
    paused_seconds INT DEFAULT 0,
    completed_at DATETIME,
    abandoned_at DATETIME,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (puzzle_id)
        REFERENCES puzzle_configurations(puzzle_id)
);

CREATE TABLE game_moves (
    move_id INT AUTO_INCREMENT PRIMARY KEY,
    session_id CHAR(36) NOT NULL,
    move_number INT NOT NULL,
    tile_index INT NOT NULL,
    board_after_move TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (session_id, move_number),
    FOREIGN KEY (session_id)
        REFERENCES game_sessions(session_id)
);

CREATE TABLE game_results (
    result_id INT AUTO_INCREMENT PRIMARY KEY,
    session_id CHAR(36) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    board_size INT NOT NULL,
    difficulty VARCHAR(20) NOT NULL,
    move_count INT NOT NULL,
    elapsed_seconds INT NOT NULL,
    performance_score DECIMAL(10,4) NOT NULL,
    completed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (session_id)
        REFERENCES game_sessions(session_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE difficulty_history (
    difficulty_history_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_id CHAR(36) NOT NULL,
    previous_level VARCHAR(20) NOT NULL,
    next_level VARCHAR(20) NOT NULL,
    sample_size INT NOT NULL,
    average_performance_score DECIMAL(10,4) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (session_id)
        REFERENCES game_sessions(session_id)
);