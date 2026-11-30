<?php
$pageTitle = "All User Accounts - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();

$roleFilter = sanitizeInput($_GET['role'] ?? '');
$statusFilter = sanitizeInput($_GET['status'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Build Query
$whereClause = "WHERE 1=1";
$params = [];

if (!empty($roleFilter)) {
    $whereClause .= " AND u.role_key = ?";
    $params[] = $roleFilter;
}
if (!empty($statusFilter)) {
    $whereClause .= " AND u.status = ?";
    $params[] = $statusFilter;
}
if (!empty($search)) {
    $whereClause .= " AND (u.username LIKE ? OR u.email LIKE ? OR u.role_key LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Count total
$countQuery = "SELECT COUNT(*) FROM users u {$whereClause}";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch Paginated
$dataQuery = "
    SELECT u.id, u.username, u.email, u.role_key, u.status, u.created_at 
    FROM users u 
    {$whereClause} 
    ORDER BY u.id DESC 
    LIMIT {$limit} OFFSET {$offset}
";
$dataStmt = $pdo->prepare($dataQuery);
$dataStmt->execute($params);
$allUsers = $dataStmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-people-fill me-2"></i> All System User Accounts</h4>
            <p class="text-muted small mb-0">Complete master directory of user credentials, system roles, and account statuses</p>
        </div>
        <a href="<?php echo BASE_URL; ?>modules/admin/add_user.php" class="btn btn-oxford">
            <i class="bi bi-person-plus me-1"></i> Add New User
        </a>
    </div>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="all_users.php" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label font-weight-bold">Search Users</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search by username, email, or PRN..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Filter by Role</label>
                <select name="role" class="form-select">
                    <option value="">-- All Roles --</option>
                    <option value="student" <?php echo ($roleFilter === 'student') ? 'selected' : ''; ?>>Student</option>
                    <option value="faculty" <?php echo ($roleFilter === 'faculty') ? 'selected' : ''; ?>>Faculty</option>
                    <option value="gfm" <?php echo ($roleFilter === 'gfm') ? 'selected' : ''; ?>>GFM</option>
                    <option value="hod" <?php echo ($roleFilter === 'hod') ? 'selected' : ''; ?>>HOD</option>
                    <option value="admin" <?php echo ($roleFilter === 'admin') ? 'selected' : ''; ?>>Admin</option>
                    <option value="parent" <?php echo ($roleFilter === 'parent') ? 'selected' : ''; ?>>Parent</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Filter by Status</label>
                <select name="status" class="form-select">
                    <option value="">-- All Statuses --</option>
                    <option value="active" <?php echo ($statusFilter === 'active') ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo ($statusFilter === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Filter</button>
                <a href="all_users.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Users Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> accounts
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>User ID</th>
                        <th>Username / PRN</th>
                        <th>Email Address</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Created Date</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($allUsers)): ?>
                        <?php foreach ($allUsers as $u): ?>
                            <tr>
                                <td>#<?php echo $u['id']; ?></td>
                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($u['username']); ?></td>
                                <td><?php echo htmlspecialchars($u['email']); ?></td>
                                <td><span class="badge bg-secondary text-uppercase"><?php echo htmlspecialchars($u['role_key']); ?></span></td>
                                <td><span class="badge bg-success">Active</span></td>
                                <td><small class="text-muted"><?php echo date('Y-m-d', strtotime($u['created_at'])); ?></small></td>
                                <td class="text-center">
                                    <a href="<?php echo BASE_URL; ?>modules/admin/edit_user.php?id=<?php echo $u['id']; ?>" class="btn btn-sm btn-outline-primary me-1" title="Edit User"><i class="bi bi-pencil me-1"></i> Edit</a>
                                    <a href="<?php echo BASE_URL; ?>modules/admin/delete_user.php?id=<?php echo $u['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this user?');" title="Delete User"><i class="bi bi-trash me-1"></i> Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No user accounts found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_users.php', $_GET); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
