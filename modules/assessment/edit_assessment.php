<?php
$pageTitle = "Edit Assessment - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'faculty', 'hod']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];
$message = '';
$messageType = '';

$yearId = (int)($_GET['year_id'] ?? $_POST['year_id'] ?? 0);
$semId = (int)($_GET['sem_id'] ?? $_POST['sem_id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
$practicalId = (int)($_GET['practical_id'] ?? $_POST['practical_id'] ?? 0);
$batchId = (int)($_GET['batch_id'] ?? $_POST['batch_id'] ?? 0);
$fetchStudents = isset($_GET['fetch_students']) || isset($_POST['fetch_students']) || isset($_POST['update_assessments']);

// Handle Update Assessment POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_assessments'])) {
    $pId = (int)$_POST['practical_id'];
    $bId = (int)$_POST['batch_id'];
    $assessments = $_POST['assessments'] ?? [];

    if ($pId > 0 && !empty($assessments)) {
        try {
            // Fetch attendance status map for backend safety check
            $attCheckStmt = $pdo->prepare("SELECT student_id, status FROM attendance WHERE practical_id = ?");
            $attCheckStmt->execute([$pId]);
            $attCheckMap = $attCheckStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $stmt = $pdo->prepare("
                INSERT INTO assessments (practical_id, student_id, regularity_marks, conduction_marks, output_marks, viva_marks, total_marks, remarks, assessed_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE 
                    regularity_marks = VALUES(regularity_marks), 
                    conduction_marks = VALUES(conduction_marks), 
                    output_marks = VALUES(output_marks), 
                    viva_marks = VALUES(viva_marks), 
                    total_marks = VALUES(total_marks), 
                    remarks = VALUES(remarks), 
                    assessed_by = VALUES(assessed_by)
            ");

            foreach ($assessments as $sId => $item) {
                $stAttStatus = $attCheckMap[$sId] ?? 'Present';
                $isAbsent = ($stAttStatus === 'Absent');

                // Absent students automatically receive 0 for regularity, present students receive 5 automatically
                $reg = $isAbsent ? 0 : 5;
                $cond = (int)($item['conduction'] ?? 0);
                $out = (int)($item['output'] ?? 0);
                $viva = (int)($item['viva'] ?? 0);
                $rem = sanitizeInput($item['remarks'] ?? ($isAbsent ? 'Absent' : 'Updated Evaluation'));

                $tot = $reg + $cond + $out + $viva;
                $stmt->execute([$pId, $sId, $reg, $cond, $out, $viva, $tot, $rem, $userId]);
            }

            logAudit('EDIT_ASSESSMENT', "Updated assessment scores for Practical ID #{$pId}, Batch ID #{$bId}");
            $message = "Assessment evaluations updated successfully!";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Error updating assessments: " . $e->getMessage();
            $messageType = "danger";
        }
    }
}

// Fetch reference data for cascading filters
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

$practicalsQuery = "SELECT * FROM practicals WHERE 1=1";
$pracParams = [];
if ($subjectId > 0) { $practicalsQuery .= " AND subject_id = ?"; $pracParams[] = $subjectId; }
$practicalsQuery .= " ORDER BY experiment_no ASC";
$pracStmt = $pdo->prepare($practicalsQuery);
$pracStmt->execute($pracParams);
$practicals = $pracStmt->fetchAll();

$batchesQuery = "SELECT MIN(id) AS id, batch_name, division FROM batches WHERE 1=1";
$bParams = [];
if ($subjectId > 0) { $batchesQuery .= " AND subject_id = ?"; $bParams[] = $subjectId; }
$batchesQuery .= " GROUP BY batch_name, division ORDER BY batch_name ASC";
$bStmt = $pdo->prepare($batchesQuery);
$bStmt->execute($bParams);
$batches = $bStmt->fetchAll();
if (empty($batches)) {
    $batches = $pdo->query("SELECT MIN(id) AS id, batch_name, division FROM batches GROUP BY batch_name, division ORDER BY batch_name ASC")->fetchAll();
}

$studentsList = [];
$assessmentMap = [];
$currentPractical = null;
$currentBatch = null;

if ($practicalId > 0) {
    $pDetails = $pdo->prepare("SELECT p.*, s.subject_name, s.subject_code FROM practicals p JOIN subjects s ON p.subject_id = s.id WHERE p.id = ?");
    $pDetails->execute([$practicalId]);
    $currentPractical = $pDetails->fetch();
}

if ($batchId > 0) {
    $bDetails = $pdo->prepare("SELECT * FROM batches WHERE id = ?");
    $bDetails->execute([$batchId]);
    $currentBatch = $bDetails->fetch();
}

if ($fetchStudents && $practicalId > 0 && $batchId > 0) {
    $bStmt = $pdo->prepare("SELECT * FROM batches WHERE id = ?");
    $bStmt->execute([$batchId]);
    $batchObj = $bStmt->fetch();

    if ($batchObj) {
        $bName = $batchObj['batch_name'];
        $bDiv = $batchObj['division'];
        $matchingBatchIds = $pdo->prepare("SELECT id FROM batches WHERE batch_name = ? AND (division = ? OR division = '' OR division IS NULL)");
        $matchingBatchIds->execute([$bName, $bDiv]);
        $bIds = $matchingBatchIds->fetchAll(PDO::FETCH_COLUMN);
        if (empty($bIds)) { $bIds = [$batchId]; }
        $inClause = implode(',', array_map('intval', $bIds));

        $stStmt = $pdo->prepare("SELECT s.* FROM students s WHERE (s.batch_id IN ($inClause) OR s.batch_id = ?) ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC");
        $stStmt->execute([$batchId]);
        $studentsList = $stStmt->fetchAll();
    } else {
        $stStmt = $pdo->prepare("SELECT s.* FROM students s WHERE s.batch_id = ? ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC");
        $stStmt->execute([$batchId]);
        $studentsList = $stStmt->fetchAll();
    }

    $assStmt = $pdo->prepare("SELECT * FROM assessments WHERE practical_id = ?");
    $assStmt->execute([$practicalId]);
    $assRows = $assStmt->fetchAll();
    foreach ($assRows as $ar) {
        $assessmentMap[$ar['student_id']] = $ar;
    }

    $attStmt = $pdo->prepare("SELECT student_id, status FROM attendance WHERE practical_id = ?");
    $attStmt->execute([$practicalId]);
    $rawAtt = $attStmt->fetchAll(PDO::FETCH_ASSOC);
    $attendanceMap = [];
    foreach ($rawAtt as $ra) {
        $attendanceMap[$ra['student_id']] = $ra['status'];
    }
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-pencil me-2"></i> Edit Practical Assessment</h4>
            <p class="text-muted small mb-0">Workflow: Academic Year &rarr; Semester &rarr; Subject &rarr; Experiment &rarr; Batch &rarr; Fetch Students</p>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Cascading Filter Form Card -->
    <div class="card-custom p-4 mb-4">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-sliders me-2"></i> Edit Assessment Selection</h5>
        <form method="GET" action="edit_assessment.php" id="workflowForm" class="row g-3">
            <div class="col-md-4 col-lg-2">
                <label for="year_id" class="form-label font-weight-bold">1. Academic Year</label>
                <select name="year_id" id="year_id" class="form-select" onchange="updateSemesters()">
                    <option value="">-- Academic Year --</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($y['year_code']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4 col-lg-2">
                <label for="sem_id" class="form-label font-weight-bold">2. Semester</label>
                <select name="sem_id" id="sem_id" class="form-select" onchange="updateSubjects()">
                    <option value="">-- Semester --</option>
                    <?php foreach ($semesters as $sm): ?>
                        <option value="<?php echo $sm['id']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sm['sem_label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4 col-lg-3">
                <label for="subject_id" class="form-label font-weight-bold">3. Subject</label>
                <select name="subject_id" id="subject_id" class="form-select" onchange="updateExperimentsAndBatches()">
                    <option value="">-- Select Subject --</option>
                    <?php foreach ($subjects as $sb): ?>
                        <option value="<?php echo $sb['id']; ?>" <?php echo ($subjectId == $sb['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sb['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6 col-lg-3">
                <label for="practical_id" class="form-label font-weight-bold">4. Experiment</label>
                <select name="practical_id" id="practical_id" class="form-select">
                    <option value="">-- Select Experiment --</option>
                    <?php foreach ($practicals as $pr): ?>
                        <option value="<?php echo $pr['id']; ?>" <?php echo ($practicalId == $pr['id']) ? 'selected' : ''; ?>>
                            Exp #<?php echo $pr['experiment_no']; ?>: <?php echo htmlspecialchars($pr['experiment_title']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6 col-lg-2">
                <label for="batch_id" class="form-label font-weight-bold">5. Batch</label>
                <select name="batch_id" id="batch_id" class="form-select">
                    <option value="">-- Select Batch --</option>
                    <?php foreach ($batches as $bt): ?>
                        <option value="<?php echo $bt['id']; ?>" <?php echo ($batchId == $bt['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($bt['batch_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 text-end mt-3">
                <button type="submit" name="fetch_students" value="1" class="btn btn-oxford px-4">
                    <i class="bi bi-people-fill me-1"></i> Fetch Students
                </button>
            </div>
        </form>
    </div>

    <!-- Assessment Edit Form -->
    <?php if ($fetchStudents && $currentPractical && $currentBatch && !empty($studentsList)): ?>
        <form method="POST" action="edit_assessment.php">
            <input type="hidden" name="year_id" value="<?php echo $yearId; ?>">
            <input type="hidden" name="sem_id" value="<?php echo $semId; ?>">
            <input type="hidden" name="subject_id" value="<?php echo $subjectId; ?>">
            <input type="hidden" name="practical_id" value="<?php echo $currentPractical['id']; ?>">
            <input type="hidden" name="batch_id" value="<?php echo $currentBatch['id']; ?>">
            <input type="hidden" name="fetch_students" value="1">

            <div class="card-custom p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
                    <div>
                        <h5 class="fw-bold text-primary mb-1">
                            Exp #<?php echo $currentPractical['experiment_no']; ?>: <?php echo htmlspecialchars($currentPractical['experiment_title']); ?>
                        </h5>
                        <small class="text-muted">Subject: <strong><?php echo htmlspecialchars($currentPractical['subject_name']); ?></strong> | Batch: <strong><?php echo htmlspecialchars($currentBatch['batch_name']); ?></strong></small>
                    </div>
                    <div>
                        <input type="text" class="form-control form-control-sm table-search-input" data-table="editAssessmentTable" placeholder="Search student...">
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="editAssessmentTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 70px;">Roll</th>
                                <th>Student Name</th>
                                <th>Regularity (5)</th>
                                <th>Conduction (10)</th>
                                <th>Output (5)</th>
                                <th>Understanding (5)</th>
                                <th>Total (/25)</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentsList as $st): ?>
                                <?php 
                                    $stId = $st['id'];
                                    $attStatus = $attendanceMap[$stId] ?? 'Present';
                                    $isAbsent = ($attStatus === 'Absent');
                                    
                                    $rec = $assessmentMap[$stId] ?? [];
                                    // Regularity mark is automatically allocated based on attendance status: 5 if Present, 0 if Absent
                                    $regVal = $isAbsent ? 0 : 5;
                                    $condVal = isset($rec['conduction_marks']) ? (int)$rec['conduction_marks'] : ($isAbsent ? 0 : 10);
                                    $outVal = isset($rec['output_marks']) ? (int)$rec['output_marks'] : ($isAbsent ? 0 : 5);
                                    $vivaVal = isset($rec['viva_marks']) ? (int)$rec['viva_marks'] : ($isAbsent ? 0 : 5);
                                    $totVal = isset($rec['total_marks']) ? (int)$rec['total_marks'] : ($regVal + $condVal + $outVal + $vivaVal);
                                    $remVal = $rec['remarks'] ?? ($isAbsent ? 'Absent' : 'Good Performance');
                                ?>
                                <tr class="ass-row <?php echo $isAbsent ? 'table-light' : ''; ?>">
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                    <td>
                                        <strong class="d-block text-dark"><?php echo htmlspecialchars($st['name']); ?></strong>
                                        <small class="text-muted"><?php echo htmlspecialchars($st['prn']); ?></small>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control form-control-sm text-center fw-bold reg-score text-dark bg-white" name="assessments[<?php echo $stId; ?>][regularity]" value="<?php echo $regVal; ?>" readonly style="cursor: default;">
                                    </td>
                                    <td>
                                        <select name="assessments[<?php echo $stId; ?>][conduction]" class="form-select form-select-sm score-input cond-score">
                                            <option value="10" <?php echo ($condVal == 10) ? 'selected' : ''; ?>>Present &amp; Performed (10)</option>
                                            <option value="7" <?php echo ($condVal == 7) ? 'selected' : ''; ?>>Present but Not Performed (7)</option>
                                            <option value="5" <?php echo ($condVal == 5) ? 'selected' : ''; ?>>Absent but Performed Later (5)</option>
                                            <option value="0" <?php echo ($condVal == 0) ? 'selected' : ''; ?>>Absent &amp; Not Performed (0)</option>
                                        </select>
                                    </td>
                                    <td>
                                        <select name="assessments[<?php echo $stId; ?>][output]" class="form-select form-select-sm score-input out-score">
                                            <option value="5" <?php echo ($outVal == 5) ? 'selected' : ''; ?>>Present &amp; Output Obtained (5)</option>
                                            <option value="3" <?php echo ($outVal == 3) ? 'selected' : ''; ?>>Present but Output Not Obtained (3)</option>
                                            <option value="2" <?php echo ($outVal == 2) ? 'selected' : ''; ?>>Absent but Performed Later (2)</option>
                                            <option value="0" <?php echo ($outVal == 0) ? 'selected' : ''; ?>>Absent &amp; Not Performed (0)</option>
                                        </select>
                                    </td>
                                    <td>
                                        <select name="assessments[<?php echo $stId; ?>][viva]" class="form-select form-select-sm score-input viva-score">
                                            <option value="5" <?php echo ($vivaVal == 5) ? 'selected' : ''; ?>>Checked on Same Day (5)</option>
                                            <option value="4" <?php echo ($vivaVal == 4) ? 'selected' : ''; ?>>Checked Within 7 Days (4)</option>
                                            <option value="3" <?php echo ($vivaVal == 3) ? 'selected' : ''; ?>>Checked After 7 Days (3)</option>
                                            <option value="0" <?php echo ($vivaVal == 0) ? 'selected' : ''; ?>>Not Checked / Absent (0)</option>
                                        </select>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-primary total-score-display"><?php echo $totVal; ?> / 25</span>
                                    </td>
                                    <td>
                                        <input type="text" name="assessments[<?php echo $stId; ?>][remarks]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($remVal); ?>" placeholder="Remarks...">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 text-end">
                    <button type="submit" name="update_assessments" value="1" class="btn btn-oxford btn-lg px-4">
                        <i class="bi bi-save me-1"></i> Update Assessment Scores
                    </button>
                </div>
            </div>
        </form>
    <?php elseif ($fetchStudents): ?>
        <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i> Please select a valid Experiment and Batch to fetch students.</div>
    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.ass-row').forEach(row => {
    row.querySelectorAll('select.score-input').forEach(sel => {
        sel.addEventListener('change', () => {
            let reg = parseInt(row.querySelector('.reg-score').value) || 0;
            let cond = parseInt(row.querySelector('.cond-score').value) || 0;
            let out = parseInt(row.querySelector('.out-score').value) || 0;
            let viva = parseInt(row.querySelector('.viva-score').value) || 0;
            let total = reg + cond + out + viva;
            row.querySelector('.total-score-display').textContent = total + ' / 25';
        });
    });
});

function updateSemesters() {
    let yearId = document.getElementById('year_id').value;
    fetch(`../../api/get_options.php?action=get_semesters&year_id=${yearId}`)
        .then(res => res.json())
        .then(data => {
            let semSel = document.getElementById('sem_id');
            semSel.innerHTML = '<option value="">-- Semester --</option>';
            data.forEach(item => {
                semSel.innerHTML += `<option value="${item.id}">${item.sem_label}</option>`;
            });
            updateSubjects();
        });
}

function updateSubjects() {
    let yearId = document.getElementById('year_id').value;
    let semId = document.getElementById('sem_id').value;
    fetch(`../../api/get_options.php?action=get_subjects&year_id=${yearId}&sem_id=${semId}`)
        .then(res => res.json())
        .then(data => {
            let subSel = document.getElementById('subject_id');
            subSel.innerHTML = '<option value="">-- Select Subject --</option>';
            data.forEach(item => {
                subSel.innerHTML += `<option value="${item.id}">${item.subject_name}</option>`;
            });
            updateExperimentsAndBatches();
        });
}

function updateExperimentsAndBatches() {
    let yearId = document.getElementById('year_id').value;
    let semId = document.getElementById('sem_id').value;
    let subjectId = document.getElementById('subject_id').value;

    fetch(`../../api/get_options.php?action=get_experiments&subject_id=${subjectId}`)
        .then(res => res.json())
        .then(data => {
            let pracSel = document.getElementById('practical_id');
            pracSel.innerHTML = '<option value="">-- Select Experiment --</option>';
            data.forEach(item => {
                pracSel.innerHTML += `<option value="${item.id}">Exp #${item.experiment_no}: ${item.experiment_title}</option>`;
            });
        });

    fetch(`../../api/get_options.php?action=get_batches&year_id=${yearId}&sem_id=${semId}&subject_id=${subjectId}`)
        .then(res => res.json())
        .then(data => {
            let batchSel = document.getElementById('batch_id');
            batchSel.innerHTML = '<option value="">-- Select Batch --</option>';
            data.forEach(item => {
                batchSel.innerHTML += `<option value="${item.id}">${item.batch_name}</option>`;
            });
        });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
