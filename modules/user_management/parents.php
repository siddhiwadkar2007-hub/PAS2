<?php
$pageTitle = "Parent Accounts - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$search = sanitizeInput($_GET['search'] ?? '');

$query = "
    SELECT p.*, s.name AS student_name, s.prn AS student_prn, s.roll_no 
    FROM parents p 
    JOIN students s ON p.student_id = s.id 
";

if (!empty($search)) {
    $query .= " WHERE (p.name LIKE :s OR p.email LIKE :s OR s.name LIKE :s OR s.prn LIKE :s OR s.roll_no LIKE :s)";
}

$query .= " ORDER BY p.id DESC LIMIT 5";

$stmt = $pdo->prepare($query);
if (!empty($search)) {
    $stmt->execute(['s' => "%{$search}%"]);
} else {
    $stmt->execute();
}
$parentsList = $stmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-people me-2"></i> Parent Account Registry</h4>
            <p class="text-muted small mb-0">Linked Parent Accounts (Mapped via Student ZPRN)</p>
        </div>
    </div>

    <!-- Search Column Card -->
    <div class="card-custom p-3 mb-4">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-9">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control table-search-input" data-table="parentsTable" placeholder="Instant Search Parents by Parent Name, Student Name, Student ZPRN, or Roll No..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100">Search Parents</button>
                <a href="parents.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Parents Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-person-lines-fill me-2"></i> Recent Parent Accounts (Latest 5)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="parentsTable">
                <thead class="table-light">
                    <tr>
                        <th>Parent Name</th>
                        <th>Email / Username</th>
                        <th>Linked Ward (Student)</th>
                        <th>Student ZPRN</th>
                        <th>Roll No</th>
                        <th>Access Privileges</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($parentsList)): ?>
                        <?php foreach ($parentsList as $p): ?>
                            <tr>
                                <td class="fw-bold"><?php echo htmlspecialchars($p['name']); ?></td>
                                <td><?php echo htmlspecialchars($p['email']); ?></td>
                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($p['student_name']); ?></td>
                                <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($p['student_prn']); ?></span></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($p['roll_no']); ?></span></td>
                                <td><span class="badge bg-success">View Only (Reports &amp; Attendance)</span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-3">No parent accounts found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-3 pt-2 border-top text-center">
            <a href="<?php echo BASE_URL; ?>modules/user_management/all_users.php?role=parent" class="btn btn-outline-primary w-100 fw-bold">
                <i class="bi bi-grid-3x3-gap-fill me-1"></i> View All Parent Accounts <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
