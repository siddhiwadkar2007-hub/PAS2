<?php
$pageTitle = "Staff Management - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();
$message = '';
$messageType = '';
$activeTab = $_GET['tab'] ?? $_POST['active_tab'] ?? 'subject_teacher';

// Fetch reference data for forms
$academicYears = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$allSemesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
$allSubjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
$allBatches = $pdo->query("SELECT MIN(id) AS id, batch_name, division, class_code, academic_year_id, semester_id, subject_id FROM batches GROUP BY batch_name, division, academic_year_id, semester_id ORDER BY batch_name ASC")->fetchAll();
$facultyMembers = $pdo->query("
    SELECT u.id, u.username, u.role_key, sp.name, sp.emp_id 
    FROM users u 
    LEFT JOIN staff_profiles sp ON u.id = sp.user_id 
    WHERE u.role_key IN ('faculty', 'gfm', 'class_teacher', 'hod', 'admin') 
    ORDER BY sp.name ASC
")->fetchAll();

// Handle Subject Teacher Save / Edit / Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_type'])) {
    $actionType = $_POST['action_type'];

    // 1. SUBJECT TEACHER HANDLER
    if ($actionType === 'save_subject_teacher') {
        $activeTab = 'subject_teacher';
        $stId = (int)($_POST['st_id'] ?? 0);
        $subId = (int)($_POST['subject_id'] ?? 0);
        $facultyId = (int)($_POST['faculty_user_id'] ?? 0);

        $batchIds = $_POST['batch_ids'] ?? [];
        if (!is_array($batchIds)) {
            $batchIds = !empty($_POST['batch_id']) ? [(int)$_POST['batch_id']] : [];
        }

        if ($subId > 0 && !empty($batchIds) && $facultyId > 0) {
            try {
                if ($stId > 0 && count($batchIds) === 1) {
                    $bId = (int)$batchIds[0];
                    $stmt = $pdo->prepare("UPDATE subject_faculty SET subject_id = ?, batch_id = ?, faculty_user_id = ? WHERE id = ?");
                    $stmt->execute([$subId, $bId, $facultyId, $stId]);
                    $message = "Subject Teacher assignment updated successfully!";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO subject_faculty (subject_id, batch_id, faculty_user_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE faculty_user_id = VALUES(faculty_user_id)");
                    $assignedCount = 0;
                    foreach ($batchIds as $bId) {
                        $bId = (int)$bId;
                        if ($bId > 0) {
                            $stmt->execute([$subId, $bId, $facultyId]);
                            $assignedCount++;
                        }
                    }
                    $message = "Subject Teacher assigned successfully across {$assignedCount} selected batch(es)!";
                }
                logAudit('ASSIGN_SUBJECT_TEACHER', "Assigned faculty #{$facultyId} to subject #{$subId} across " . count($batchIds) . " batch(es)");
                $messageType = "success";
            } catch (Exception $e) {
                $message = "Error assigning Subject Teacher: " . $e->getMessage();
                $messageType = "danger";
            }
        } else {
            $message = "Please complete all fields and select at least one batch for Subject Teacher assignment.";
            $messageType = "danger";
        }
    } elseif ($actionType === 'delete_subject_teacher') {
        $activeTab = 'subject_teacher';
        $delId = (int)($_POST['del_id'] ?? 0);
        if ($delId > 0) {
            $pdo->prepare("DELETE FROM subject_faculty WHERE id = ?")->execute([$delId]);
            logAudit('DELETE_SUBJECT_TEACHER', "Deleted Subject Teacher allocation #{$delId}");
            $message = "Subject Teacher allocation deleted successfully!";
            $messageType = "success";
        }
    }

    // 2. GFM HANDLER
    elseif ($actionType === 'save_gfm') {
        $activeTab = 'gfm';
        ensureGfmRollAllocationsTable($pdo);
        $gfmId = (int)($_POST['gfm_id'] ?? 0);
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $classCode = sanitizeInput($_POST['class_code'] ?? 'FY');
        $semId = (int)($_POST['semester_id'] ?? 0);
        $division = sanitizeInput($_POST['division'] ?? 'C');
        $batchName = sanitizeInput($_POST['batch_name'] ?? '');
        if (empty($batchName) && !empty($division)) {
            $batchName = 'Batch ' . $division . '1';
        }
        $facultyId = (int)($_POST['faculty_user_id'] ?? 0);
        $rollFrom = (int)($_POST['roll_from'] ?? 0);
        $rollTo = (int)($_POST['roll_to'] ?? 0);

        if ($yearId > 0 && !empty($classCode) && $semId > 0 && $facultyId > 0 && $rollFrom > 0 && $rollTo >= $rollFrom) {
            try {
                if ($gfmId > 0) {
                    $stmt = $pdo->prepare("UPDATE gfm_roll_allocations SET academic_year_id = ?, class_code = ?, semester_id = ?, division = ?, batch_name = ?, faculty_user_id = ?, roll_from = ?, roll_to = ? WHERE id = ?");
                    $stmt->execute([$yearId, $classCode, $semId, $division, $batchName, $facultyId, $rollFrom, $rollTo, $gfmId]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO gfm_roll_allocations (academic_year_id, class_code, semester_id, division, batch_name, faculty_user_id, roll_from, roll_to) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$yearId, $classCode, $semId, $division, $batchName, $facultyId, $rollFrom, $rollTo]);
                }

                // Automatically format GFM username as firstname.lastname
                $fUserStmt = $pdo->prepare("SELECT u.id, u.username, u.role_key, sp.name FROM users u LEFT JOIN staff_profiles sp ON u.id = sp.user_id WHERE u.id = ?");
                $fUserStmt->execute([$facultyId]);
                $fUser = $fUserStmt->fetch();
                if ($fUser && !empty($fUser['name'])) {
                    $cleanName = preg_replace('/^(dr|prof|mr|mrs|ms)\.?\s+/i', '', trim($fUser['name']));
                    $cleanName = preg_replace('/[^a-zA-Z0-9\s]/', '', $cleanName);
                    $parts = preg_split('/\s+/', trim($cleanName));
                    $gfmUsername = (count($parts) >= 2) ? strtolower($parts[0] . '.' . end($parts)) : strtolower($parts[0] ?? $fUser['username']);
                    
                    $uUpdate = $pdo->prepare("UPDATE users SET role_key = 'gfm', username = ? WHERE id = ?");
                    $uUpdate->execute([$gfmUsername, $facultyId]);
                }

                logAudit('ASSIGN_GFM', "Assigned GFM #{$facultyId} to {$classCode} Sem #{$semId} (Roll {$rollFrom}-{$rollTo})");
                $message = "Guardian Faculty Member (GFM) assigned successfully to Roll No. {$rollFrom} to {$rollTo}!";
                $messageType = "success";
            } catch (Exception $e) {
                $message = "Error assigning GFM: " . $e->getMessage();
                $messageType = "danger";
            }
        } else {
            $message = "Please complete all fields for GFM assignment. 'Roll Number To' must be greater than or equal to 'Roll Number From'.";
            $messageType = "danger";
        }
    } elseif ($actionType === 'delete_gfm') {
        $activeTab = 'gfm';
        ensureGfmRollAllocationsTable($pdo);
        $delId = (int)($_POST['del_id'] ?? 0);
        if ($delId > 0) {
            $pdo->prepare("DELETE FROM gfm_roll_allocations WHERE id = ?")->execute([$delId]);
            logAudit('DELETE_GFM', "Deleted GFM roll allocation #{$delId}");
            $message = "GFM allocation deleted successfully!";
            $messageType = "success";
        }
    }

    // 3. CLASS TEACHER HANDLER
    elseif ($actionType === 'save_class_teacher') {
        $activeTab = 'class_teacher';
        ensureClassTeacherAllocationsTable($pdo);
        $ctId = (int)($_POST['ct_id'] ?? 0);
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $classCode = sanitizeInput($_POST['class_code'] ?? 'FY');
        $semId = (int)($_POST['semester_id'] ?? 0);
        $division = sanitizeInput($_POST['division'] ?? 'C');
        $facultyId = (int)($_POST['faculty_user_id'] ?? 0);

        if ($yearId > 0 && !empty($classCode) && $semId > 0 && !empty($division) && $facultyId > 0) {
            try {
                if ($ctId > 0) {
                    $stmt = $pdo->prepare("UPDATE class_teacher_allocations SET academic_year_id = ?, class_code = ?, semester_id = ?, division = ?, faculty_user_id = ? WHERE id = ?");
                    $stmt->execute([$yearId, $classCode, $semId, $division, $facultyId, $ctId]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO class_teacher_allocations (academic_year_id, class_code, semester_id, division, faculty_user_id) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$yearId, $classCode, $semId, $division, $facultyId]);
                }

                logAudit('ASSIGN_CLASS_TEACHER', "Assigned Class Teacher #{$facultyId} to {$classCode} Division {$division}");
                $message = "Class Teacher assigned successfully for Division {$division}!";
                $messageType = "success";
            } catch (Exception $e) {
                $message = "Error assigning Class Teacher: " . $e->getMessage();
                $messageType = "danger";
            }
        } else {
            $message = "Please complete all fields for Class Teacher assignment.";
            $messageType = "danger";
        }
    } elseif ($actionType === 'delete_class_teacher') {
        $activeTab = 'class_teacher';
        ensureClassTeacherAllocationsTable($pdo);
        $delId = (int)($_POST['del_id'] ?? 0);
        if ($delId > 0) {
            $pdo->prepare("DELETE FROM class_teacher_allocations WHERE id = ?")->execute([$delId]);
            logAudit('DELETE_CLASS_TEACHER', "Deleted Class Teacher allocation #{$delId}");
            $message = "Class Teacher allocation deleted successfully!";
            $messageType = "success";
        }
    }
}

// Fetch edit records if edit IDs provided in GET
$editStRecord = null;
if (isset($_GET['edit_st'])) {
    $activeTab = 'subject_teacher';
    $eStmt = $pdo->prepare("SELECT sf.*, s.academic_year_id, b.class_code, s.semester_id, b.division FROM subject_faculty sf JOIN subjects s ON sf.subject_id = s.id JOIN batches b ON sf.batch_id = b.id WHERE sf.id = ?");
    $eStmt->execute([(int)$_GET['edit_st']]);
    $editStRecord = $eStmt->fetch();
}

$editGfmRecord = null;
if (isset($_GET['edit_gfm'])) {
    $activeTab = 'gfm';
    $eStmt = $pdo->prepare("SELECT * FROM gfm_allocations WHERE id = ?");
    $eStmt->execute([(int)$_GET['edit_gfm']]);
    $editGfmRecord = $eStmt->fetch();
}

$editCtRecord = null;
if (isset($_GET['edit_ct'])) {
    $activeTab = 'class_teacher';
    $eStmt = $pdo->prepare("SELECT * FROM class_teacher_allocations WHERE id = ?");
    $eStmt->execute([(int)$_GET['edit_ct']]);
    $editCtRecord = $eStmt->fetch();
}
?>

<style>
/* Custom High-Contrast Styling for Staff Management Tabs */
.staff-nav-pills .nav-link {
    color: #334155 !important;
    background-color: #f1f5f9;
    border: 1px solid #cbd5e1;
    font-weight: 600;
    transition: all 0.2s ease-in-out;
}
.staff-nav-pills .nav-link:hover {
    background-color: #e2e8f0;
    color: #0f172a !important;
}
.staff-nav-pills .nav-link.active {
    background-color: #0f172a !important;
    color: #ffffff !important;
    border-color: #0f172a !important;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
}

/* Custom Batch Multi-Select Dropdown Styling */
.custom-batch-dropdown {
    position: relative !important;
}
.custom-batch-dropdown .dropdown-menu {
    position: absolute !important;
    top: 100% !important;
    left: 0 !important;
    transform: none !important;
    margin-top: 4px !important;
    z-index: 1060 !important;
    min-width: 100% !important;
    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.1) !important;
}
.custom-batch-dropdown .batch-item-row {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;
    padding: 6px 12px !important;
    margin: 0 !important;
    border-radius: 6px !important;
    transition: background-color 0.15s ease !important;
    cursor: pointer !important;
}
.custom-batch-dropdown .batch-item-row:hover {
    background-color: #f1f5f9 !important;
}
.custom-batch-dropdown .batch-item-row input[type="checkbox"] {
    margin: 0 !important;
    padding: 0 !important;
    position: static !important;
    float: none !important;
    flex-shrink: 0 !important;
    cursor: pointer !important;
    width: 17px !important;
    height: 17px !important;
}
.custom-batch-dropdown .batch-item-row label {
    margin: 0 !important;
    padding: 0 !important;
    cursor: pointer !important;
    user-select: none !important;
    font-size: 0.875rem !important;
    line-height: 1.3 !important;
}
.pointer {
    cursor: pointer !important;
}
</style>

<div class="container-fluid p-4">
    <!-- Header Banner -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1">
                <i class="bi bi-person-gear me-2"></i> Staff Management &amp; Role Allocation
            </h4>
            <p class="text-muted small mb-0">
                Assign Subject Teachers, GFMs (Group Faculty Mentors), and Class Teachers for academic sessions.
            </p>
        </div>
        <div class="badge bg-oxford px-3 py-2 fs-6">
            <i class="bi bi-shield-check me-1"></i> Admin / HOD Portal
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Navigation Tabs for the 3 Sections on the Same Page -->
    <ul class="nav nav-pills nav-fill mb-4 bg-white p-2 rounded border shadow-sm staff-nav-pills" id="staffTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?php echo ($activeTab === 'subject_teacher') ? 'active' : ''; ?>" id="st-tab" data-bs-toggle="tab" data-bs-target="#st-pane" type="button" role="tab" onclick="setActiveTab('subject_teacher')">
                <i class="bi bi-book-half me-2"></i> Assign Subject Teacher
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?php echo ($activeTab === 'gfm') ? 'active' : ''; ?>" id="gfm-tab" data-bs-toggle="tab" data-bs-target="#gfm-pane" type="button" role="tab" onclick="setActiveTab('gfm')">
                <i class="bi bi-person-heart me-2"></i> Assign GFM
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?php echo ($activeTab === 'class_teacher') ? 'active' : ''; ?>" id="ct-tab" data-bs-toggle="tab" data-bs-target="#ct-pane" type="button" role="tab" onclick="setActiveTab('class_teacher')">
                <i class="bi bi-easel-fill me-2"></i> Assign Class Teacher
            </button>
        </li>
    </ul>

    <div class="tab-content" id="staffTabsContent">

        <!-- ==================== SECTION 1: ASSIGN SUBJECT TEACHER ==================== -->
        <div class="tab-pane fade <?php echo ($activeTab === 'subject_teacher') ? 'show active' : ''; ?>" id="st-pane" role="tabpanel">
            <div class="card-custom p-4 shadow-sm border mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                    <h5 class="fw-bold text-primary mb-0">
                        <i class="bi bi-<?php echo ($editStRecord) ? 'pencil-square' : 'plus-circle'; ?> me-2"></i>
                        <?php echo ($editStRecord) ? 'Edit Subject Teacher Assignment' : 'Assign Subject Teacher'; ?>
                    </h5>
                    <small class="text-muted">Hierarchy: Academic Year &rarr; Class &rarr; Semester &rarr; Division &rarr; Subject &rarr; Batches &rarr; Faculty</small>
                </div>

                <form action="staff_management.php" method="POST">
                    <input type="hidden" name="action_type" value="save_subject_teacher">
                    <input type="hidden" name="st_id" value="<?php echo $editStRecord['id'] ?? 0; ?>">
                    <input type="hidden" name="active_tab" value="subject_teacher">

                    <div class="row g-3">
                        <!-- 1. Academic Year -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Academic Year <span class="text-danger">*</span></label>
                            <select name="academic_year_id" id="st_academic_year_id" class="form-select" onchange="loadStSemesters()" required>
                                <option value="">-- Select Year --</option>
                                <?php foreach ($academicYears as $y): ?>
                                    <option value="<?php echo $y['id']; ?>" <?php echo (isset($editStRecord['academic_year_id']) && $editStRecord['academic_year_id'] == $y['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($y['year_code']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 2. Class -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Class <span class="text-danger">*</span></label>
                            <select name="class_code" id="st_class_code" class="form-select" onchange="loadStSemesters()" required>
                                <option value="FY" <?php echo (isset($editStRecord['class_code']) && $editStRecord['class_code'] === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                                <option value="SY" <?php echo (isset($editStRecord['class_code']) && $editStRecord['class_code'] === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                                <option value="TY" <?php echo (isset($editStRecord['class_code']) && $editStRecord['class_code'] === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                                <option value="BY" <?php echo (isset($editStRecord['class_code']) && $editStRecord['class_code'] === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                            </select>
                        </div>

                        <!-- 3. Semester -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Semester <span class="text-danger">*</span></label>
                            <select name="semester_id" id="st_semester_id" class="form-select" onchange="loadStSubjects()" required>
                                <option value="">-- Select Semester --</option>
                                <?php foreach ($allSemesters as $sm): ?>
                                    <option value="<?php echo $sm['id']; ?>" <?php echo (isset($editStRecord['semester_id']) && $editStRecord['semester_id'] == $sm['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($sm['sem_label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 4. Division -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Division <span class="text-danger">*</span></label>
                            <select name="division" id="st_division" class="form-select" onchange="loadStSubjects(); loadStBatches();" required>
                                <option value="ALL" <?php echo (!isset($editStRecord['division']) || $editStRecord['division'] === 'ALL' || $editStRecord['division'] === '') ? 'selected' : ''; ?>>All Divisions</option>
                                <option value="A" <?php echo (isset($editStRecord['division']) && $editStRecord['division'] === 'A') ? 'selected' : ''; ?>>Division A</option>
                                <option value="B" <?php echo (isset($editStRecord['division']) && $editStRecord['division'] === 'B') ? 'selected' : ''; ?>>Division B</option>
                                <option value="C" <?php echo (isset($editStRecord['division']) && $editStRecord['division'] === 'C') ? 'selected' : ''; ?>>Division C</option>
                                <option value="D" <?php echo (isset($editStRecord['division']) && $editStRecord['division'] === 'D') ? 'selected' : ''; ?>>Division D</option>
                            </select>
                        </div>

                        <!-- 5. Subject -->
                        <div class="col-md-4">
                            <label class="form-label font-weight-bold">Subject <span class="text-danger">*</span></label>
                            <select name="subject_id" id="st_subject_id" class="form-select" onchange="loadStBatches()" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($allSubjects as $sub): ?>
                                    <option value="<?php echo $sub['id']; ?>" <?php echo (isset($editStRecord['subject_id']) && $editStRecord['subject_id'] == $sub['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($sub['subject_name'] . ' (' . $sub['subject_code'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 6. Batches (Multi-Select Dropdown) -->
                        <div class="col-md-4">
                            <label class="form-label font-weight-bold">Batches (Multi-Select Dropdown) <span class="text-danger">*</span></label>
                            <div class="dropdown custom-batch-dropdown">
                                <button class="btn btn-white form-select text-start d-flex justify-content-between align-items-center bg-white shadow-sm border" 
                                        type="button" 
                                        id="st_batch_dropdown_btn" 
                                        data-bs-toggle="dropdown" 
                                        data-bs-auto-close="outside"
                                        aria-expanded="false">
                                    <span id="st_batch_dropdown_label" class="text-truncate me-2 fw-medium text-secondary">
                                        <i class="bi bi-ui-checks me-1 text-primary"></i> Select Batches...
                                    </span>
                                </button>
                                <div class="dropdown-menu w-100 p-2 shadow-lg border-0 rounded-3 mt-1" aria-labelledby="st_batch_dropdown_btn" style="max-height: 280px; overflow-y: auto;">
                                    <div class="border-bottom pb-2 mb-2 d-flex justify-content-between align-items-center px-1">
                                        <div class="batch-item-row">
                                            <input type="checkbox" id="st_batch_select_all" onchange="toggleSelectAllBatches(this)">
                                            <label class="fw-bold text-dark" for="st_batch_select_all">Select All Batches</label>
                                        </div>
                                        <span class="badge bg-primary-soft text-primary border small me-1" id="st_selected_count_badge">0 Selected</span>
                                    </div>
                                    <div id="st_batch_checkbox_list" class="py-1">
                                        <?php if (!empty($allBatches)): ?>
                                            <?php foreach ($allBatches as $b): ?>
                                                <?php $isSel = (isset($editStRecord['batch_id']) && $editStRecord['batch_id'] == $b['id']); ?>
                                                <div class="batch-item-row">
                                                    <input class="st-batch-cb" type="checkbox" value="<?php echo $b['id']; ?>" id="cb_b_<?php echo $b['id']; ?>" <?php echo $isSel ? 'checked' : ''; ?> onchange="syncBatchSelection()">
                                                    <label for="cb_b_<?php echo $b['id']; ?>">
                                                        <strong><?php echo htmlspecialchars($b['batch_name']); ?></strong> <span class="text-muted">(Div <?php echo htmlspecialchars($b['division']); ?>)</span>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="text-muted small p-2 text-center">No batches found</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <!-- Hidden select element that preserves form post compatibility for batch_ids[] -->
                            <select name="batch_ids[]" id="st_batch_id" class="d-none" multiple required>
                                <?php foreach ($allBatches as $b): ?>
                                    <?php $isSel = (isset($editStRecord['batch_id']) && $editStRecord['batch_id'] == $b['id']); ?>
                                    <option value="<?php echo $b['id']; ?>" <?php echo $isSel ? 'selected' : ''; ?>><?php echo htmlspecialchars($b['batch_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted d-block mt-1 fs-7"><i class="bi bi-info-circle me-1"></i> Click dropdown to check/uncheck multiple batches</small>
                        </div>

                        <!-- 7. Faculty Member -->
                        <div class="col-md-5">
                            <label class="form-label font-weight-bold">Select Faculty (Subject Teacher) <span class="text-danger">*</span></label>
                            <select name="faculty_user_id" id="st_faculty_user_id" class="form-select" required>
                                <option value="">-- Select Faculty Member --</option>
                                <?php foreach ($facultyMembers as $f): ?>
                                    <option value="<?php echo $f['id']; ?>" <?php echo (isset($editStRecord['faculty_user_id']) && $editStRecord['faculty_user_id'] == $f['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(($f['name'] ?: $f['username']) . ' (' . strtoupper($f['role_key']) . ' - ' . ($f['emp_id'] ?: 'EMP') . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Submit Button -->
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-oxford w-100 py-2 fw-bold">
                                <i class="bi bi-check-circle me-1"></i> Save Subject Teacher
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Subject Teacher Data Table with AJAX Pagination -->
            <div class="card-custom p-4 shadow-sm border">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-primary mb-0"><i class="bi bi-list-task me-2"></i> Current Subject Teacher Assignments</h5>
                    <small class="text-muted" id="st_count_badge">Loading allocations...</small>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Academic Year</th>
                                <th>Class</th>
                                <th>Semester</th>
                                <th>Subject</th>
                                <th>Division</th>
                                <th>Batch</th>
                                <th>Assigned Faculty</th>
                                <th>Emp ID</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="st_table_body">
                            <tr><td colspan="10" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading Subject Teacher assignments...</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- AJAX Pagination Container -->
                <div id="st_pagination_container"></div>
            </div>
        </div>

        <!-- ==================== SECTION 2: ASSIGN GFM ==================== -->
        <div class="tab-pane fade <?php echo ($activeTab === 'gfm') ? 'show active' : ''; ?>" id="gfm-pane" role="tabpanel">
            <div class="card-custom p-4 shadow-sm border mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                    <h5 class="fw-bold text-primary mb-0">
                        <i class="bi bi-<?php echo ($editGfmRecord) ? 'pencil-square' : 'plus-circle'; ?> me-2"></i>
                        <?php echo ($editGfmRecord) ? 'Edit GFM Assignment' : 'Assign GFM (Group Faculty Mentor)'; ?>
                    </h5>
                    <small class="text-muted">Hierarchy: Academic Year &rarr; Class &rarr; Semester &rarr; GFM Faculty &rarr; Roll Range</small>
                </div>

                <form action="staff_management.php" method="POST">
                    <input type="hidden" name="action_type" value="save_gfm">
                    <input type="hidden" name="gfm_id" value="<?php echo $editGfmRecord['id'] ?? 0; ?>">
                    <input type="hidden" name="active_tab" value="gfm">

                    <div class="row g-3">
                        <!-- 1. Academic Year -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Academic Year <span class="text-danger">*</span></label>
                            <select name="academic_year_id" id="gfm_academic_year_id" class="form-select" required>
                                <option value="">-- Academic Year --</option>
                                <?php foreach ($academicYears as $y): ?>
                                    <option value="<?php echo $y['id']; ?>" <?php echo (isset($editGfmRecord['academic_year_id']) && $editGfmRecord['academic_year_id'] == $y['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($y['year_code']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 2. Class -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Class <span class="text-danger">*</span></label>
                            <select name="class_code" id="gfm_class_code" class="form-select" required>
                                <option value="FY" <?php echo (isset($editGfmRecord['class_code']) && $editGfmRecord['class_code'] === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                                <option value="SY" <?php echo (isset($editGfmRecord['class_code']) && $editGfmRecord['class_code'] === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                                <option value="TY" <?php echo (isset($editGfmRecord['class_code']) && $editGfmRecord['class_code'] === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                                <option value="BY" <?php echo (isset($editGfmRecord['class_code']) && $editGfmRecord['class_code'] === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                            </select>
                        </div>

                        <!-- 3. Semester -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Semester <span class="text-danger">*</span></label>
                            <select name="semester_id" id="gfm_semester_id" class="form-select" required>
                                <option value="">-- Semester --</option>
                                <?php foreach ($allSemesters as $sm): ?>
                                    <option value="<?php echo $sm['id']; ?>" <?php echo (isset($editGfmRecord['semester_id']) && $editGfmRecord['semester_id'] == $sm['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($sm['sem_label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 4. Division -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Division <span class="text-danger">*</span></label>
                            <select name="division" id="gfm_division" class="form-select" required>
                                <option value="A" <?php echo (isset($editGfmRecord['division']) && $editGfmRecord['division'] === 'A') ? 'selected' : ''; ?>>Division A</option>
                                <option value="B" <?php echo (isset($editGfmRecord['division']) && $editGfmRecord['division'] === 'B') ? 'selected' : ''; ?>>Division B</option>
                                <option value="C" <?php echo (!isset($editGfmRecord['division']) || $editGfmRecord['division'] === 'C') ? 'selected' : ''; ?>>Division C</option>
                                <option value="D" <?php echo (isset($editGfmRecord['division']) && $editGfmRecord['division'] === 'D') ? 'selected' : ''; ?>>Division D</option>
                            </select>
                        </div>

                        <!-- 4.5 Batch Name -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Batch Name</label>
                            <select name="batch_name" id="gfm_batch_name" class="form-select">
                                <option value="">-- Batch Name --</option>
                                <?php 
                                $batchOptions = ['Batch C1', 'Batch C2', 'Batch C3', 'Batch C4', 'Batch A1', 'Batch A2', 'Batch A3', 'Batch B1', 'Batch B2', 'Batch B3', 'Batch D1', 'Batch D2'];
                                foreach ($batchOptions as $bo): 
                                ?>
                                    <option value="<?php echo $bo; ?>" <?php echo (isset($editGfmRecord['batch_name']) && $editGfmRecord['batch_name'] === $bo) ? 'selected' : ''; ?>>
                                        <?php echo $bo; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 5. GFM Faculty -->
                        <div class="col-md-4">
                            <label class="form-label font-weight-bold">GFM Faculty <span class="text-danger">*</span></label>
                            <select name="faculty_user_id" id="gfm_faculty_user_id" class="form-select" required>
                                <option value="">-- Select GFM Faculty --</option>
                                <?php foreach ($facultyMembers as $f): ?>
                                    <option value="<?php echo $f['id']; ?>" <?php echo (isset($editGfmRecord['faculty_user_id']) && $editGfmRecord['faculty_user_id'] == $f['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(($f['name'] ?: $f['username']) . ' (' . strtoupper($f['role_key']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 6. Roll Number Range -->
                        <div class="col-md-12">
                            <label class="form-label font-weight-bold">Roll Range (From - To) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" name="roll_from" class="form-control" placeholder="From (e.g. 1)" value="<?php echo $editGfmRecord['roll_from'] ?? '1'; ?>" min="1" required>
                                <span class="input-group-text bg-light text-muted">to</span>
                                <input type="number" name="roll_to" class="form-control" placeholder="To (e.g. 30)" value="<?php echo $editGfmRecord['roll_to'] ?? '30'; ?>" min="1" required>
                            </div>
                        </div>

                        <div class="col-md-12 text-end">
                            <button type="submit" class="btn btn-oxford px-4 py-2 fw-bold">
                                <i class="bi bi-check-circle me-1"></i> Save GFM Assignment
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- GFM Data Table with AJAX Pagination -->
            <div class="card-custom p-4 shadow-sm border">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-primary mb-0"><i class="bi bi-list-task me-2"></i> Current GFM Allocations</h5>
                    <small class="text-muted" id="gfm_count_badge">Loading allocations...</small>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Academic Year</th>
                                <th>Class</th>
                                <th>Semester</th>
                                <th>Division</th>
                                <th>Batch Name</th>
                                <th>Assigned Roll Range</th>
                                <th>Assigned GFM</th>
                                <th>Emp ID</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="gfm_table_body">
                            <tr><td colspan="9" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading GFM assignments...</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- AJAX Pagination Container -->
                <div id="gfm_pagination_container"></div>
            </div>
        </div>

        <!-- ==================== SECTION 3: ASSIGN CLASS TEACHER ==================== -->
        <div class="tab-pane fade <?php echo ($activeTab === 'class_teacher') ? 'show active' : ''; ?>" id="ct-pane" role="tabpanel">
            <div class="card-custom p-4 shadow-sm border mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
                    <h5 class="fw-bold text-primary mb-0">
                        <i class="bi bi-<?php echo ($editCtRecord) ? 'pencil-square' : 'plus-circle'; ?> me-2"></i>
                        <?php echo ($editCtRecord) ? 'Edit Class Teacher Assignment' : 'Assign Class Teacher'; ?>
                    </h5>
                    <small class="text-muted">Hierarchy: Academic Year &rarr; Class &rarr; Semester &rarr; Division &rarr; Faculty</small>
                </div>

                <form action="staff_management.php" method="POST">
                    <input type="hidden" name="action_type" value="save_class_teacher">
                    <input type="hidden" name="ct_id" value="<?php echo $editCtRecord['id'] ?? 0; ?>">
                    <input type="hidden" name="active_tab" value="class_teacher">

                    <div class="row g-3">
                        <!-- 1. Academic Year -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Academic Year <span class="text-danger">*</span></label>
                            <select name="academic_year_id" id="ct_academic_year_id" class="form-select" required>
                                <option value="">-- Select Year --</option>
                                <?php foreach ($academicYears as $y): ?>
                                    <option value="<?php echo $y['id']; ?>" <?php echo (isset($editCtRecord['academic_year_id']) && $editCtRecord['academic_year_id'] == $y['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($y['year_code']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 2. Class -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Class <span class="text-danger">*</span></label>
                            <select name="class_code" id="ct_class_code" class="form-select" required>
                                <option value="FY" <?php echo (isset($editCtRecord['class_code']) && $editCtRecord['class_code'] === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                                <option value="SY" <?php echo (isset($editCtRecord['class_code']) && $editCtRecord['class_code'] === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                                <option value="TY" <?php echo (isset($editCtRecord['class_code']) && $editCtRecord['class_code'] === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                                <option value="BY" <?php echo (isset($editCtRecord['class_code']) && $editCtRecord['class_code'] === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                            </select>
                        </div>

                        <!-- 3. Semester -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Semester <span class="text-danger">*</span></label>
                            <select name="semester_id" id="ct_semester_id" class="form-select" required>
                                <option value="">-- Select Semester --</option>
                                <?php foreach ($allSemesters as $sm): ?>
                                    <option value="<?php echo $sm['id']; ?>" <?php echo (isset($editCtRecord['semester_id']) && $editCtRecord['semester_id'] == $sm['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($sm['sem_label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 4. Division -->
                        <div class="col-md-2">
                            <label class="form-label font-weight-bold">Division <span class="text-danger">*</span></label>
                            <select name="division" id="ct_division" class="form-select" required>
                                <option value="C" <?php echo (isset($editCtRecord['division']) && $editCtRecord['division'] === 'C') ? 'selected' : ''; ?>>Division C</option>
                                <option value="A" <?php echo (isset($editCtRecord['division']) && $editCtRecord['division'] === 'A') ? 'selected' : ''; ?>>Division A</option>
                                <option value="B" <?php echo (isset($editCtRecord['division']) && $editCtRecord['division'] === 'B') ? 'selected' : ''; ?>>Division B</option>
                                <option value="D" <?php echo (isset($editCtRecord['division']) && $editCtRecord['division'] === 'D') ? 'selected' : ''; ?>>Division D</option>
                            </select>
                        </div>

                        <!-- 5. Class Teacher Faculty -->
                        <div class="col-md-4">
                            <label class="form-label font-weight-bold">Class Teacher <span class="text-danger">*</span></label>
                            <select name="faculty_user_id" id="ct_faculty_user_id" class="form-select" required>
                                <option value="">-- Select Faculty Member --</option>
                                <?php foreach ($facultyMembers as $f): ?>
                                    <option value="<?php echo $f['id']; ?>" <?php echo (isset($editCtRecord['faculty_user_id']) && $editCtRecord['faculty_user_id'] == $f['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(($f['name'] ?: $f['username']) . ' (' . strtoupper($f['role_key']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-12 text-end">
                            <button type="submit" class="btn btn-oxford px-4 py-2 fw-bold">
                                <i class="bi bi-check-circle me-1"></i> Save Class Teacher
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Class Teacher Data Table with AJAX Pagination -->
            <div class="card-custom p-4 shadow-sm border">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-primary mb-0"><i class="bi bi-list-task me-2"></i> Current Class Teacher Allocations</h5>
                    <small class="text-muted" id="ct_count_badge">Loading allocations...</small>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Academic Year</th>
                                <th>Class</th>
                                <th>Semester</th>
                                <th>Division</th>
                                <th>Assigned Class Teacher</th>
                                <th>Emp ID</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="ct_table_body">
                            <tr><td colspan="8" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading Class Teacher assignments...</td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- AJAX Pagination Container -->
                <div id="ct_pagination_container"></div>
            </div>
        </div>

    </div>
</div>

<script>
function setActiveTab(tabName) {
    let url = new URL(window.location.href);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url);
}

// AJAX Pagination Loader function
function loadAllocationsPage(type, page) {
    let tbodyId = '';
    let pagContainerId = '';
    let countBadgeId = '';

    if (type === 'subject_teacher') {
        tbodyId = 'st_table_body';
        pagContainerId = 'st_pagination_container';
        countBadgeId = 'st_count_badge';
    } else if (type === 'gfm') {
        tbodyId = 'gfm_table_body';
        pagContainerId = 'gfm_pagination_container';
        countBadgeId = 'gfm_count_badge';
    } else if (type === 'class_teacher') {
        tbodyId = 'ct_table_body';
        pagContainerId = 'ct_pagination_container';
        countBadgeId = 'ct_count_badge';
    }

    fetch(`../../api/get_staff_allocations.php?type=${type}&page=${page}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                document.getElementById(tbodyId).innerHTML = data.html_rows;
                document.getElementById(pagContainerId).innerHTML = data.html_pagination;
                if (document.getElementById(countBadgeId)) {
                    document.getElementById(countBadgeId).textContent = `Total Records: ${data.total_records}`;
                }
            }
        })
        .catch(err => console.error("Error loading allocations page:", err));
}

// Dynamic Dropdowns Javascript logic
function loadStSemesters() {
    let yearId = document.getElementById('st_academic_year_id').value;
    let classCode = document.getElementById('st_class_code').value;
    if (!classCode) return;
    
    fetch(`../../api/get_options.php?action=get_semesters&year_id=${yearId}&class_code=${classCode}`)
        .then(r => r.json())
        .then(data => {
            let sel = document.getElementById('st_semester_id');
            sel.innerHTML = '<option value="">-- Select Semester --</option>';
            data.forEach(item => {
                sel.innerHTML += `<option value="${item.id}">${item.sem_label}</option>`;
            });
            loadStSubjects();
        });
}

function loadStSubjects() {
    let yearId = document.getElementById('st_academic_year_id') ? document.getElementById('st_academic_year_id').value : '';
    let classCode = document.getElementById('st_class_code') ? document.getElementById('st_class_code').value : '';
    let semId = document.getElementById('st_semester_id') ? document.getElementById('st_semester_id').value : '';
    let division = document.getElementById('st_division') ? document.getElementById('st_division').value : '';
    
    fetch(`../../api/get_options.php?action=get_subjects&year_id=${yearId}&sem_id=${semId}&class_code=${classCode}&division=${division}`)
        .then(r => r.json())
        .then(data => {
            let sel = document.getElementById('st_subject_id');
            if (!sel) return;
            let currentVal = sel.value;
            sel.innerHTML = '<option value="">-- Select Subject --</option>';
            data.forEach(item => {
                let selectedAttr = (item.id == currentVal) ? 'selected' : '';
                sel.innerHTML += `<option value="${item.id}" ${selectedAttr}>${item.subject_name} (${item.subject_code})</option>`;
            });
            loadStBatches();
        })
        .catch(err => console.error("Error loading subject options:", err));
}

function loadStBatches() {
    let yearId = document.getElementById('st_academic_year_id') ? document.getElementById('st_academic_year_id').value : '';
    let classCode = document.getElementById('st_class_code') ? document.getElementById('st_class_code').value : '';
    let semId = document.getElementById('st_semester_id') ? document.getElementById('st_semester_id').value : '';
    let division = document.getElementById('st_division') ? document.getElementById('st_division').value : '';
    let subjectId = document.getElementById('st_subject_id') ? document.getElementById('st_subject_id').value : '';

    fetch(`../../api/get_options.php?action=get_batches&year_id=${yearId}&class_code=${classCode}&sem_id=${semId}&division=${division}&subject_id=${subjectId}`)
        .then(r => r.json())
        .then(data => {
            let listContainer = document.getElementById('st_batch_checkbox_list');
            let hiddenSelect = document.getElementById('st_batch_id');
            
            if (!listContainer || !hiddenSelect) return;

            listContainer.innerHTML = '';
            hiddenSelect.innerHTML = '';

            if (data && data.length > 0) {
                data.forEach(item => {
                    listContainer.innerHTML += `
                        <div class="batch-item-row">
                            <input class="st-batch-cb" type="checkbox" value="${item.id}" id="cb_b_${item.id}" onchange="syncBatchSelection()">
                            <label for="cb_b_${item.id}">
                                <strong>${item.batch_name}</strong> <span class="text-muted">(Div ${item.division})</span>
                            </label>
                        </div>
                    `;
                    hiddenSelect.innerHTML += `<option value="${item.id}">${item.batch_name}</option>`;
                });
            } else {
                listContainer.innerHTML = `<div class="text-warning small p-2 text-center"><i class="bi bi-exclamation-circle me-1"></i> No batches found for selected Subject, Class & Division</div>`;
            }
            syncBatchSelection();
        })
        .catch(err => console.error("Error loading batch options:", err));
}

function toggleSelectAllBatches(selectAllCb) {
    let checkboxes = document.querySelectorAll('.st-batch-cb');
    checkboxes.forEach(cb => {
        cb.checked = selectAllCb.checked;
    });
    syncBatchSelection();
}

function syncBatchSelection() {
    let checkboxes = document.querySelectorAll('.st-batch-cb');
    let hiddenSelect = document.getElementById('st_batch_id');
    let labelElem = document.getElementById('st_batch_dropdown_label');
    let badgeElem = document.getElementById('st_selected_count_badge');
    let selectAllCb = document.getElementById('st_batch_select_all');

    let selectedVals = [];
    let selectedNames = [];

    checkboxes.forEach(cb => {
        if (cb.checked) {
            selectedVals.push(cb.value);
            let strongElem = cb.nextElementSibling ? cb.nextElementSibling.querySelector('strong') : null;
            let labelText = strongElem ? strongElem.textContent : cb.value;
            selectedNames.push(labelText);
        }
    });

    if (hiddenSelect) {
        Array.from(hiddenSelect.options).forEach(opt => {
            opt.selected = selectedVals.includes(opt.value);
        });
    }

    if (selectAllCb && checkboxes.length > 0) {
        selectAllCb.checked = (selectedVals.length === checkboxes.length);
        selectAllCb.indeterminate = (selectedVals.length > 0 && selectedVals.length < checkboxes.length);
    }

    if (badgeElem) {
        badgeElem.textContent = `${selectedVals.length} Selected`;
    }

    if (labelElem) {
        if (selectedVals.length === 0) {
            labelElem.innerHTML = `<i class="bi bi-ui-checks me-1 text-primary"></i> Select Batches...`;
            labelElem.classList.add('text-secondary');
        } else if (selectedVals.length === 1) {
            labelElem.innerHTML = `<i class="bi bi-check2-square me-1 text-success fw-bold"></i> ${selectedNames[0]}`;
            labelElem.classList.remove('text-secondary');
        } else if (selectedVals.length === checkboxes.length) {
            labelElem.innerHTML = `<i class="bi bi-check2-all me-1 text-success fw-bold"></i> All Batches Selected (${selectedVals.length})`;
            labelElem.classList.remove('text-secondary');
        } else {
            labelElem.innerHTML = `<i class="bi bi-check2-square me-1 text-success fw-bold"></i> ${selectedNames.join(', ')} (${selectedVals.length})`;
            labelElem.classList.remove('text-secondary');
        }
    }
}

function loadGfmBatches() {
    let yearId = document.getElementById('gfm_academic_year_id').value;
    let classCode = document.getElementById('gfm_class_code').value;

    fetch(`../../api/get_options.php?action=get_batches&year_id=${yearId}&class_code=${classCode}`)
        .then(r => r.json())
        .then(data => {
            let sel = document.getElementById('gfm_batch_id');
            if (sel) {
                sel.innerHTML = '<option value="">-- Select Batch --</option>';
                data.forEach(item => {
                    sel.innerHTML += `<option value="${item.id}">${item.batch_name} (Div ${item.division})</option>`;
                });
            }
        });
}

function loadCtSemesters() {
    let yearId = document.getElementById('ct_academic_year_id').value;
    let classCode = document.getElementById('ct_class_code').value;

    fetch(`../../api/get_options.php?action=get_semesters&year_id=${yearId}&class_code=${classCode}`)
        .then(r => r.json())
        .then(data => {
            let sel = document.getElementById('ct_semester_id');
            if (sel) {
                sel.innerHTML = '<option value="">-- Select Semester --</option>';
                data.forEach(item => {
                    sel.innerHTML += `<option value="${item.id}">${item.sem_label}</option>`;
                });
                loadCtBatches();
            }
        });
}

function loadCtBatches() {
    let yearId = document.getElementById('ct_academic_year_id').value;
    let classCode = document.getElementById('ct_class_code').value;
    let semId = document.getElementById('ct_semester_id').value;

    fetch(`../../api/get_options.php?action=get_batches&year_id=${yearId}&class_code=${classCode}&sem_id=${semId}`)
        .then(r => r.json())
        .then(data => {
            let sel = document.getElementById('ct_batch_id');
            if (sel) {
                sel.innerHTML = '<option value="">-- Select Batch --</option>';
                data.forEach(item => {
                    sel.innerHTML += `<option value="${item.id}">${item.batch_name} (Div ${item.division})</option>`;
                });
            }
        });
}

// Initial load on page ready
document.addEventListener('DOMContentLoaded', function() {
    loadAllocationsPage('subject_teacher', 1);
    loadAllocationsPage('gfm', 1);
    loadAllocationsPage('class_teacher', 1);
    syncBatchSelection();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
