<?php
$pageTitle = "Assessment & Marksheet Access Control - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();
$msg = '';
$msgType = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'allow_access') {
        $academicYearId = (int)($_POST['academic_year_id'] ?? 0);
        $classCode = strtoupper(trim($_POST['class_code'] ?? ''));
        $semesterId = (int)($_POST['semester_id'] ?? 0);
        $currentUserId = $_SESSION['user_id'] ?? null;

        if ($academicYearId > 0 && !empty($classCode) && $semesterId > 0) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO assessment_permissions (academic_year_id, class_code, semester_id, status, granted_by) 
                    VALUES (?, ?, ?, 1, ?) 
                    ON DUPLICATE KEY UPDATE status = 1, granted_by = ?, updated_at = CURRENT_TIMESTAMP
                ");
                $stmt->execute([$academicYearId, $classCode, $semesterId, $currentUserId, $currentUserId]);

                // Fetch details for logging
                $ayStmt = $pdo->prepare("SELECT year_code FROM academic_years WHERE id = ?");
                $ayStmt->execute([$academicYearId]);
                $ayCode = $ayStmt->fetchColumn() ?: 'N/A';

                $semStmt = $pdo->prepare("SELECT sem_label FROM semesters WHERE id = ?");
                $semStmt->execute([$semesterId]);
                $semLabel = $semStmt->fetchColumn() ?: 'N/A';

                logAudit('GRANT_ASSESSMENT_ACCESS', "Granted assessment & marksheet access for Academic Year: {$ayCode}, Class: {$classCode}, Semester: {$semLabel}");

                $msg = "Access successfully granted for <strong>Academic Year {$ayCode} — {$classCode} — {$semLabel}</strong>.";
                $msgType = "success";
            } catch (Exception $e) {
                $msg = "Error granting access permission: " . htmlspecialchars($e->getMessage());
                $msgType = "danger";
            }
        } else {
            $msg = "Please select a valid Academic Year, Class, and Semester.";
            $msgType = "warning";
        }
    } elseif ($action === 'revoke_access') {
        $permissionId = (int)($_POST['permission_id'] ?? 0);
        if ($permissionId > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE assessment_permissions SET status = 0 WHERE id = ?");
                $stmt->execute([$permissionId]);

                logAudit('REVOKE_ASSESSMENT_ACCESS', "Revoked assessment permission ID: {$permissionId}");
                $msg = "Assessment & Marksheet access permission has been revoked.";
                $msgType = "info";
            } catch (Exception $e) {
                $msg = "Error revoking permission: " . htmlspecialchars($e->getMessage());
                $msgType = "danger";
            }
        }
    } elseif ($action === 'enable_permission') {
        $permissionId = (int)($_POST['permission_id'] ?? 0);
        if ($permissionId > 0) {
            try {
                $currentUserId = $_SESSION['user_id'] ?? null;
                $stmt = $pdo->prepare("UPDATE assessment_permissions SET status = 1, granted_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                $stmt->execute([$currentUserId, $permissionId]);

                logAudit('ENABLE_ASSESSMENT_ACCESS', "Re-enabled assessment permission ID: {$permissionId}");
                $msg = "Assessment & Marksheet access permission re-enabled successfully.";
                $msgType = "success";
            } catch (Exception $e) {
                $msg = "Error enabling permission: " . htmlspecialchars($e->getMessage());
                $msgType = "danger";
            }
        }
    }
}

// Fetch Academic Years
$academicYears = $pdo->query("SELECT * FROM academic_years ORDER BY year_code DESC")->fetchAll();

// Fetch Semesters for initial view
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();

// Fetch Existing Permissions List
$permissionsList = $pdo->query("
    SELECT ap.*, ay.year_code, sem.sem_label, sem.sem_number,
           COALESCE(sp.name, u.username) AS granted_by_name
    FROM assessment_permissions ap
    JOIN academic_years ay ON ap.academic_year_id = ay.id
    JOIN semesters sem ON ap.semester_id = sem.id
    LEFT JOIN users u ON ap.granted_by = u.id
    LEFT JOIN staff_profiles sp ON u.id = sp.user_id
    ORDER BY ap.updated_at DESC
")->fetchAll();
?>

<div class="container-fluid p-4">
    <!-- Header Banner -->
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h3 class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-2"></i> Assessment &amp; Marksheet Access Control</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Manage student and parent access permissions by Academic Year, Class, and Semester
                </p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <a href="<?php echo BASE_URL; ?>modules/dashboard/admin_dashboard.php" class="btn btn-light text-primary fw-bold shadow-sm">
                    <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </div>

    <?php if (!empty($msg)): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show fw-semibold shadow-sm mb-4" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo $msg; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Filter & Allow Access Form Card -->
    <div class="card-custom p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="fw-bold text-primary mb-1">
                    <i class="bi bi-funnel-fill me-2"></i> Grant Access Filter Criteria
                </h5>
                <p class="text-muted small mb-0">
                    Select target Academic Year, Class, and Semester below to allow student &amp; parent access to view Assessment &amp; Marksheet.
                </p>
            </div>
        </div>

        <form action="assessment_access.php" method="POST" id="accessForm">
            <input type="hidden" name="action" value="allow_access">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-6 col-lg-3">
                    <label for="academic_year_id" class="form-label fw-bold small mb-1">Academic Year <span class="text-danger">*</span></label>
                    <select name="academic_year_id" id="academic_year_id" class="form-select" required onchange="loadSemesters()">
                        <option value="">-- Select Academic Year --</option>
                        <?php foreach ($academicYears as $ay): ?>
                            <option value="<?php echo $ay['id']; ?>" <?php echo ($ay['is_current'] ? 'selected' : ''); ?>>
                                <?php echo htmlspecialchars($ay['year_code']); ?> <?php echo ($ay['is_current'] ? '(Current)' : ''); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <label for="class_code" class="form-label fw-bold small mb-1">Class <span class="text-danger">*</span></label>
                    <select name="class_code" id="class_code" class="form-select" required onchange="loadSemesters()">
                        <option value="">-- Select Class --</option>
                        <option value="FY" selected>FY (First Year)</option>
                        <option value="SY">SY (Second Year)</option>
                        <option value="TY">TY (Third Year)</option>
                        <option value="BY">BY (Final Year)</option>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <label for="semester_id" class="form-label fw-bold small mb-1">Semester <span class="text-danger">*</span></label>
                    <select name="semester_id" id="semester_id" class="form-select" required>
                        <option value="">-- Select Semester --</option>
                        <?php foreach ($semesters as $sem): ?>
                            <option value="<?php echo $sem['id']; ?>">
                                <?php echo htmlspecialchars($sem['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <button type="submit" class="btn btn-success fw-bold shadow-sm w-100 py-2 d-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-check-circle-fill fs-6"></i> Allow Access
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Granted Access Permissions List Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0">
                <i class="bi bi-list-check me-2"></i> Current Access Permissions
            </h5>
            <span class="badge bg-primary rounded-pill px-3 py-2"><?php echo count($permissionsList); ?> Grant Rule(s)</span>
        </div>

        <?php if (empty($permissionsList)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-shield-x fs-1 d-block mb-2 text-secondary"></i>
                <h6 class="fw-bold">No Access Permissions Granted</h6>
                <p class="small mb-0">Use the form above to grant assessment &amp; marksheet viewing access for specific criteria.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle border text-nowrap mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 50px;">#</th>
                            <th>Academic Year</th>
                            <th>Class</th>
                            <th>Semester</th>
                            <th>Status</th>
                            <th>Granted By</th>
                            <th class="text-center" style="width: 120px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($permissionsList as $index => $perm): ?>
                            <tr>
                                <td class="fw-bold"><?php echo $index + 1; ?></td>
                                <td>
                                    <span class="fw-bold text-dark"><?php echo htmlspecialchars($perm['year_code']); ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-info text-dark fw-bold px-2.5 py-1.5"><?php echo htmlspecialchars($perm['class_code']); ?></span>
                                </td>
                                <td>
                                    <span class="fw-semibold text-secondary"><?php echo htmlspecialchars($perm['sem_label']); ?></span>
                                </td>
                                <td>
                                    <?php if ($perm['status'] == 1): ?>
                                        <span class="badge bg-success px-2.5 py-1.5"><i class="bi bi-check-circle me-1"></i> Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary px-2.5 py-1.5"><i class="bi bi-x-circle me-1"></i> Revoked</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small class="text-muted fw-semibold"><?php echo htmlspecialchars($perm['granted_by_name'] ?: 'System Admin'); ?></small>
                                </td>
                                <td class="text-center">
                                    <?php if ($perm['status'] == 1): ?>
                                        <form action="assessment_access.php" method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to revoke access for this criteria?');">
                                            <input type="hidden" name="action" value="revoke_access">
                                            <input type="hidden" name="permission_id" value="<?php echo $perm['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger fw-bold text-nowrap px-3 py-1" title="Revoke Access">
                                                <i class="bi bi-slash-circle me-1"></i> Revoke
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form action="assessment_access.php" method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="enable_permission">
                                            <input type="hidden" name="permission_id" value="<?php echo $perm['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-success fw-bold text-nowrap px-3 py-1" title="Re-enable Access">
                                                <i class="bi bi-arrow-counterclockwise me-1"></i> Enable
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function loadSemesters() {
    const yearId = document.getElementById('academic_year_id').value;
    const classCode = document.getElementById('class_code').value;
    const semSelect = document.getElementById('semester_id');

    semSelect.innerHTML = '<option value="">Loading semesters...</option>';

    fetch(`../../api/get_options.php?action=get_semesters&year_id=${yearId}&class_code=${classCode}`)
        .then(response => response.json())
        .then(data => {
            semSelect.innerHTML = '<option value="">-- Select Semester --</option>';
            if (Array.isArray(data) && data.length > 0) {
                data.forEach(sem => {
                    const opt = document.createElement('option');
                    opt.value = sem.id;
                    opt.textContent = sem.sem_label;
                    semSelect.appendChild(opt);
                });
            } else {
                semSelect.innerHTML = '<option value="">No Semesters Found</option>';
            }
        })
        .catch(err => {
            console.error('Error fetching semesters:', err);
            semSelect.innerHTML = '<option value="">-- Select Semester --</option>';
        });
}

// Initial load on page load if values present
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('academic_year_id').value && document.getElementById('class_code').value) {
        loadSemesters();
    }
});
</script>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
