<?php
// API endpoint for cascading dropdown options
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$pdo = getDBConnection();
$action = $_GET['action'] ?? ($_GET['type'] ?? '');

if ($action === 'get_semesters') {
    $yearId = (int)($_GET['year_id'] ?? 0);
    $classCode = strtoupper(trim($_GET['class_code'] ?? ''));

    $semMap = [
        'FY' => [1, 2],
        'SY' => [3, 4],
        'TY' => [5, 6],
        'BY' => [7, 8]
    ];

    $sql = "SELECT id, sem_number, sem_label FROM semesters WHERE 1=1";
    $params = [];

    if (!empty($classCode) && isset($semMap[$classCode])) {
        $inClause = implode(',', $semMap[$classCode]);
        $sql .= " AND sem_number IN ($inClause)";
    } elseif ($yearId > 0) {
        $sql .= " AND academic_year_id = ?";
        $params[] = $yearId;
    }

    $sql .= " ORDER BY sem_number ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

if ($action === 'get_subjects' || $action === 'get_assigned_subject') {
    $yearId = (int)($_GET['year_id'] ?? 0);
    $semId = (int)($_GET['sem_id'] ?? 0);
    $classCode = strtoupper(trim($_GET['class_code'] ?? ''));
    $division = strtoupper(trim($_GET['division'] ?? ''));
    if ($classCode === 'ALL') $classCode = '';
    if ($division === 'ALL') $division = '';

    $userRole = $_SESSION['role_key'] ?? '';
    $userId = $_SESSION['user_id'] ?? 0;

    $classSemMap = [
        'FY' => [1, 2],
        'SY' => [3, 4],
        'TY' => [5, 6],
        'BY' => [7, 8]
    ];

    $subjects = [];
    $params = [];

    if (in_array($userRole, ['faculty', 'gfm'])) {
        $sql = "
            SELECT DISTINCT s.id, s.subject_code, s.subject_name 
            FROM subjects s
            JOIN subject_faculty sf ON s.id = sf.subject_id
            WHERE sf.faculty_user_id = ?
        ";
        $params = [$userId];

        if ($semId > 0) {
            $sql .= " AND (s.semester_id = ? OR s.semester_id IS NULL OR s.semester_id = 0)";
            $params[] = $semId;
        } elseif (!empty($classCode) && isset($classSemMap[$classCode])) {
            $inSems = implode(',', $classSemMap[$classCode]);
            $sql .= " AND (s.semester_id IN ($inSems) OR s.semester_id IS NULL OR s.semester_id = 0)";
        }
        if ($yearId > 0) {
            $sql .= " AND (s.academic_year_id = ? OR s.academic_year_id IS NULL OR s.academic_year_id = 0)";
            $params[] = $yearId;
        }
        $sql .= " ORDER BY s.subject_name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($subjects)) {
            $sqlAny = "
                SELECT DISTINCT s.id, s.subject_code, s.subject_name 
                FROM subjects s
                JOIN subject_faculty sf ON s.id = sf.subject_id
                WHERE sf.faculty_user_id = ?
                ORDER BY s.subject_name ASC
            ";
            $stmtAny = $pdo->prepare($sqlAny);
            $stmtAny->execute([$userId]);
            $subjects = $stmtAny->fetchAll(PDO::FETCH_ASSOC);
        }

        echo json_encode($subjects);
        exit;
    }

    // For Admin, HOD, Class Teacher
    $sql = "
        SELECT DISTINCT s.id, s.subject_code, s.subject_name 
        FROM subjects s
        WHERE 1=1
    ";
    $params = [];
    if ($semId > 0) {
        $sql .= " AND (s.semester_id = ? OR s.semester_id IS NULL OR s.semester_id = 0)";
        $params[] = $semId;
    } elseif (!empty($classCode) && isset($classSemMap[$classCode])) {
        $inSems = implode(',', $classSemMap[$classCode]);
        $sql .= " AND s.semester_id IN ($inSems)";
    }

    if ($yearId > 0) {
        $sql .= " AND (s.academic_year_id = ? OR s.academic_year_id IS NULL OR s.academic_year_id = 0)";
        $params[] = $yearId;
    }
    $sql .= " ORDER BY s.subject_name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($subjects)) {
        $stmtAll = $pdo->query("SELECT DISTINCT id, subject_code, subject_name FROM subjects ORDER BY subject_name ASC");
        $subjects = $stmtAll->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode($subjects);
    exit;
}

if ($action === 'get_experiments') {
    $subjectId = (int)($_GET['subject_id'] ?? 0);
    $batchId = (int)($_GET['batch_id'] ?? 0);
    $division = strtoupper(trim($_GET['division'] ?? ''));

    $sql = "SELECT id, experiment_no, experiment_title, practical_date FROM practicals WHERE 1=1";
    $params = [];
    if ($subjectId > 0) {
        $sql .= " AND subject_id = ?";
        $params[] = $subjectId;
    }
    if ($batchId > 0) {
        $bStmt = $pdo->prepare("SELECT batch_name, division FROM batches WHERE id = ?");
        $bStmt->execute([$batchId]);
        $bRow = $bStmt->fetch(PDO::FETCH_ASSOC);
        if ($bRow && !empty($bRow['division'])) {
            $sql .= " AND (batch_id = ? OR division = ? OR division = 'ALL' OR division IS NULL OR division = '')";
            $params[] = $batchId;
            $params[] = $bRow['division'];
        } else {
            $sql .= " AND (batch_id = ? OR batch_id IS NULL)";
            $params[] = $batchId;
        }
    } elseif (!empty($division) && $division !== 'ALL') {
        $sql .= " AND (division = ? OR division = 'ALL' OR division IS NULL OR division = '')";
        $params[] = $division;
    }
    $sql .= " ORDER BY experiment_no ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

if ($action === 'get_batches') {
    $subjectId = (int)($_GET['subject_id'] ?? 0);
    $yearId = (int)($_GET['year_id'] ?? 0);
    $semId = (int)($_GET['sem_id'] ?? 0);
    $classCode = strtoupper(trim($_GET['class_code'] ?? ''));
    $division = strtoupper(trim($_GET['division'] ?? ''));

    $userRole = $_SESSION['role_key'] ?? '';
    $userId = $_SESSION['user_id'] ?? 0;

    $params = [];

    if (in_array($userRole, ['faculty', 'gfm'])) {
        $sql = "
            SELECT DISTINCT b.id, b.batch_name, b.division 
            FROM batches b 
            JOIN subject_faculty sf ON (b.id = sf.batch_id OR (b.subject_id = sf.subject_id AND (sf.batch_id IS NULL OR sf.batch_id = 0)))
            WHERE sf.faculty_user_id = ?
        ";
        $params[] = $userId;

        if ($subjectId > 0) {
            $sql .= " AND (b.subject_id = ? OR sf.subject_id = ?)";
            $params[] = $subjectId;
            $params[] = $subjectId;
        }
        if (!empty($classCode) && $classCode !== 'ALL') {
            $sql .= " AND (b.class_code = ? OR b.class_code IS NULL OR b.class_code = '')";
            $params[] = $classCode;
        }
        if (!empty($division) && $division !== 'ALL') {
            $sql .= " AND (b.division = ? OR b.division IS NULL OR b.division = '' OR b.division = 'ALL')";
            $params[] = $division;
        }
        $sql .= " ORDER BY b.batch_name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($batches)) {
            $sqlFb = "
                SELECT DISTINCT b.id, b.batch_name, b.division 
                FROM batches b 
                JOIN subject_faculty sf ON (b.id = sf.batch_id OR b.subject_id = sf.subject_id)
                WHERE sf.faculty_user_id = ?
                ORDER BY b.batch_name ASC
            ";
            $stmtFb = $pdo->prepare($sqlFb);
            $stmtFb->execute([$userId]);
            $batches = $stmtFb->fetchAll(PDO::FETCH_ASSOC);
        }

        echo json_encode($batches);
        exit;
    }

    // For Admin, HOD, Class Teacher
    $sql = "SELECT id, batch_name, division FROM batches WHERE 1=1";
    $params = [];

    if ($subjectId > 0) {
        $sql .= " AND (subject_id = ? OR subject_id IS NULL OR subject_id = 0)";
        $params[] = $subjectId;
    }
    if ($yearId > 0) {
        $sql .= " AND (academic_year_id = ? OR academic_year_id IS NULL OR academic_year_id = 0)";
        $params[] = $yearId;
    }
    if ($semId > 0) {
        $sql .= " AND (semester_id = ? OR semester_id IS NULL OR semester_id = 0)";
        $params[] = $semId;
    }
    if (!empty($classCode) && $classCode !== 'ALL') {
        $sql .= " AND (class_code = ? OR class_code IS NULL OR class_code = '')";
        $params[] = $classCode;
    }
    if (!empty($division) && $division !== 'ALL') {
        $divClean = str_replace('Division ', '', trim($division));
        $divFull = 'Division ' . $divClean;
        $sql .= " AND (division = ? OR division = ? OR division = ? OR division IS NULL OR division = '' OR division = 'ALL')";
        $params[] = $division;
        $params[] = $divClean;
        $params[] = $divFull;
    }

    $sql .= " GROUP BY batch_name, division ORDER BY batch_name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Fallback 1: Match Academic Year, Class, Semester & Division (without strict subject filter)
    if (empty($batches)) {
        $sqlFb = "SELECT id, batch_name, division FROM batches WHERE 1=1";
        $paramsFb = [];
        if ($yearId > 0) { $sqlFb .= " AND (academic_year_id = ? OR academic_year_id IS NULL OR academic_year_id = 0)"; $paramsFb[] = $yearId; }
        if ($semId > 0) { $sqlFb .= " AND (semester_id = ? OR semester_id IS NULL OR semester_id = 0)"; $paramsFb[] = $semId; }
        if (!empty($classCode) && $classCode !== 'ALL') { $sqlFb .= " AND (class_code = ? OR class_code IS NULL OR class_code = '')"; $paramsFb[] = $classCode; }
        if (!empty($division) && $division !== 'ALL') {
            $divClean = str_replace('Division ', '', trim($division));
            $divFull = 'Division ' . $divClean;
            $sqlFb .= " AND (division = ? OR division = ? OR division = ? OR division IS NULL OR division = '' OR division = 'ALL')";
            $paramsFb[] = $division; $paramsFb[] = $divClean; $paramsFb[] = $divFull;
        }
        $sqlFb .= " GROUP BY batch_name, division ORDER BY batch_name ASC";
        $stmtFb = $pdo->prepare($sqlFb);
        $stmtFb->execute($paramsFb);
        $batches = $stmtFb->fetchAll(PDO::FETCH_ASSOC);
    }

    // Fallback 2: Match by Division alone
    if (empty($batches) && !empty($division) && $division !== 'ALL') {
        $divClean = str_replace('Division ', '', trim($division));
        $divFull = 'Division ' . $divClean;
        $sqlFb2 = "SELECT id, batch_name, division FROM batches WHERE division = ? OR division = ? OR division = ? OR division IS NULL OR division = '' OR division = 'ALL' GROUP BY batch_name, division ORDER BY batch_name ASC";
        $stmtFb2 = $pdo->prepare($sqlFb2);
        $stmtFb2->execute([$division, $divClean, $divFull]);
        $batches = $stmtFb2->fetchAll(PDO::FETCH_ASSOC);
    }

    // Ultimate Fallback: Return all available batches
    if (empty($batches)) {
        $batches = $pdo->query("SELECT id, batch_name, division FROM batches GROUP BY batch_name, division ORDER BY batch_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode($batches);
    exit;
}

if ($action === 'get_students') {
    $division = sanitizeInput($_GET['division'] ?? 'C');
    $yearId = (int)($_GET['year_id'] ?? 0);
    $semId = (int)($_GET['sem_id'] ?? 0);

    $divClean = str_replace('Division ', '', trim($division));
    $divFull = 'Division ' . $divClean;

    $sql = "SELECT id, roll_no, name, prn, batch_id FROM students WHERE (division = ? OR division = ? OR division = ? OR division IS NULL OR division = '')";
    $params = [$division, $divClean, $divFull];

    if ($yearId > 0) {
        $sql .= " AND (academic_year_id = ? OR academic_year_id IS NULL OR academic_year_id = 0)";
        $params[] = $yearId;
    }

    $sql .= " ORDER BY CAST(roll_no AS UNSIGNED) ASC, roll_no ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($students) && !empty($division) && $division !== 'ALL') {
        $stmt2 = $pdo->prepare("SELECT id, roll_no, name, prn, batch_id FROM students WHERE division = ? OR division = ? OR division = ? ORDER BY CAST(roll_no AS UNSIGNED) ASC, roll_no ASC");
        $stmt2->execute([$division, $divClean, $divFull]);
        $students = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    }

    if (empty($students)) {
        $students = $pdo->query("SELECT id, roll_no, name, prn, batch_id FROM students ORDER BY CAST(roll_no AS UNSIGNED) ASC, roll_no ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode($students);
    exit;
}

if ($action === 'get_faculty') {
    $stmt = $pdo->query("
        SELECT u.id, u.username, u.email, u.role_key, sp.name, sp.emp_id 
        FROM users u 
        LEFT JOIN staff_profiles sp ON u.id = sp.user_id 
        WHERE u.role_key IN ('faculty', 'gfm', 'class_teacher', 'hod', 'admin') 
        ORDER BY sp.name ASC, u.username ASC
    ");
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

echo json_encode([]);


