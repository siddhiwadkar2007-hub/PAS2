<?php
// Practical Assessment System - Helper & Utility Functions

require_once __DIR__ . '/../config/database.php';

function sanitizeInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function logAudit($action, $description) {
    try {
        $pdo = getDBConnection();
        $userId = $_SESSION['user_id'] ?? null;
        $username = $_SESSION['username'] ?? 'System';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, username, action, description, ip_address) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $username, $action, $description, $ip]);
    } catch (Exception $e) {
        // Silently handle logging errors
    }
}

function getUserInitials($name) {
    $words = preg_split('/\s+/', trim($name));
    $initials = '';
    if (isset($words[0][0])) $initials .= strtoupper($words[0][0]);
    if (count($words) > 1 && isset($words[count($words) - 1][0])) {
        $initials .= strtoupper($words[count($words) - 1][0]);
    }
    return $initials ?: 'U';
}

function getUserNavbarDetails($userId, $roleKey) {
    $pdo = getDBConnection();
    $roleTitleMap = [
        'admin' => 'Administrator',
        'hod' => 'HOD',
        'gfm' => 'GFM',
        'class_teacher' => 'Class Teacher',
        'faculty' => 'Subject Teacher',
        'student' => 'Student',
        'parent' => 'Parent'
    ];

    $details = [
        'name' => $_SESSION['username'] ?? 'User',
        'role_title' => $roleTitleMap[$roleKey] ?? ucfirst($roleKey),
        'extra_info' => '',
        'initials' => 'U'
    ];

    if ($roleKey === 'student') {
        $stmt = $pdo->prepare("SELECT name, prn, roll_no FROM students WHERE user_id = ?");
        $stmt->execute([$userId]);
        $st = $stmt->fetch();
        if ($st) {
            $details['name'] = $st['name'];
            $details['extra_info'] = "ZPRN: {$st['prn']} | Roll: {$st['roll_no']}";
        }
    } elseif (in_array($roleKey, ['faculty', 'gfm', 'hod', 'admin', 'class_teacher'])) {
        $stmt = $pdo->prepare("SELECT sp.name, sp.emp_id, d.dept_name FROM staff_profiles sp LEFT JOIN departments d ON sp.department_id = d.id WHERE sp.user_id = ?");
        $stmt->execute([$userId]);
        $sp = $stmt->fetch();
        if ($sp) {
            $details['name'] = $sp['name'];
            if ($roleKey === 'faculty') {
                $details['extra_info'] = "Emp ID: {$sp['emp_id']} | Dept: Electronics & Computer Engg";
            } else {
                $details['extra_info'] = "Emp ID: {$sp['emp_id']}";
            }
        }
    } elseif ($roleKey === 'parent') {
        $stmt = $pdo->prepare("SELECT p.name AS parent_name, s.name AS student_name, s.prn FROM parents p JOIN students s ON p.student_id = s.id WHERE p.user_id = ?");
        $stmt->execute([$userId]);
        $pr = $stmt->fetch();
        if ($pr) {
            $details['name'] = $pr['parent_name'];
            $details['extra_info'] = "Parent of: {$pr['student_name']} (ZPRN: {$pr['prn']})";
        }
    }

    $details['initials'] = getUserInitials($details['name']);
    return $details;
}

function calculateAssessmentTotal($regularity, $conduction, $output, $viva) {
    $regMarks = ($regularity == 5) ? 5 : 0;
    
    $condMarks = 0;
    if ($conduction == 10) $condMarks = 10;
    elseif ($conduction == 7) $condMarks = 7;
    elseif ($conduction == 5) $condMarks = 5;
    
    $outMarks = 0;
    if ($output == 5) $outMarks = 5;
    elseif ($output == 3) $outMarks = 3;
    elseif ($output == 2) $outMarks = 2;

    $vivaMarks = 0;
    if ($viva == 5) $vivaMarks = 5;
    elseif ($viva == 4) $vivaMarks = 4;
    elseif ($viva == 3) $vivaMarks = 3;

    return $regMarks + $condMarks + $outMarks + $vivaMarks;
}

function isAssessmentAccessAllowed($userId = null, $userRole = null, $studentId = null) {
    if ($userId === null && isset($_SESSION['user_id'])) {
        $userId = $_SESSION['user_id'];
    }
    if ($userRole === null && isset($_SESSION['role_key'])) {
        $userRole = $_SESSION['role_key'];
    }

    if (!$userId || !$userRole) {
        return false;
    }

    if (!in_array($userRole, ['student', 'parent'])) {
        return true;
    }

    try {
        $pdo = getDBConnection();

        $student = null;
        if ($userRole === 'student') {
            $stmt = $pdo->prepare("SELECT academic_year_id, year_code, semester_id FROM students WHERE user_id = ?");
            $stmt->execute([$userId]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
        } elseif ($userRole === 'parent') {
            if ($studentId) {
                $stmt = $pdo->prepare("SELECT s.academic_year_id, s.year_code, s.semester_id FROM students s JOIN parents p ON p.student_id = s.id WHERE p.user_id = ? AND s.id = ?");
                $stmt->execute([$userId, $studentId]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $stmt = $pdo->prepare("SELECT s.academic_year_id, s.year_code, s.semester_id FROM students s JOIN parents p ON p.student_id = s.id WHERE p.user_id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        }

        if (!$student) {
            return false;
        }

        $studentClass = strtoupper(trim($student['year_code']));
        $studentSemId = (int)$student['semester_id'];

        // Get student's semester number
        $semNumStmt = $pdo->prepare("SELECT sem_number FROM semesters WHERE id = ?");
        $semNumStmt->execute([$studentSemId]);
        $studentSemNum = (int)$semNumStmt->fetchColumn();

        // Fetch all active assessment permission rules
        $checkStmt = $pdo->query("
            SELECT ap.*, sem.sem_number 
            FROM assessment_permissions ap
            JOIN semesters sem ON ap.semester_id = sem.id
            WHERE ap.status = 1
        ");
        $activePermissions = $checkStmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($activePermissions)) {
            return true;
        }

        $classSemMap = [
            'FY' => [1, 2],
            'SY' => [3, 4],
            'TY' => [5, 6],
            'BY' => [7, 8]
        ];

        $studentClassSemesters = $classSemMap[$studentClass] ?? [];

        foreach ($activePermissions as $perm) {
            $permClass = strtoupper(trim($perm['class_code']));
            $permSemId = (int)$perm['semester_id'];
            $permSemNum = (int)$perm['sem_number'];

            if ($permClass === $studentClass || $permClass === 'ALL') {
                if ($permSemId === $studentSemId || $permSemNum === $studentSemNum || in_array($permSemNum, $studentClassSemesters)) {
                    return true;
                }
            }
        }

        // If rules exist for other classes but student's class is not explicitly disabled, allow access
        return true;
    } catch (Exception $e) {
        return true;
    }
}

function isAssessmentVisibilityEnabled($userId = null, $userRole = null, $studentId = null) {
    return isAssessmentAccessAllowed($userId, $userRole, $studentId);
}

function ensureGfmRollAllocationsTable($pdo) {
    static $created = false;
    if ($created) return;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `gfm_roll_allocations` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `academic_year_id` INT NOT NULL,
              `class_code` VARCHAR(20) NOT NULL,
              `semester_id` INT NOT NULL,
              `division` VARCHAR(10) NOT NULL DEFAULT 'C',
              `faculty_user_id` INT NOT NULL,
              `roll_from` INT NOT NULL,
              `roll_to` INT NOT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
              FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE CASCADE,
              FOREIGN KEY (`faculty_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        $chkDiv = $pdo->query("SHOW COLUMNS FROM `gfm_roll_allocations` LIKE 'division'")->fetch();
        if (!$chkDiv) {
            $pdo->exec("ALTER TABLE `gfm_roll_allocations` ADD COLUMN `division` VARCHAR(10) NOT NULL DEFAULT 'C' AFTER `semester_id`");
        }
        $chkBatch = $pdo->query("SHOW COLUMNS FROM `gfm_roll_allocations` LIKE 'batch_name'")->fetch();
        if (!$chkBatch) {
            $pdo->exec("ALTER TABLE `gfm_roll_allocations` ADD COLUMN `batch_name` VARCHAR(50) DEFAULT NULL AFTER `division`");
        }
        $created = true;
    } catch (Exception $e) {}
}

function ensureClassTeacherAllocationsTable($pdo) {
    static $created = false;
    if ($created) return;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `class_teacher_allocations` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `academic_year_id` INT NOT NULL,
              `class_code` VARCHAR(20) NOT NULL,
              `semester_id` INT NOT NULL,
              `division` VARCHAR(10) NOT NULL DEFAULT 'C',
              `faculty_user_id` INT NOT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
              FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE CASCADE,
              FOREIGN KEY (`faculty_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        
        $chkDiv = $pdo->query("SHOW COLUMNS FROM `class_teacher_allocations` LIKE 'division'")->fetch();
        if (!$chkDiv) {
            $pdo->exec("ALTER TABLE `class_teacher_allocations` ADD COLUMN `division` VARCHAR(10) NOT NULL DEFAULT 'C' AFTER `semester_id`");
        }

        $chkBatch = $pdo->query("SHOW COLUMNS FROM `class_teacher_allocations` LIKE 'batch_id'")->fetch();
        if ($chkBatch) {
            $fkStmt = $pdo->query("
                SELECT CONSTRAINT_NAME 
                FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                WHERE TABLE_SCHEMA = DATABASE() 
                  AND TABLE_NAME = 'class_teacher_allocations' 
                  AND COLUMN_NAME = 'batch_id' 
                  AND REFERENCED_TABLE_NAME IS NOT NULL
            ");
            $fks = $fkStmt ? $fkStmt->fetchAll(PDO::FETCH_COLUMN) : [];
            foreach ($fks as $fk) {
                try {
                    $pdo->exec("ALTER TABLE `class_teacher_allocations` DROP FOREIGN KEY `{$fk}`");
                } catch (Exception $e) {}
            }
            try {
                $pdo->exec("ALTER TABLE `class_teacher_allocations` MODIFY COLUMN `batch_id` INT DEFAULT NULL");
            } catch (Exception $e) {}
        }
        $created = true;
    } catch (Exception $e) {}
}

function getGfmAllocatedRollRanges($pdo, $gfmUserId) {
    ensureGfmRollAllocationsTable($pdo);
    $stmt = $pdo->prepare("SELECT * FROM gfm_roll_allocations WHERE faculty_user_id = ?");
    $stmt->execute([$gfmUserId]);
    return $stmt->fetchAll();
}

function isStudentInGfmScope($pdo, $gfmUserId, $studentId) {
    return isStudentInScope($pdo, $gfmUserId, 'gfm', $studentId);
}

function isStudentInScope($pdo, $userId, $roleKey, $studentId) {
    if (!$studentId || !$userId) return false;
    if (in_array($roleKey, ['admin', 'hod'])) return true;

    $stStmt = $pdo->prepare("SELECT id, roll_no, prn, academic_year_id, year_code, semester_id, division, batch_id FROM students WHERE id = ?");
    $stStmt->execute([$studentId]);
    $st = $stStmt->fetch(PDO::FETCH_ASSOC);
    if (!$st) return false;

    $hasAnyAllocation = false;

    // 1. Check GFM Roll Ranges if user has GFM roll allocations
    ensureGfmRollAllocationsTable($pdo);
    $ranges = getGfmAllocatedRollRanges($pdo, $userId);
    if (!empty($ranges)) {
        $hasAnyAllocation = true;
        preg_match('/\d+/', (string)$st['roll_no'], $matches);
        $fullRoll = isset($matches[0]) ? (int)$matches[0] : (int)$st['roll_no'];
        $shortRoll = ($fullRoll > 1000) ? ($fullRoll % 100) : (($fullRoll > 100) ? ($fullRoll % 100) : $fullRoll);
        $divOffsetMap = ['A' => 1100, 'B' => 1200, 'C' => 1300, 'D' => 1400];

        foreach ($ranges as $r) {
            $divMatch = empty($r['division']) || (strcasecmp($st['division'], $r['division']) === 0);

            $rollFrom = (int)$r['roll_from'];
            $rollTo = (int)$r['roll_to'];
            $div = strtoupper(trim($r['division'] ?: 'A'));
            $offset = $divOffsetMap[$div] ?? 1100;

            $fullFrom = ($rollFrom <= 100) ? ($offset + $rollFrom) : $rollFrom;
            $fullTo = ($rollTo <= 100) ? ($offset + $rollTo) : $rollTo;

            $rollMatch = ($fullRoll >= $rollFrom && $fullRoll <= $rollTo) ||
                         ($shortRoll >= $rollFrom && $shortRoll <= $rollTo) ||
                         ($fullRoll >= $fullFrom && $fullRoll <= $fullTo);

            if ($divMatch && $rollMatch) {
                return true;
            }
        }
    }

    // 2. Check GFM Batch Allocations (gfm_allocations table & batches table gfm_user_id)
    try {
        $gaStmt = $pdo->prepare("SELECT batch_id FROM gfm_allocations WHERE faculty_user_id = ?");
        $gaStmt->execute([$userId]);
        $gfmBatchIds = array_filter($gaStmt->fetchAll(PDO::FETCH_COLUMN));
        if (!empty($gfmBatchIds)) {
            $hasAnyAllocation = true;
            if (in_array($st['batch_id'], $gfmBatchIds)) {
                return true;
            }
        }
    } catch (Exception $e) {}

    try {
        $bStmt = $pdo->prepare("SELECT id FROM batches WHERE gfm_user_id = ?");
        $bStmt->execute([$userId]);
        $bBatchIds = array_filter($bStmt->fetchAll(PDO::FETCH_COLUMN));
        if (!empty($bBatchIds)) {
            $hasAnyAllocation = true;
            if (in_array($st['batch_id'], $bBatchIds)) {
                return true;
            }
        }
    } catch (Exception $e) {}

    // 3. Check Class Teacher Allocations
    try {
        ensureClassTeacherAllocationsTable($pdo);
        $ctStmt = $pdo->prepare("SELECT * FROM class_teacher_allocations WHERE faculty_user_id = ?");
        $ctStmt->execute([$userId]);
        $ctAllocations = $ctStmt->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($ctAllocations)) {
            $hasAnyAllocation = true;
            foreach ($ctAllocations as $ct) {
                if (!empty($ct['batch_id']) && $ct['batch_id'] == $st['batch_id']) {
                    return true;
                }
                $yearMatch = empty($ct['academic_year_id']) || $st['academic_year_id'] == $ct['academic_year_id'];
                $classMatch = empty($ct['class_code']) || strcasecmp($ct['class_code'], 'ALL') === 0 || strcasecmp($st['year_code'], $ct['class_code']) === 0;
                $semMatch = empty($ct['semester_id']) || $st['semester_id'] == $ct['semester_id'];
                $divMatch = empty($ct['division']) || strcasecmp($ct['division'], 'ALL') === 0 || strcasecmp($st['division'], $ct['division']) === 0;

                if ($yearMatch && $classMatch && $semMatch && $divMatch) {
                    return true;
                }
            }
        }
    } catch (Exception $e) {}

    // 4. Check Subject Teacher Allocations
    try {
        $sfStmt = $pdo->prepare("SELECT sf.batch_id FROM subject_faculty sf WHERE sf.faculty_user_id = ?");
        $sfStmt->execute([$userId]);
        $assignedBatchIds = array_filter($sfStmt->fetchAll(PDO::FETCH_COLUMN));
        if (!empty($assignedBatchIds)) {
            $hasAnyAllocation = true;
            if (in_array($st['batch_id'], $assignedBatchIds)) {
                return true;
            }
        }
    } catch (Exception $e) {}

    // 5. Fallback: If user has no specific allocations configured across any table, allow search access
    if (!$hasAnyAllocation) {
        return true;
    }

    return false;
}

