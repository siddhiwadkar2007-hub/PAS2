<?php
$pageTitle = "Manage Batches - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();
$message = '';
$messageType = '';

$editBatch = null;
$editBatchId = (int)($_GET['edit'] ?? 0);
$deleteBatchId = (int)($_POST['delete_batch_id'] ?? 0);

$yearId = (int)($_GET['academic_year_id'] ?? $_POST['academic_year_id'] ?? 0);
$classCode = sanitizeInput($_GET['class_code'] ?? $_POST['class_code'] ?? 'FY');
$semId = (int)($_GET['semester_id'] ?? $_POST['semester_id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
$batchName = sanitizeInput($_GET['batch_name'] ?? $_POST['batch_name'] ?? '');
$fetchStudents = isset($_GET['fetch_students']) || isset($_POST['fetch_students']);

// Handle Delete Batch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if ($deleteBatchId > 0) {
        try {
            $pdo->prepare("UPDATE students SET batch_id = NULL WHERE batch_id = ?")->execute([$deleteBatchId]);
            $pdo->prepare("DELETE FROM batches WHERE id = ?")->execute([$deleteBatchId]);
            
            logAudit('DELETE_BATCH', "Deleted Batch ID #{$deleteBatchId}");
            $message = "Batch deleted successfully!";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Error deleting batch: " . $e->getMessage();
            $messageType = "danger";
        }
    }
}

// Handle Save (Create / Edit) Batch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action']) && $_POST['action'] === 'save' || isset($_POST['save_batch']))) {
    $bId = (int)($_POST['batch_id'] ?? 0);
    $batchName = sanitizeInput($_POST['batch_name'] ?? '');
    $divisionRaw = sanitizeInput($_POST['division'] ?? 'C');
    $division = str_replace('Division ', '', trim($divisionRaw));
    if (empty($division)) { $division = 'C'; }
    $selectedRollNos = $_POST['selected_roll_nos'] ?? [];

    // Fallbacks for missing parameters
    if ($yearId <= 0) { $yearId = 1; }
    if ($semId <= 0) {
        $semDefaults = ['FY' => 1, 'SY' => 3, 'TY' => 5, 'BY' => 7];
        $semId = $semDefaults[$classCode] ?? 1;
    }
    if (empty($batchName)) {
        $batchName = 'Batch-' . $division . '1';
    }

    if (!empty($batchName) && $yearId > 0 && $semId > 0) {
        try {
            $pdo->beginTransaction();

            $subQueryStr = "SELECT id FROM subjects WHERE 1=1";
            $subQueryParams = [];
            if ($yearId > 0) { $subQueryStr .= " AND (academic_year_id = ? OR academic_year_id IS NULL OR academic_year_id = 0)"; $subQueryParams[] = $yearId; }
            if ($semId > 0) { $subQueryStr .= " AND (semester_id = ? OR semester_id IS NULL OR semester_id = 0)"; $subQueryParams[] = $semId; }
            $subQuery = $pdo->prepare($subQueryStr);
            $subQuery->execute($subQueryParams);
            $targetSubjectIds = $subQuery->fetchAll(PDO::FETCH_COLUMN);

            if (empty($targetSubjectIds)) {
                // Fetch first valid subject_id to satisfy MySQL Foreign Key Constraint
                $firstSubId = $pdo->query("SELECT id FROM subjects ORDER BY id ASC LIMIT 1")->fetchColumn();
                if ($firstSubId) {
                    $targetSubjectIds = [(int)$firstSubId];
                }
            }

            if (!empty($targetSubjectIds)) {
                $createdCount = 0;
                $createdBatchIds = [];
                foreach ($targetSubjectIds as $tSubId) {
                    $tSubId = (int)$tSubId;

                    $chk = $pdo->prepare("SELECT id FROM batches WHERE batch_name = ? AND division = ? AND academic_year_id = ? AND semester_id = ? AND subject_id = ?");
                    $chk->execute([$batchName, $division, $yearId, $semId, $tSubId]);
                    $curBatchId = $chk->fetchColumn();

                    if ($curBatchId) {
                        $stmt = $pdo->prepare("UPDATE batches SET batch_name = ?, division = ?, class_code = ?, academic_year_id = ?, semester_id = ?, subject_id = ? WHERE id = ?");
                        $stmt->execute([$batchName, $division, $classCode, $yearId, $semId, $tSubId, $curBatchId]);
                        $batchId = $curBatchId;
                    } else if ($bId > 0 && count($targetSubjectIds) === 1) {
                        $stmt = $pdo->prepare("UPDATE batches SET batch_name = ?, division = ?, class_code = ?, academic_year_id = ?, semester_id = ?, subject_id = ? WHERE id = ?");
                        $stmt->execute([$batchName, $division, $classCode, $yearId, $semId, $tSubId, $bId]);
                        $batchId = $bId;
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO batches (batch_name, division, class_code, academic_year_id, semester_id, subject_id) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$batchName, $division, $classCode, $yearId, $semId, $tSubId]);
                        $batchId = $pdo->lastInsertId();
                    }

                    $createdBatchIds[] = $batchId;
                    $createdCount++;
                }

                if (!empty($selectedRollNos) && !empty($createdBatchIds)) {
                    $inQuery = implode(',', array_fill(0, count($selectedRollNos), '?'));
                    foreach ($createdBatchIds as $pBatchId) {
                        $stStmt = $pdo->prepare("UPDATE students SET batch_id = ? WHERE roll_no IN ($inQuery)");
                        $stStmt->execute(array_merge([$pBatchId], $selectedRollNos));
                    }
                }

                $pdo->commit();
                logAudit('MANAGE_BATCH', "Saved batch {$batchName} with " . count($selectedRollNos) . " students across {$createdCount} subject(s)");
                $message = "Batch '{$batchName}' saved successfully for Division {$division} across {$createdCount} subject(s)!";
                $messageType = "success";
                $editBatchId = 0;
            } else {
                $pdo->rollBack();
                $message = "No subjects found in system to associate batch with. Please add a subject first.";
                $messageType = "warning";
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = "Error saving batch: " . $e->getMessage();
            $messageType = "danger";
        }
    } else {
        $message = "Please select Academic Year, Class, Semester, Subject, and Batch Name.";
        $messageType = "danger";
    }
}

// Fetch Batch data if editing
if ($editBatchId > 0) {
    $eStmt = $pdo->prepare("SELECT * FROM batches WHERE id = ?");
    $eStmt->execute([$editBatchId]);
    $editBatch = $eStmt->fetch();
    if ($editBatch) {
        $yearId = (int)($_GET['academic_year_id'] ?? $_POST['academic_year_id'] ?? $editBatch['academic_year_id']);
        $classCode = sanitizeInput($_GET['class_code'] ?? $_POST['class_code'] ?? ($editBatch['class_code'] ?? 'FY'));
        $semId = (int)($_GET['semester_id'] ?? $_POST['semester_id'] ?? $editBatch['semester_id']);
        $subjectId = (int)($_GET['subject_id'] ?? $_POST['subject_id'] ?? $editBatch['subject_id']);
        $batchName = sanitizeInput($_GET['batch_name'] ?? $_POST['batch_name'] ?? $editBatch['batch_name']);
        $division = sanitizeInput($_GET['division'] ?? $_POST['division'] ?? $editBatch['division']);
        $fetchStudents = true;
    }

    $assignedRollsStmt = $pdo->prepare("
        SELECT DISTINCT s.roll_no 
        FROM students s 
        WHERE s.batch_id = ? 
           OR s.batch_id IN (
               SELECT id FROM batches 
               WHERE batch_name = ? AND division = ? AND class_code = ? AND academic_year_id = ? AND semester_id = ?
           )
    ");
    $assignedRollsStmt->execute([
        $editBatchId,
        $editBatch['batch_name'],
        $editBatch['division'],
        $editBatch['class_code'],
        $editBatch['academic_year_id'],
        $editBatch['semester_id']
    ]);
    $assignedRollNos = $assignedRollsStmt->fetchAll(PDO::FETCH_COLUMN);
} else {
    $assignedRollNos = [];
    $division = sanitizeInput($_GET['division'] ?? $_POST['division'] ?? 'B');
}

// Fetch reference data
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();

$subjectsQuery = "SELECT * FROM subjects WHERE 1=1";
$subParams = [];
if ($yearId > 0) { $subjectsQuery .= " AND academic_year_id = ?"; $subParams[] = $yearId; }
if ($semId > 0) { $subjectsQuery .= " AND semester_id = ?"; $subParams[] = $semId; }
$subjectsQuery .= " ORDER BY subject_name ASC";
$subStmt = $pdo->prepare($subjectsQuery);
$subStmt->execute($subParams);
$subjects = $subStmt->fetchAll();
if (empty($subjects)) {
    $subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
}

// Fetch students for Create Batch and Edit Batch views
$filteredStudents = [];

$divClean = str_replace('Division ', '', trim($division)); // e.g. 'C'
$divFull = 'Division ' . $divClean; // e.g. 'Division C'

// 1. Primary Query matching Division and Academic Year
$stSql = "SELECT id, roll_no, name, prn, batch_id FROM students WHERE (division = ? OR division = ? OR division = ? OR division IS NULL OR division = '')";
$stParams = [$division, $divClean, $divFull];

if ($yearId > 0) {
    $stSql .= " AND (academic_year_id = ? OR academic_year_id IS NULL OR academic_year_id = 0)";
    $stParams[] = $yearId;
}
$stSql .= " ORDER BY CAST(roll_no AS UNSIGNED) ASC, roll_no ASC";

$stQuery = $pdo->prepare($stSql);
$stQuery->execute($stParams);
$filteredStudents = $stQuery->fetchAll(PDO::FETCH_ASSOC);

// 2. Fallback: Query by Division alone if empty
if (empty($filteredStudents) && !empty($division) && $division !== 'ALL') {
    $stQuery = $pdo->prepare("SELECT id, roll_no, name, prn, batch_id FROM students WHERE division = ? OR division = ? OR division = ? ORDER BY CAST(roll_no AS UNSIGNED) ASC, roll_no ASC");
    $stQuery->execute([$division, $divClean, $divFull]);
    $filteredStudents = $stQuery->fetchAll(PDO::FETCH_ASSOC);
}

// 3. Ultimate Fallback: Fetch all students if division filter still yields 0
if (empty($filteredStudents)) {
    $stQuery = $pdo->query("SELECT id, roll_no, name, prn, batch_id FROM students ORDER BY CAST(roll_no AS UNSIGNED) ASC, roll_no ASC")->fetchAll(PDO::FETCH_ASSOC);
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-diagram-3 me-2"></i> Manage Batches</h4>
            <p class="text-muted small mb-0">Select Academic Year &rarr; Class &rarr; Semester &rarr; Subject &rarr; Division &rarr; Batch Name &rarr; Fetch Students to assign roll numbers</p>
        </div>
        <div>
            <a href="<?php echo BASE_URL; ?>modules/practical_management/edit_batches.php" class="btn btn-outline-primary fw-bold">
                <i class="bi bi-pencil-square me-1"></i> Edit Batches
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center mb-4">
        <!-- Form Column taking full focused layout without preview list -->
        <div class="col-lg-9 col-xl-8">
            <div class="card-custom p-4 shadow-sm border">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-primary mb-0">
                        <i class="bi bi-<?php echo ($editBatch) ? 'pencil-square' : 'plus-circle'; ?> me-2"></i>
                        <?php echo ($editBatch) ? 'Edit Batch' : 'Create New Batch'; ?>
                    </h5>
                    <?php if ($editBatch): ?>
                        <a href="manage_batches.php" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
                    <?php endif; ?>
                </div>

                <form action="manage_batches.php" method="POST" id="batchForm">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="save_batch" value="1">
                    <?php if ($editBatch): ?>
                        <input type="hidden" name="batch_id" value="<?php echo $editBatch['id']; ?>">
                    <?php endif; ?>

                    <style>
                        #studentSelectionModal {
                            z-index: 1065 !important;
                        }
                        .modal-backdrop {
                            z-index: 1055 !important;
                        }
                        .student-select-card {
                            cursor: pointer !important;
                            user-select: none;
                            transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
                        }
                        .student-select-card:hover {
                            transform: translateY(-3px);
                            border-color: #0d6efd !important;
                            box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.25) !important;
                        }
                        .student-select-card.selected-card {
                            border: 2px solid #0d6efd !important;
                            background-color: #e7f1ff !important;
                        }
                    </style>

                    <div class="row g-3 mb-3">
                        <!-- Academic Year -->
                        <div class="col-md-4">
                            <label for="academic_year_id" class="form-label font-weight-bold">Academic Year <span class="text-danger">*</span></label>
                            <select name="academic_year_id" id="academic_year_id" class="form-select" onchange="filterSemestersByClass()" required>
                                <option value="">-- Academic Year --</option>
                                <?php foreach ($years as $y): ?>
                                    <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($y['year_code']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Class (FY / SY / TY / BY) -->
                        <div class="col-md-4">
                            <label for="class_code" class="form-label font-weight-bold">Class <span class="text-danger">*</span></label>
                            <select name="class_code" id="class_code" class="form-select" onchange="filterSemestersByClass()" required>
                                <option value="FY" <?php echo ($classCode === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                                <option value="SY" <?php echo ($classCode === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                                <option value="TY" <?php echo ($classCode === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                                <option value="BY" <?php echo ($classCode === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                            </select>
                        </div>

                        <!-- Semester (Filtered according to Class) -->
                        <div class="col-md-4">
                            <label for="semester_id" class="form-label font-weight-bold">Semester <span class="text-danger">*</span></label>
                            <select name="semester_id" id="semester_id" class="form-select" required>
                                <option value="">-- Select Semester --</option>
                                <?php foreach ($semesters as $sm): ?>
                                    <option value="<?php echo $sm['id']; ?>" data-sem-num="<?php echo $sm['sem_number']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($sm['sem_label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Division Dropdown and Batch Name Inputs placed ABOVE Fetch Student button -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="division" class="form-label font-weight-bold">Division <span class="text-danger">*</span></label>
                            <select name="division" id="division" class="form-select" onchange="fetchStudentsForDivision()" required>
                                <option value="A" <?php echo ((($editBatch['division'] ?? $division)) === 'A') ? 'selected' : ''; ?>>Division A</option>
                                <option value="B" <?php echo ((($editBatch['division'] ?? $division)) === 'B') ? 'selected' : ''; ?>>Division B</option>
                                <option value="C" <?php echo ((($editBatch['division'] ?? $division)) === 'C') ? 'selected' : ''; ?>>Division C</option>
                                <option value="D" <?php echo ((($editBatch['division'] ?? $division)) === 'D') ? 'selected' : ''; ?>>Division D</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="batch_name" class="form-label font-weight-bold">Batch Name <span class="text-danger">*</span></label>
                            <input type="text" name="batch_name" id="batch_name" class="form-control" placeholder="e.g., Batch C1" value="<?php echo htmlspecialchars($editBatch['batch_name'] ?? $batchName); ?>" required>
                        </div>
                    </div>

                    <div class="mb-4 text-end">
                        <button type="button" id="btnFetchStudents" class="btn btn-sm btn-outline-primary fw-bold" data-bs-toggle="modal" data-bs-target="#studentSelectionModal" onclick="fetchStudentsForDivision()">
                            <i class="bi bi-people-fill me-1"></i> Fetch Available Students (<span id="btnSelectCount">0 Selected</span>)
                        </button>
                    </div>

                    <button type="submit" name="action" value="save" class="btn btn-oxford w-100 py-2 fw-bold fs-6">
                        <i class="bi bi-save me-1"></i> <?php echo ($editBatch) ? 'Update Batch' : 'Save Batch'; ?>
                    </button>

                    <!-- Student Selection Modal Popup (Always Rendered in DOM) -->
                    <div class="modal fade" id="studentSelectionModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header bg-oxford text-white">
                                    <div>
                                        <h5 class="modal-title text-white fw-bold mb-0"><i class="bi bi-people me-2"></i> Select Students for Batch (Division <span id="modalDivDisplay"><?php echo htmlspecialchars($division); ?></span>)</h5>
                                        <small class="text-white-50">Click on student cards to select or deselect students for this batch allocation</small>
                                    </div>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body p-4">
                                    <div class="row g-3 mb-3 align-items-center">
                                        <div class="col-md-7">
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                                                <input type="text" id="modalRollSearch" class="form-control" placeholder="Search Roll No, Name, or ZPRN..." onkeyup="filterStudentCards()">
                                            </div>
                                        </div>
                                        <div class="col-md-5 d-flex gap-2 justify-content-end">
                                            <button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="toggleAllCards(true)">
                                                <i class="bi bi-check-all me-1"></i> Select All
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="toggleAllCards(false)">
                                                <i class="bi bi-x-circle me-1"></i> Deselect All
                                            </button>
                                        </div>
                                    </div>

                                    <div class="row g-3" id="modalStudentCardsContainer">
                                        <?php if (!empty($filteredStudents)): ?>
                                            <?php foreach ($filteredStudents as $st): ?>
                                                <?php 
                                                    $isAssigned = in_array($st['roll_no'], $assignedRollNos) || ($editBatch && $st['batch_id'] == $editBatch['id']);
                                                ?>
                                                <div class="col-md-4 col-lg-3 student-card-item" data-search="<?php echo strtolower($st['roll_no'] . ' ' . $st['name'] . ' ' . $st['prn']); ?>">
                                                    <div class="card h-100 p-3 shadow-sm border rounded-3 position-relative student-select-card <?php echo $isAssigned ? 'selected-card border-primary bg-primary-subtle' : ''; ?>" onclick="toggleCardSelection(this)">
                                                        <div class="form-check position-absolute top-0 end-0 m-3">
                                                            <input class="form-check-input roll-checkbox fs-5" type="checkbox" form="batchForm" name="selected_roll_nos[]" value="<?php echo $st['roll_no']; ?>" id="modal_roll_<?php echo $st['id']; ?>" <?php echo $isAssigned ? 'checked' : ''; ?> onclick="event.stopPropagation(); updateCardState(this);">
                                                        </div>
                                                        <div class="d-flex align-items-center gap-3">
                                                            <div class="badge bg-primary text-white fw-bold px-3 py-2 fs-6 rounded-3 text-center" style="min-width: 55px; border: 1px solid rgba(255,255,255,0.3);">
                                                                <?php echo htmlspecialchars($st['roll_no']); ?>
                                                            </div>
                                                            <div class="overflow-hidden">
                                                                <h6 class="fw-bold text-dark mb-0 text-truncate"><?php echo htmlspecialchars($st['name']); ?></h6>
                                                                <small class="text-muted d-block">PRN: <?php echo htmlspecialchars($st['prn']); ?></small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="col-12 alert alert-warning text-center my-3">
                                                <i class="bi bi-exclamation-triangle me-2"></i> No students found for this division.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="modal-footer d-flex justify-content-between">
                                    <span class="fw-bold text-oxford fs-6"><span id="modalSelectedCount">0</span> Student(s) Selected</span>
                                    <button type="button" class="btn btn-oxford px-4 fw-bold" data-bs-dismiss="modal">Confirm Selection &amp; Apply</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function filterSemestersByClass() {
    let yearSelect = document.getElementById('academic_year_id');
    let classSelect = document.getElementById('class_code');
    let semSelect = document.getElementById('semester_id');

    if (yearSelect && yearSelect.value && classSelect) {
        let yearMap = { '1': 'FY', '2': 'SY', '3': 'TY', '4': 'BY' };
        if (yearMap[yearSelect.value]) {
            classSelect.value = yearMap[yearSelect.value];
        }
    }

    let classVal = classSelect ? classSelect.value : '';
    let options = semSelect.querySelectorAll('option');

    let semMap = {
        'FY': [1, 2],
        'SY': [3, 4],
        'TY': [5, 6],
        'BY': [7, 8]
    };

    options.forEach(opt => {
        if (!opt.value) return;
        let semNum = parseInt(opt.dataset.semNum || opt.textContent.replace(/\D/g, ''));
        if (!classVal || (semMap[classVal] && semMap[classVal].includes(semNum))) {
            opt.hidden = false;
            opt.disabled = false;
        } else {
            opt.hidden = true;
            opt.disabled = true;
        }
    });
}

function updateSubjects() {
    let yearId = document.getElementById('academic_year_id').value;
    let semId = document.getElementById('semester_id').value;
    fetch(`../../api/get_options.php?action=get_subjects&year_id=${yearId}&sem_id=${semId}`)
        .then(res => res.json())
        .then(data => {
            let subSel = document.getElementById('subject_id');
            if (subSel) {
                subSel.innerHTML = '<option value="">-- Select Subject --</option>';
                data.forEach(item => {
                    subSel.innerHTML += `<option value="${item.id}">${item.subject_name}</option>`;
                });
            }
        });
}

function toggleCardSelection(cardElem) {
    let chk = cardElem.querySelector('.roll-checkbox');
    chk.checked = !chk.checked;
    updateCardState(chk);
}

function updateCardState(chkElem) {
    let card = chkElem.closest('.student-select-card');
    if (chkElem.checked) {
        card.classList.add('selected-card', 'border-primary', 'bg-primary-subtle');
    } else {
        card.classList.remove('selected-card', 'border-primary', 'bg-primary-subtle');
    }
    updateSelectedCounts();
}

function toggleAllCards(selectState) {
    document.querySelectorAll('.student-card-item').forEach(item => {
        if (item.style.display !== 'none') {
            let chk = item.querySelector('.roll-checkbox');
            chk.checked = selectState;
            updateCardState(chk);
        }
    });
}

function filterStudentCards() {
    let query = document.getElementById('modalRollSearch').value.toLowerCase().trim();
    document.querySelectorAll('.student-card-item').forEach(item => {
        let text = item.getAttribute('data-search');
        if (text.includes(query)) {
            item.style.display = 'block';
        } else {
            item.style.display = 'none';
        }
    });
}

function updateSelectedCounts() {
    let count = document.querySelectorAll('.roll-checkbox:checked').length;
    let badge = document.getElementById('selectedStudentsBadge');
    let modalCount = document.getElementById('modalSelectedCount');
    let btnCount = document.getElementById('btnSelectCount');
    if (badge) badge.textContent = count + ' Selected';
    if (modalCount) modalCount.textContent = count;
    if (btnCount) btnCount.textContent = count + ' Selected';
}

let assignedRolls = <?php echo json_encode($assignedRollNos); ?>;

function fetchStudentsForDivision() {
    let div = document.getElementById('division').value;
    let yearId = document.getElementById('academic_year_id').value;
    let container = document.getElementById('modalStudentCardsContainer');
    let modalDivDisplay = document.getElementById('modalDivDisplay');
    if (modalDivDisplay) modalDivDisplay.textContent = div;

    fetch(`../../api/get_options.php?action=get_students&division=${encodeURIComponent(div)}&year_id=${yearId}`)
        .then(res => res.json())
        .then(students => {
            if (!students || students.length === 0) {
                container.innerHTML = '<div class="col-12 alert alert-warning text-center my-3"><i class="bi bi-exclamation-triangle me-2"></i> No students found for Division ' + div + '.</div>';
                updateSelectedCounts();
                return;
            }
            let html = '';
            students.forEach(st => {
                let isChecked = assignedRolls.includes(st.roll_no);
                html += `
                    <div class="col-md-4 col-lg-3 student-card-item" data-search="${(st.roll_no + ' ' + st.name + ' ' + st.prn).toLowerCase()}">
                        <div class="card h-100 p-3 shadow-sm border rounded-3 position-relative student-select-card ${isChecked ? 'selected-card border-primary bg-primary-subtle' : ''}" onclick="toggleCardSelection(this)">
                            <div class="form-check position-absolute top-0 end-0 m-3">
                                <input class="form-check-input roll-checkbox fs-5" type="checkbox" form="batchForm" name="selected_roll_nos[]" value="${st.roll_no}" id="modal_roll_${st.id}" ${isChecked ? 'checked' : ''} onclick="event.stopPropagation(); updateCardState(this);">
                            </div>
                            <div class="d-flex align-items-center gap-3">
                                <div class="badge bg-primary text-white fw-bold px-3 py-2 fs-6 rounded-3 text-center" style="min-width: 55px; border: 1px solid rgba(255,255,255,0.3);">
                                    ${st.roll_no}
                                </div>
                                <div class="overflow-hidden">
                                    <h6 class="fw-bold text-dark mb-0 text-truncate">${st.name}</h6>
                                    <small class="text-muted d-block">PRN: ${st.prn}</small>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });
            container.innerHTML = html;
            updateSelectedCounts();
        });
}

document.addEventListener('DOMContentLoaded', function() {
    filterSemestersByClass();
    updateSelectedCounts();

    var batchFormElem = document.getElementById('batchForm');
    if (batchFormElem) {
        batchFormElem.addEventListener('submit', function() {
            // Remove previous appended hidden inputs
            let existingHiddens = this.querySelectorAll('input[name="selected_roll_nos[]"][type="hidden"]');
            existingHiddens.forEach(el => el.remove());

            // Collect all checked roll checkboxes from modal or DOM
            let checkedBoxes = document.querySelectorAll('.roll-checkbox:checked');
            checkedBoxes.forEach(chk => {
                let hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'selected_roll_nos[]';
                hidden.value = chk.value;
                this.appendChild(hidden);
            });
        });
    }

    var studentModalElem = document.getElementById('studentSelectionModal');
    if (studentModalElem && studentModalElem.parentElement !== document.body) {
        document.body.appendChild(studentModalElem);
    }

    <?php if (($fetchStudents || $editBatchId > 0) && !empty($filteredStudents) && (!isset($_POST['action']) || $_POST['action'] !== 'save')): ?>
        if (studentModalElem) {
            var studentModal = new bootstrap.Modal(studentModalElem);
            studentModal.show();
        }
    <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
