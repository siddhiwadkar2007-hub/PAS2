<?php
$pageTitle = "Faculty Report - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['hod', 'admin']);

$pdo = getDBConnection();
$facultyPerf = $pdo->query("
    SELECT sp.name, sp.emp_id, u.email,
           COUNT(DISTINCT p.id) AS practicals_created,
           COUNT(DISTINCT att.id) AS attendance_marked,
           COUNT(DISTINCT ass.id) AS assessments_done
    FROM staff_profiles sp
    JOIN users u ON sp.user_id = u.id
    LEFT JOIN practicals p ON u.id = p.faculty_id
    LEFT JOIN attendance att ON u.id = att.marked_by
    LEFT JOIN assessments ass ON u.id = ass.assessed_by
    WHERE u.role_key IN ('faculty', 'gfm', 'hod')
    GROUP BY sp.id
")->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="card-custom p-4">
        <h4 class="fw-bold text-primary mb-3"><i class="bi bi-person-workspace me-2"></i> Faculty Performance &amp; Activity Report</h4>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Emp ID</th>
                        <th>Faculty Name</th>
                        <th>Email</th>
                        <th>Practicals Created</th>
                        <th>Attendance Logs Marked</th>
                        <th>Evaluations Completed</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($facultyPerf as $f): ?>
                        <tr>
                            <td><span class="badge bg-primary"><?php echo htmlspecialchars($f['emp_id']); ?></span></td>
                            <td class="fw-bold"><?php echo htmlspecialchars($f['name']); ?></td>
                            <td><?php echo htmlspecialchars($f['email']); ?></td>
                            <td><?php echo (int)$f['practicals_created']; ?></td>
                            <td><?php echo (int)$f['attendance_marked']; ?></td>
                            <td><?php echo (int)$f['assessments_done']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
