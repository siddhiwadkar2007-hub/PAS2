<?php
$pageTitle = "All Faculty Directory - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkAuth();

$pdo = getDBConnection();

$deptId = (int)($_GET['dept_id'] ?? 0);
$roleFilter = sanitizeInput($_GET['role'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Fetch departments for filter
$departments = $pdo->query("SELECT * FROM departments ORDER BY dept_name ASC")->fetchAll();

// Build Query
$whereClause = "WHERE u.role_key IN ('faculty', 'gfm', 'hod')";
$params = [];

if ($deptId > 0) {
    $whereClause .= " AND sp.department_id = ?";
    $params[] = $deptId;
}
if (!empty($roleFilter)) {
    $whereClause .= " AND u.role_key = ?";
    $params[] = $roleFilter;
}
if (!empty($search)) {
    $whereClause .= " AND (sp.name LIKE ? OR sp.emp_id LIKE ? OR u.email LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Count total
$countQuery = "
    SELECT COUNT(*) 
    FROM staff_profiles sp 
    JOIN users u ON sp.user_id = u.id 
    JOIN departments d ON sp.department_id = d.id 
    {$whereClause}
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch Paginated
$dataQuery = "
    SELECT sp.*, u.email, u.role_key, d.dept_name 
    FROM staff_profiles sp 
    JOIN users u ON sp.user_id = u.id 
    JOIN departments d ON sp.department_id = d.id 
    {$whereClause} 
    ORDER BY sp.id DESC 
    LIMIT {$limit} OFFSET {$offset}
";
$dataStmt = $pdo->prepare($dataQuery);
$dataStmt->execute($params);
$facultyList = $dataStmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-person-badge-fill me-2"></i> All Faculty Directory</h4>
            <p class="text-muted small mb-0">Department teaching staff, instructors, GFMs, and Head of Department directory</p>
        </div>
        <?php if ($_SESSION['role_key'] === 'admin'): ?>
            <a href="<?php echo BASE_URL; ?>modules/admin/add_user.php?role=faculty" class="btn btn-oxford">
                <i class="bi bi-person-plus me-1"></i> Add Faculty
            </a>
        <?php endif; ?>
    </div>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="all_faculty.php" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label font-weight-bold">Search Faculty</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search name, emp ID, or email..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Filter by Department</label>
                <select name="dept_id" class="form-select">
                    <option value="">-- All Departments --</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?php echo $dept['id']; ?>" <?php echo ($deptId == $dept['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($dept['dept_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Filter by Designation</label>
                <select name="role" class="form-select">
                    <option value="">-- All Roles --</option>
                    <option value="faculty" <?php echo ($roleFilter === 'faculty') ? 'selected' : ''; ?>>Faculty</option>
                    <option value="gfm" <?php echo ($roleFilter === 'gfm') ? 'selected' : ''; ?>>GFM</option>
                    <option value="hod" <?php echo ($roleFilter === 'hod') ? 'selected' : ''; ?>>HOD</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Filter</button>
                <a href="all_faculty.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Faculty Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> faculty members
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Emp ID</th>
                        <th>Faculty Name</th>
                        <th>Role / Designation</th>
                        <th>Email Address</th>
                        <th>Phone</th>
                        <th>Department</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($facultyList)): ?>
                        <?php foreach ($facultyList as $f): ?>
                            <tr>
                                <td><span class="badge bg-primary"><?php echo htmlspecialchars($f['emp_id']); ?></span></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($f['name']); ?></td>
                                <td><span class="badge bg-secondary text-uppercase"><?php echo htmlspecialchars($f['role_key']); ?></span></td>
                                <td><?php echo htmlspecialchars($f['email']); ?></td>
                                <td><?php echo htmlspecialchars($f['phone']); ?></td>
                                <td><?php echo htmlspecialchars($f['dept_name']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No faculty records found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_faculty.php', $_GET); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
