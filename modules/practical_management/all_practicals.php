<?php
$pageTitle = "All Practical Experiments - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkRole(['faculty', 'gfm', 'hod', 'admin']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];

$subjectId = (int)($_GET['subject_id'] ?? 0);
$search = sanitizeInput($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Fetch subjects for filter dropdown
$subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();

// Build Query
$whereClause = "WHERE 1=1";
$params = [];

if ($subjectId > 0) {
    $whereClause .= " AND p.subject_id = ?";
    $params[] = $subjectId;
}

if (!empty($search)) {
    $whereClause .= " AND (p.experiment_title LIKE ? OR p.experiment_no LIKE ? OR s.subject_name LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Count total records
$countQuery = "
    SELECT COUNT(*) 
    FROM practicals p 
    JOIN subjects s ON p.subject_id = s.id 
    {$whereClause}
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch Paginated Records
$dataQuery = "
    SELECT p.*, s.subject_name, s.subject_code 
    FROM practicals p 
    JOIN subjects s ON p.subject_id = s.id 
    {$whereClause} 
    ORDER BY p.id DESC 
    LIMIT {$limit} OFFSET {$offset}
";
$dataStmt = $pdo->prepare($dataQuery);
$dataStmt->execute($params);
$practicalsList = $dataStmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-journal-text me-2"></i> All Practical Experiments</h4>
            <p class="text-muted small mb-0">Complete catalog of practical sessions with search, filters, and management actions</p>
        </div>
        <a href="<?php echo BASE_URL; ?>modules/practical_management/create_practical.php" class="btn btn-oxford">
            <i class="bi bi-plus-circle me-1"></i> Create Practical
        </a>
    </div>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="all_practicals.php" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label font-weight-bold">Instant Search</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search experiment title, exp #, or subject..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label font-weight-bold">Filter by Subject</label>
                <select name="subject_id" class="form-select">
                    <option value="">-- All Subjects --</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>" <?php echo ($subjectId == $sub['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Apply Filters</button>
                <a href="all_practicals.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Practicals Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> total experiments
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Exp #</th>
                        <th>Experiment Title</th>
                        <th>Subject Name</th>
                        <th>Practical Date</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($practicalsList)): ?>
                        <?php foreach ($practicalsList as $p): ?>
                            <tr>
                                <td><span class="badge bg-primary">Exp <?php echo $p['experiment_no']; ?></span></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($p['experiment_title']); ?></td>
                                <td><span class="fw-bold text-oxford"><?php echo htmlspecialchars($p['subject_name']); ?> (<?php echo htmlspecialchars($p['subject_code']); ?>)</span></td>
                                <td><small class="text-muted"><?php echo htmlspecialchars($p['practical_date']); ?></small></td>
                                <td class="text-center">
                                    <a href="<?php echo BASE_URL; ?>modules/attendance/mark_attendance.php?practical_id=<?php echo $p['id']; ?>" class="btn btn-sm btn-outline-success me-1" title="Mark Attendance">
                                        <i class="bi bi-calendar-check me-1"></i> Attendance
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>modules/assessment/mark_assessment.php?practical_id=<?php echo $p['id']; ?>" class="btn btn-sm btn-oxford" title="Evaluate Marks">
                                        <i class="bi bi-pencil-square me-1"></i> Evaluate
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">No practical experiments found matching your filter criteria.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_practicals.php', $_GET); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
