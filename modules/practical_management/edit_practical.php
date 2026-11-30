<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

checkRole(['faculty', 'gfm', 'hod', 'admin']);

$pdo = getDBConnection();
$pId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitizeInput($_POST['experiment_title'] ?? '');
    $date = $_POST['practical_date'] ?? date('Y-m-d');

    $stmt = $pdo->prepare("UPDATE practicals SET experiment_title = ?, practical_date = ? WHERE id = ?");
    $stmt->execute([$title, $date, $pId]);
    logAudit('EDIT_PRACTICAL', "Updated Practical ID #{$pId}");
    header("Location: " . BASE_URL . "modules/practical_management/create_practical.php?success=1");
    exit();
}

$pageTitle = "Edit Practical - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';

$prac = $pdo->prepare("SELECT * FROM practicals WHERE id = ?");
$prac->execute([$pId]);
$pData = $prac->fetch();
?>

<div class="container-fluid p-4">
    <div class="card-custom p-4 max-w-600">
        <h5 class="fw-bold text-primary mb-3">Edit Practical Experiment #<?php echo $pData['experiment_no'] ?? ''; ?></h5>
        <form action="" method="POST">
            <div class="mb-3">
                <label class="form-label font-weight-bold">Experiment Title</label>
                <input type="text" name="experiment_title" class="form-control" value="<?php echo htmlspecialchars($pData['experiment_title'] ?? ''); ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label font-weight-bold">Practical Date</label>
                <input type="date" name="practical_date" class="form-control" value="<?php echo htmlspecialchars($pData['practical_date'] ?? date('Y-m-d')); ?>" required>
            </div>
            <button type="submit" class="btn btn-oxford">Update Experiment</button>
            <a href="<?php echo BASE_URL; ?>modules/practical_management/create_practical.php" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
