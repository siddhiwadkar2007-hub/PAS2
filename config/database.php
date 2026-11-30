<?php
// Practical Assessment System - Database Connection

if (!defined('DB_HOST')) define('DB_HOST', '127.0.0.1');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');
if (!defined('DB_NAME')) define('DB_NAME', 'practical_assessment_db');

function getDBConnection() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            runDBMigrations($pdo);
        } catch (PDOException $e) {
            die("Database Connection Error: " . htmlspecialchars($e->getMessage()));
        }
    }
    return $pdo;
}

function runDBMigrations($pdo) {
    try {
        // Ensure class_teacher role exists
        $pdo->exec("INSERT IGNORE INTO roles (id, role_key, role_name) VALUES (7, 'class_teacher', 'Class Teacher')");
        
        // Ensure columns in batches table
        $columns = $pdo->query("SHOW COLUMNS FROM batches")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('class_code', $columns)) {
            $pdo->exec("ALTER TABLE batches ADD COLUMN class_code VARCHAR(20) DEFAULT 'FY'");
        }
        if (!in_array('gfm_user_id', $columns)) {
            $pdo->exec("ALTER TABLE batches ADD COLUMN gfm_user_id INT DEFAULT NULL");
        }
        if (!in_array('class_teacher_user_id', $columns)) {
            $pdo->exec("ALTER TABLE batches ADD COLUMN class_teacher_user_id INT DEFAULT NULL");
        }
        
        // Ensure system_settings table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_settings (
                setting_key VARCHAR(100) PRIMARY KEY,
                setting_value TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        $pdo->exec("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES ('assessment_visibility', '0')");

        // Ensure assessment_permissions table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS assessment_permissions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                academic_year_id INT NOT NULL,
                class_code VARCHAR(20) NOT NULL,
                semester_id INT NOT NULL,
                status TINYINT(1) NOT NULL DEFAULT 1,
                granted_by INT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_permission (academic_year_id, class_code, semester_id),
                FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
                FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Ensure syllabus table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS syllabus (
                id INT AUTO_INCREMENT PRIMARY KEY,
                subject_id INT NOT NULL,
                class_code VARCHAR(20) NOT NULL DEFAULT 'FY',
                title VARCHAR(255) NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                uploaded_by INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
                FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Ensure password_resets table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS password_resets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(150) NOT NULL,
                token VARCHAR(255) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_pw_email (email),
                INDEX idx_pw_token (token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Ensure gfm_allocations table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS gfm_allocations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                academic_year_id INT NOT NULL,
                class_code VARCHAR(20) NOT NULL,
                batch_id INT NOT NULL,
                faculty_user_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_gfm_alloc (academic_year_id, class_code, batch_id),
                FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
                FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
                FOREIGN KEY (faculty_user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Ensure class_teacher_allocations table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS class_teacher_allocations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                academic_year_id INT NOT NULL,
                class_code VARCHAR(20) NOT NULL,
                semester_id INT NOT NULL,
                batch_id INT NOT NULL,
                faculty_user_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_ct_alloc (academic_year_id, class_code, semester_id, batch_id),
                FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
                FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
                FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
                FOREIGN KEY (faculty_user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Ensure parent_call_logs table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS parent_call_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                gfm_user_id INT NOT NULL,
                call_date DATE NOT NULL,
                parent_name VARCHAR(150),
                parent_phone VARCHAR(20),
                remarks TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_student_date_call (student_id, call_date),
                FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
                FOREIGN KEY (gfm_user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Ensure parent_notifications table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS parent_notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                practical_id INT NOT NULL,
                attendance_date DATE NOT NULL,
                parent_email VARCHAR(150) DEFAULT NULL,
                subject_name VARCHAR(150) NOT NULL,
                experiment_title VARCHAR(255) NOT NULL,
                faculty_name VARCHAR(150) NOT NULL,
                attendance_status VARCHAR(50) DEFAULT 'Absent',
                title VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                is_read TINYINT(1) DEFAULT 0,
                email_sent TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_student_exp_date (student_id, practical_id, attendance_date),
                FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
                FOREIGN KEY (practical_id) REFERENCES practicals(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Synchronize batch academic_year_id and semester_id with associated subjects
        $pdo->exec("
            UPDATE batches b 
            JOIN subjects s ON b.subject_id = s.id 
            SET b.academic_year_id = s.academic_year_id, b.semester_id = s.semester_id 
            WHERE b.subject_id > 0 AND (b.academic_year_id != s.academic_year_id OR b.semester_id != s.semester_id)
        ");

        // Ensure relation column in parents table
        $pCols = $pdo->query("SHOW COLUMNS FROM parents")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('relation', $pCols)) {
            $pdo->exec("ALTER TABLE parents ADD COLUMN relation VARCHAR(50) DEFAULT 'Father'");
        }

        // Ensure students are distributed across Divisions A, B, C if all are set to C
        $cCount = (int)$pdo->query("SELECT COUNT(*) FROM students WHERE division = 'C'")->fetchColumn();
        $totalSt = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
        if ($cCount === $totalSt && $totalSt > 0) {
            $pdo->exec("UPDATE students SET division = 'A' WHERE CAST(roll_no AS UNSIGNED) <= 1320 OR roll_no LIKE '%11%'");
            $pdo->exec("UPDATE students SET division = 'B' WHERE (CAST(roll_no AS UNSIGNED) BETWEEN 1321 AND 1340) OR roll_no LIKE '%12%'");
            $pdo->exec("UPDATE students SET division = 'C' WHERE CAST(roll_no AS UNSIGNED) >= 1341");
        }

        // Standardize student user account passwords so all divisions (A, B, C, D) authenticate cleanly
        $stdHash = password_hash('password123', PASSWORD_DEFAULT);
        $pdo->exec("UPDATE users SET password = '{$stdHash}' WHERE role_key = 'student' AND (password NOT LIKE '$2y$%' OR password IS NULL)");
    } catch (Exception $e) {
        // Migration failsafe
    }
}

