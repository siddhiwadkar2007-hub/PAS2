<?php
$pageTitle = "Assign GFM Roll Ranges - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();
ensureGfmRollAllocationsTable($pdo);

$message = '';
$messageType = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_gfm_range') {
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $classCode = sanitizeInput($_POST['class_code'] ?? 'FY');
        $semId = (int)($_POST['semester_id'] ?? 0);
        $division = sanitizeInput($_POST['division'] ?? 'C');
        $facultyId = (int)($_POST['faculty_user_id'] ?? 0);
        $rollFrom = (int)($_POST['roll_from'] ?? 0);
        $rollTo = (int)($_POST['roll_to'] ?? 0);

        if ($yearId > 0 && !empty($classCode) && $semId > 0 && $facultyId > 0 && $rollFrom > 0 && $rollTo >= $rollFrom) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO gfm_roll_allocations (academic_year_id, class_code, semester_id, division, faculty_user_id, roll_from, roll_to)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$yearId, $classCode, $semId, $division, $facultyId, $rollFrom, $rollTo]);

                logAudit('ASSIGN_GFM_ROLL_RANGE', "Assigned GFM #{$facultyId} to {$classCode} Sem #{$semId} (Roll {$rollFrom} to {$rollTo})");
                $message = "Guardian Faculty Member (GFM) successfully assigned to Roll No. {$rollFrom} to {$rollTo}!";
                $messageType = "success";
            } catch (Exception $e) {
                $message = "Error assigning GFM roll range: " . $e->getMessage();
                $messageType = "danger";
            }
        } else {
            $message = "Please complete all fields correctly. 'Roll Number To' must be greater than or equal to 'Roll Number From'.";
            $messageType = "danger";
        }
    } elseif ($action === 'delete_gfm_range') {
        $delId = (int)($_POST['del_id'] ?? 0);
        if ($delId > 0) {
            $pdo->prepare("DELETE FROM gfm_roll_allocations WHERE id = ?")->execute([$delId]);
            logAudit('DELETE_GFM_ROLL_RANGE', "Deleted GFM roll allocation #{$delId}");
            $message = "GFM Roll Range allocation deleted successfully!";
            $messageType = "success";
        }
    }
}

// Fetch reference data for form
$academicYears = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$allSemesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
$facultyMembers = $pdo->query("
    SELECT u.id, u.username, sp.name, sp.emp_id 
    FROM users u 
    LEFT JOIN staff_profiles sp ON u.id = sp.user_id 
    WHERE u.role_key IN ('gfm', 'faculty', 'class_teacher', 'hod', 'admin') 
    ORDER BY sp.name ASC
")->fetchAll();

// Fetch current allocations
$allocations = $pdo->query("
    SELECT gra.*, ay.year_code, sem.sem_label, sp.name AS faculty_name, sp.emp_id,
           (SELECT COUNT(*) FROM students s WHERE s.academic_year_id = gra.academic_year_id AND s.year_code = gra.class_code AND s.semester_id = gra.semester_id AND CAST(s.roll_no AS UNSIGNED) BETWEEN gra.roll_from AND gra.roll_to) AS student_count
    FROM gfm_roll_allocations gra
    JOIN academic_years ay ON gra.academic_year_id = ay.id
    JOIN semesters sem ON gra.semester_id = sem.id
    JOIN users u ON gra.faculty_user_id = u.id
    LEFT JOIN staff_profiles sp ON u.id = sp.user_id
    ORDER BY gra.id DESC
")->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1">
                <i class="bi bi-person-heart me-2"></i> Assign Guardian Faculty Member (GFM)
            </h4>
            <p class="text-muted small mb-0">
                Assign GFMs to specific roll number ranges within a class (independent of practical batches).
            </p>
        </div>
        <div>
            <a href="<?php echo BASE_URL; ?>modules/user_management/staff_management.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Back to Staff Management
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- ASSIGN GFM FORM CARD -->
    <div class="card-custom p-4 shadow-sm border mb-4">
        <h5 class="fw-bold text-primary mb-3 border-bottom pb-2">
            <i class="bi bi-plus-circle me-2"></i> Assign GFM to Roll Number Range
        </h5>

        <form action="assign_gfm.php" method="POST">
            <input type="hidden" name="action" value="save_gfm_range">

            <div class="row g-3">
                <!-- Academic Year -->
                <div class="col-md-3">
                    <label class="form-label font-weight-bold">Academic Year <span class="text-danger">*</span></label>
                    <select name="academic_year_id" class="form-select" required>
                        <option value="">-- Select Year --</option>
                        <?php foreach ($academicYears as $y): ?>
                            <option value="<?php echo $y['id']; ?>"><?php echo htmlspecialchars($y['year_code']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Class -->
                <div class="col-md-3">
                    <label class="form-label font-weight-bold">Class <span class="text-danger">*</span></label>
                    <select name="class_code" class="form-select" required>
                        <option value="FY">FY (First Year)</option>
                        <option value="SY">SY (Second Year)</option>
                        <option value="TY">TY (Third Year)</option>
                        <option value="BY">BY (Final Year)</option>
                    </select>
                </div>

                <!-- Semester -->
                <div class="col-md-2">
                    <label class="form-label font-weight-bold">Semester <span class="text-danger">*</span></label>
                    <select name="semester_id" class="form-select" required>
                        <option value="">-- Select Semester --</option>
                        <?php foreach ($allSemesters as $sm): ?>
                            <option value="<?php echo $sm['id']; ?>"><?php echo htmlspecialchars($sm['sem_label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Division -->
                <div class="col-md-2">
                    <label class="form-label font-weight-bold">Division <span class="text-danger">*</span></label>
                    <select name="division" class="form-select" required>
                        <option value="A">Division A</option>
                        <option value="B">Division B</option>
                        <option value="C" selected>Division C</option>
                        <option value="D">Division D</option>
                    </select>
                </div>

                <!-- Select Faculty -->
                <div class="col-md-3">
                    <label class="form-label font-weight-bold">Select GFM Faculty <span class="text-danger">*</span></label>
                    <select name="faculty_user_id" class="form-select" required>
                        <option value="">-- Select Faculty --</option>
                        <?php foreach ($facultyMembers as $f): ?>
                            <option value="<?php echo $f['id']; ?>">
                                <?php echo htmlspecialchars(($f['name'] ?: $f['username']) . ' (' . ($f['emp_id'] ?: 'EMP') . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Roll Number Range -->
                <div class="col-md-3">
                    <label class="form-label font-weight-bold">Roll Number From <span class="text-danger">*</span></label>
                    <input type="number" name="roll_from" class="form-control" placeholder="e.g. 1 or 1301" min="1" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label font-weight-bold">Roll Number To <span class="text-danger">*</span></label>
                    <input type="number" name="roll_to" class="form-control" placeholder="e.g. 30 or 1330" min="1" required>
                </div>

                <!-- Submit Button -->
                <div class="col-md-6 d-flex align-items-end">
                    <button type="submit" class="btn btn-oxford w-100 py-2 fw-bold">
                        <i class="bi bi-person-check-fill me-1"></i> Assign GFM
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- CURRENT GFM ALLOCATIONS TABLE -->
    <div class="card-custom p-4 shadow-sm border">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-list-task me-2"></i> Current GFM Roll Range Allocations</h5>

        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>Academic Year</th>
                        <th>Class</th>
                        <th>Semester</th>
                        <th>Division</th>
                        <th>Assigned GFM</th>
                        <th>Emp ID</th>
                        <th class="text-center">Assigned Roll Range</th>
                        <th class="text-center">Students Covered</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($allocations)): ?>
                        <?php foreach ($allocations as $idx => $alloc): ?>
                            <tr>
                                <td><?php echo $idx + 1; ?></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($alloc['year_code']); ?></span></td>
                                <td><span class="badge bg-primary"><?php echo htmlspecialchars($alloc['class_code']); ?></span></td>
                                <td><?php echo htmlspecialchars($alloc['sem_label']); ?></td>
                                <td><span class="badge bg-primary text-white">Div <?php echo htmlspecialchars($alloc['division'] ?: 'C'); ?></span></td>
                                <td class="fw-bold text-dark"><?php echo htmlspecialchars($alloc['faculty_name'] ?? 'Faculty'); ?></td>
                                <td><small class="text-muted"><?php echo htmlspecialchars($alloc['emp_id'] ?? '-'); ?></small></td>
                                <td class="text-center">
                                    <span class="badge bg-info text-dark px-3 py-1 fs-7">
                                        Roll No. <?php echo $alloc['roll_from']; ?> &ndash; <?php echo $alloc['roll_to']; ?>
                                    </span>
                                </td>
                                <td class="text-center fw-bold text-success">
                                    <?php echo $alloc['student_count']; ?> Students
                                </td>
                                <td class="text-center">
                                    <form action="assign_gfm.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this GFM roll range assignment?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete_gfm_range">
                                        <input type="hidden" name="del_id" value="<?php echo $alloc['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash me-1"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">No GFM roll range allocations configured yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
