<?php
$pageTitle = "System Audit Logs - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkRole(['admin']);

$pdo = getDBConnection();
$search = sanitizeInput($_GET['search'] ?? '');
$actionFilter = sanitizeInput($_GET['action_filter'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

// Fetch unique actions for filter
$actions = $pdo->query("SELECT DISTINCT action FROM audit_logs ORDER BY action ASC")->fetchAll(PDO::FETCH_COLUMN);

// Build Query
$whereClause = "WHERE 1=1";
$params = [];

if (!empty($actionFilter)) {
    $whereClause .= " AND action = ?";
    $params[] = $actionFilter;
}
if (!empty($search)) {
    $whereClause .= " AND (username LIKE ? OR action LIKE ? OR description LIKE ? OR ip_address LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Count total logs
$countQuery = "SELECT COUNT(*) FROM audit_logs {$whereClause}";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch paginated logs
$dataQuery = "
    SELECT * 
    FROM audit_logs 
    {$whereClause} 
    ORDER BY id DESC 
    LIMIT {$limit} OFFSET {$offset}
";
$dataStmt = $pdo->prepare($dataQuery);
$dataStmt->execute($params);
$logs = $dataStmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-shield-check me-2"></i> System Audit &amp; Activity Logs</h4>
            <p class="text-muted small mb-0">Complete security auditing, IP tracking, and system activity history</p>
        </div>
    </div>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="audit_logs.php" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label font-weight-bold">Instant Search Logs</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search username, action, description, or IP address..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label font-weight-bold">Filter by Action Type</label>
                <select name="action_filter" class="form-select">
                    <option value="">-- All Actions --</option>
                    <?php foreach ($actions as $act): ?>
                        <option value="<?php echo htmlspecialchars($act); ?>" <?php echo ($actionFilter === $act) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($act); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Filter Logs</button>
                <a href="audit_logs.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Logs Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> activity log entries
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="auditLogsTable">
                <thead class="table-light">
                    <tr>
                        <th>Log ID</th>
                        <th>User ID</th>
                        <th>Username</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>IP Address</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($logs)): ?>
                        <?php foreach ($logs as $l): ?>
                            <tr>
                                <td>#<?php echo $l['id']; ?></td>
                                <td><?php echo $l['user_id'] ? '#' . $l['user_id'] : 'Guest'; ?></td>
                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($l['username'] ?? 'System'); ?></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($l['action']); ?></span></td>
                                <td><?php echo htmlspecialchars($l['description']); ?></td>
                                <td><code><?php echo htmlspecialchars($l['ip_address']); ?></code></td>
                                <td><small class="text-muted"><?php echo $l['created_at']; ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No audit logs found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'audit_logs.php', $_GET); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
