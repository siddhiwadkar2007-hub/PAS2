<?php
$pageTitle = "Course Syllabus Module - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role_key'];
$isManager = in_array($userRole, ['admin', 'hod']);

$message = '';
$messageType = '';

// Handle Upload / Creation of Syllabus (Admin / HOD only)
if ($isManager && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_syllabus') {
    $subjectId = (int)($_POST['subject_id'] ?? 0);
    $classCode = sanitizeInput($_POST['class_code'] ?? 'FY');
    
    // Fetch selected subject details to auto-generate title without requiring separate Subject Title input
    $subStmt = $pdo->prepare("SELECT subject_name, subject_code FROM subjects WHERE id = ?");
    $subStmt->execute([$subjectId]);
    $subInfo = $subStmt->fetch();
    $title = $subInfo ? ($subInfo['subject_name'] . ' (' . $subInfo['subject_code'] . ') Syllabus') : 'Course Syllabus Document';

    if ($subjectId > 0 && isset($_FILES['syllabus_file']) && $_FILES['syllabus_file']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../../uploads/syllabus/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $_FILES['syllabus_file']['name']);
        $targetFile = $uploadDir . $fileName;

        if (move_uploaded_file($_FILES['syllabus_file']['tmp_name'], $targetFile)) {
            $relPath = 'uploads/syllabus/' . $fileName;
            
            // Delete previous syllabus for same subject & class to prevent duplicates
            $delPrev = $pdo->prepare("DELETE FROM syllabus WHERE subject_id = ? AND class_code = ?");
            $delPrev->execute([$subjectId, $classCode]);

            $stmt = $pdo->prepare("INSERT INTO syllabus (subject_id, class_code, title, file_path, uploaded_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$subjectId, $classCode, $title, $relPath, $userId]);
            
            logAudit('UPLOAD_SYLLABUS', "Uploaded syllabus for Subject: {$title}");
            $message = "Syllabus document for <strong>" . htmlspecialchars($subInfo['subject_name']) . "</strong> uploaded successfully!";
            $messageType = "success";
        } else {
            $message = "Failed to upload syllabus file. Check folder permissions.";
            $messageType = "danger";
        }
    } else {
        $message = "Please select class, subject, and a valid PDF/DOC file.";
        $messageType = "warning";
    }
}

// Handle Delete Syllabus (Admin / HOD only)
if ($isManager && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_syllabus') {
    $sId = (int)($_POST['syllabus_id'] ?? 0);
    if ($sId > 0) {
        $pdo->prepare("DELETE FROM syllabus WHERE id = ?")->execute([$sId]);
        logAudit('DELETE_SYLLABUS', "Deleted Syllabus ID {$sId}");
        $message = "Syllabus entry deleted successfully.";
        $messageType = "success";
    }
}

// Filters & Subject Search
$filterClass = sanitizeInput($_GET['class_code'] ?? '');
$searchSubject = sanitizeInput($_GET['search_subject'] ?? '');

$where = [];
$params = [];
if (!empty($filterClass)) {
    $where[] = "syl.class_code = ?";
    $params[] = $filterClass;
}
if (!empty($searchSubject)) {
    $where[] = "(sub.subject_name LIKE ? OR sub.subject_code LIKE ?)";
    $sParam = "%{$searchSubject}%";
    $params[] = $sParam;
    $params[] = $sParam;
}
$whereClause = !empty($where) ? " WHERE " . implode(' AND ', $where) : "";

$syllabuses = $pdo->prepare("
    SELECT syl.*, sub.subject_name, sub.subject_code, u.username AS uploader_name 
    FROM syllabus syl 
    JOIN subjects sub ON syl.subject_id = sub.id 
    JOIN users u ON syl.uploaded_by = u.id 
    {$whereClause} 
    ORDER BY syl.id DESC
");
$syllabuses->execute($params);
$syllabusList = $syllabuses->fetchAll();

// Subjects list for dropdowns
$allSubjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
?>

<div class="container-fluid p-4">
    <!-- Header Banner -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-book me-2"></i> Course Syllabus Module</h4>
            <p class="text-muted small mb-0">View and manage laboratory course syllabus documents and guidelines</p>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show mb-4" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Prominent Centered Primary Action: Upload New Syllabus Button -->
    <?php if ($isManager): ?>
        <div class="text-center my-4 p-4 bg-white border rounded shadow-sm">
            <h5 class="fw-bold text-dark mb-2">Upload Syllabus Documents</h5>
            <p class="text-muted small mb-3">Upload official syllabus PDFs for subjects across FY, SY, TY, and BY classes.</p>
            <button type="button" class="btn btn-oxford btn-lg px-5 py-3 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#uploadSyllabusModal">
                <i class="bi bi-cloud-upload-fill me-2 fs-5"></i> Upload New Syllabus
            </button>
        </div>
    <?php endif; ?>

    <!-- Search & Filter Card with "Search Subject" -->
    <div class="card-custom p-3 mb-4">
        <form method="GET" action="syllabus.php" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label font-weight-bold">Filter by Class</label>
                <select name="class_code" class="form-select" onchange="this.form.submit()">
                    <option value="">-- All Classes --</option>
                    <option value="FY" <?php echo ($filterClass === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                    <option value="SY" <?php echo ($filterClass === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                    <option value="TY" <?php echo ($filterClass === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                    <option value="BY" <?php echo ($filterClass === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label font-weight-bold">Search Subject</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" name="search_subject" class="form-control" placeholder="Search Subject name or code..." value="<?php echo htmlspecialchars($searchSubject); ?>">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-search me-1"></i> Search Subject</button>
                <a href="syllabus.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Syllabus Table Card -->
    <div class="card-custom p-4 shadow-sm border">
        <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-2">
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-file-earmark-text me-2"></i> Course Syllabus Documents</h5>
            <span class="badge bg-secondary px-3 py-2"><?php echo count($syllabusList); ?> Documents</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Class</th>
                        <th>Subject Name</th>
                        <th>Subject Code</th>
                        <th>Uploaded By</th>
                        <th>Date</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($syllabusList)): ?>
                        <?php foreach ($syllabusList as $syl): ?>
                            <tr>
                                <td><span class="badge bg-info text-dark px-3 py-2"><?php echo htmlspecialchars($syl['class_code']); ?></span></td>
                                <td>
                                    <strong class="text-dark d-block"><?php echo htmlspecialchars($syl['subject_name']); ?></strong>
                                </td>
                                <td><code><?php echo htmlspecialchars($syl['subject_code']); ?></code></td>
                                <td><small class="text-muted"><?php echo htmlspecialchars($syl['uploader_name']); ?></small></td>
                                <td><small><?php echo date('d M Y', strtotime($syl['created_at'])); ?></small></td>
                                <td class="text-center">
                                    <a href="<?php echo BASE_URL . htmlspecialchars($syl['file_path']); ?>" target="_blank" class="btn btn-sm btn-outline-primary me-1" title="View / Download Syllabus">
                                        <i class="bi bi-download me-1"></i> Download File
                                    </a>
                                    <?php if ($isManager): ?>
                                        <form action="syllabus.php" method="POST" class="d-inline-block" onsubmit="return confirm('Are you sure you want to delete this syllabus?');">
                                            <input type="hidden" name="action" value="delete_syllabus">
                                            <input type="hidden" name="syllabus_id" value="<?php echo $syl['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Entry">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No syllabus documents found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Upload Syllabus Modal (Admin / HOD Only) -->
<?php if ($isManager): ?>
<div class="modal fade" id="uploadSyllabusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-oxford text-white">
                <h5 class="modal-title text-white fw-bold"><i class="bi bi-cloud-upload me-2"></i> Upload New Syllabus</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="syllabus.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_syllabus">
                <div class="modal-body p-4">
                    <!-- Class Selection -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Class <span class="text-danger">*</span></label>
                        <select name="class_code" class="form-select" required>
                            <option value="FY">FY (First Year)</option>
                            <option value="SY">SY (Second Year)</option>
                            <option value="TY">TY (Third Year)</option>
                            <option value="BY">BY (Final Year)</option>
                        </select>
                    </div>

                    <!-- Subject Selection Dropdown (Subject Title field removed as requested) -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Select Subject <span class="text-danger">*</span></label>
                        <select name="subject_id" class="form-select" required>
                            <option value="">-- Select Subject --</option>
                            <?php foreach ($allSubjects as $sub): ?>
                                <option value="<?php echo $sub['id']; ?>">
                                    <?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- File Upload -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Syllabus File (PDF / Word) <span class="text-danger">*</span></label>
                        <input type="file" name="syllabus_file" class="form-control" accept=".pdf,.doc,.docx" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-oxford px-4 fw-bold"><i class="bi bi-upload me-1"></i> Upload Syllabus</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
