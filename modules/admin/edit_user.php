<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

checkRole(['admin']);

$pdo = getDBConnection();
$uId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitizeInput($_POST['email'] ?? '');
    $status = sanitizeInput($_POST['status'] ?? 'active');

    $stmt = $pdo->prepare("UPDATE users SET email = ?, status = ? WHERE id = ?");
    $stmt->execute([$email, $status, $uId]);
    logAudit('EDIT_USER', "Updated User ID #{$uId}");
    header("Location: " . BASE_URL . "modules/admin/add_user.php");
    exit();
}

$pageTitle = "Edit User - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';

$uData = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$uData->execute([$uId]);
$usr = $uData->fetch();
?>

<div class="container-fluid p-4">
    <div class="card-custom p-4 max-w-600">
        <h5 class="fw-bold text-primary mb-3">Edit User Account #<?php echo $usr['id'] ?? ''; ?></h5>
        <form action="" method="POST">
            <div class="mb-3">
                <label class="form-label font-weight-bold">Username</label>
                <input type="text" class="form-control" value="<?php echo htmlspecialchars($usr['username'] ?? ''); ?>" disabled>
            </div>
            <div class="mb-3">
                <label class="form-label font-weight-bold">Email Address</label>
                <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($usr['email'] ?? ''); ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label font-weight-bold">Account Status</label>
                <select name="status" class="form-select">
                    <option value="active" <?php echo (($usr['status'] ?? '') === 'active') ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo (($usr['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn btn-oxford">Save Changes</button>
            <a href="<?php echo BASE_URL; ?>modules/admin/add_user.php" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
