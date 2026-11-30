<?php
// API Endpoint for AJAX Staff Management Allocations Pagination
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$pdo = getDBConnection();
$type = sanitizeInput($_GET['type'] ?? 'subject_teacher');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = max(1, (int)($_GET['per_page'] ?? 15));
$offset = ($page - 1) * $perPage;

$htmlRows = '';
$htmlPagination = '';
$totalRecords = 0;
$totalPages = 1;

if ($type === 'subject_teacher') {
    $totalRecords = (int)$pdo->query("SELECT COUNT(*) FROM subject_faculty")->fetchColumn();
    $totalPages = max(1, ceil($totalRecords / $perPage));

    $stmt = $pdo->prepare("
        SELECT sf.id, s.subject_name, s.subject_code, b.batch_name, b.division, b.class_code, ay.year_code, sem.sem_label,
               COALESCE(sp.name, u.username) AS faculty_name, sp.emp_id
        FROM subject_faculty sf
        JOIN subjects s ON sf.subject_id = s.id
        JOIN batches b ON sf.batch_id = b.id
        JOIN academic_years ay ON s.academic_year_id = ay.id
        JOIN semesters sem ON s.semester_id = sem.id
        JOIN users u ON sf.faculty_user_id = u.id
        LEFT JOIN staff_profiles sp ON u.id = sp.user_id
        ORDER BY ay.year_code DESC, s.subject_name ASC, b.division ASC, b.batch_name ASC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($rows)) {
        foreach ($rows as $idx => $row) {
            $num = $offset + $idx + 1;
            $htmlRows .= '<tr>
                <td>' . $num . '</td>
                <td><span class="badge bg-secondary">' . htmlspecialchars($row['year_code']) . '</span></td>
                <td><span class="badge bg-info text-dark">' . htmlspecialchars($row['class_code']) . '</span></td>
                <td>' . htmlspecialchars($row['sem_label']) . '</td>
                <td><strong>' . htmlspecialchars($row['subject_name']) . '</strong> (' . htmlspecialchars($row['subject_code']) . ')</td>
                <td><span class="badge bg-primary text-white">Div ' . htmlspecialchars($row['division'] ?: 'N/A') . '</span></td>
                <td><span class="badge bg-oxford text-white px-3 py-1 fs-7 fw-bold shadow-sm">' . htmlspecialchars($row['batch_name'] ?: 'N/A') . '</span></td>
                <td><i class="bi bi-person-fill text-primary me-1"></i> <strong>' . htmlspecialchars($row['faculty_name']) . '</strong></td>
                <td><code>' . htmlspecialchars($row['emp_id'] ?: 'N/A') . '</code></td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="staff_management.php?tab=subject_teacher&edit_st=' . $row['id'] . '" class="btn btn-outline-primary" title="Edit Assignment">
                            <i class="bi bi-pencil"></i> Edit
                        </a>
                        <form action="staff_management.php" method="POST" class="d-inline" onsubmit="return confirm(\'Are you sure you want to remove this Subject Teacher assignment?\');">
                            <input type="hidden" name="action_type" value="delete_subject_teacher">
                            <input type="hidden" name="del_id" value="' . $row['id'] . '">
                            <input type="hidden" name="active_tab" value="subject_teacher">
                            <button type="submit" class="btn btn-outline-danger" title="Remove Assignment">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>';
        }
    } else {
        $htmlRows = '<tr><td colspan="10" class="text-center text-muted py-4">No Subject Teacher assignments found.</td></tr>';
    }
}

elseif ($type === 'gfm') {
    ensureGfmRollAllocationsTable($pdo);
    $totalRecords = (int)$pdo->query("SELECT COUNT(*) FROM gfm_roll_allocations")->fetchColumn();
    $totalPages = max(1, ceil($totalRecords / $perPage));

    $stmt = $pdo->prepare("
        SELECT g.*, ay.year_code, sem.sem_label,
               COALESCE(sp.name, u.username) AS faculty_name, sp.emp_id
        FROM gfm_roll_allocations g
        JOIN academic_years ay ON g.academic_year_id = ay.id
        JOIN semesters sem ON g.semester_id = sem.id
        JOIN users u ON g.faculty_user_id = u.id
        LEFT JOIN staff_profiles sp ON u.id = sp.user_id
        ORDER BY ay.year_code DESC, g.class_code ASC, sem.sem_number ASC, g.roll_from ASC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($rows)) {
        foreach ($rows as $idx => $row) {
            $num = $offset + $idx + 1;
            $batchDisp = !empty($row['batch_name']) ? $row['batch_name'] : ('Batch ' . ($row['division'] ?: 'C') . '1');
            $htmlRows .= '<tr>
                <td>' . $num . '</td>
                <td><span class="badge bg-secondary">' . htmlspecialchars($row['year_code']) . '</span></td>
                <td><span class="badge bg-info text-dark">' . htmlspecialchars($row['class_code']) . '</span></td>
                <td>' . htmlspecialchars($row['sem_label']) . '</td>
                <td><span class="badge bg-primary text-white">Div ' . htmlspecialchars($row['division'] ?: 'C') . '</span></td>
                <td><span class="badge bg-oxford text-white px-3 py-1 fs-7 fw-bold shadow-sm">' . htmlspecialchars($batchDisp) . '</span></td>
                <td><span class="badge bg-success">Roll No. ' . (int)$row['roll_from'] . ' - ' . (int)$row['roll_to'] . '</span></td>
                <td><i class="bi bi-person-heart text-danger me-1"></i> <strong>' . htmlspecialchars($row['faculty_name']) . '</strong></td>
                <td><code>' . htmlspecialchars($row['emp_id'] ?: 'N/A') . '</code></td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="staff_management.php?tab=gfm&edit_gfm=' . $row['id'] . '" class="btn btn-outline-primary" title="Edit GFM">
                            <i class="bi bi-pencil"></i> Edit
                        </a>
                        <form action="staff_management.php" method="POST" class="d-inline" onsubmit="return confirm(\'Are you sure you want to remove this GFM assignment?\');">
                            <input type="hidden" name="action_type" value="delete_gfm">
                            <input type="hidden" name="del_id" value="' . $row['id'] . '">
                            <input type="hidden" name="active_tab" value="gfm">
                            <button type="submit" class="btn btn-outline-danger" title="Remove Assignment">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>';
        }
    } else {
        $htmlRows = '<tr><td colspan="10" class="text-center text-muted py-4">No GFM assignments found.</td></tr>';
    }
}

elseif ($type === 'class_teacher') {
    ensureClassTeacherAllocationsTable($pdo);
    $totalRecords = (int)$pdo->query("SELECT COUNT(*) FROM class_teacher_allocations")->fetchColumn();
    $totalPages = max(1, ceil($totalRecords / $perPage));

    $stmt = $pdo->prepare("
        SELECT ct.*, ay.year_code, sem.sem_label,
               COALESCE(sp.name, u.username) AS faculty_name, sp.emp_id
        FROM class_teacher_allocations ct
        JOIN academic_years ay ON ct.academic_year_id = ay.id
        JOIN semesters sem ON ct.semester_id = sem.id
        JOIN users u ON ct.faculty_user_id = u.id
        LEFT JOIN staff_profiles sp ON u.id = sp.user_id
        ORDER BY ay.year_code DESC, ct.class_code ASC, sem.sem_number ASC
        LIMIT :limit OFFSET :offset
    ");
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($rows)) {
        foreach ($rows as $idx => $row) {
            $num = $offset + $idx + 1;
            $htmlRows .= '<tr>
                <td>' . $num . '</td>
                <td><span class="badge bg-secondary">' . htmlspecialchars($row['year_code']) . '</span></td>
                <td><span class="badge bg-info text-dark">' . htmlspecialchars($row['class_code']) . '</span></td>
                <td>' . htmlspecialchars($row['sem_label']) . '</td>
                <td><span class="badge bg-oxford">Division ' . htmlspecialchars($row['division'] ?: 'C') . '</span></td>
                <td><i class="bi bi-person-badge text-primary me-1"></i> <strong>' . htmlspecialchars($row['faculty_name']) . '</strong></td>
                <td><code>' . htmlspecialchars($row['emp_id'] ?: 'N/A') . '</code></td>
                <td class="text-center">
                    <div class="btn-group btn-group-sm">
                        <a href="staff_management.php?tab=class_teacher&edit_ct=' . $row['id'] . '" class="btn btn-outline-primary" title="Edit Class Teacher">
                            <i class="bi bi-pencil"></i> Edit
                        </a>
                        <form action="staff_management.php" method="POST" class="d-inline" onsubmit="return confirm(\'Are you sure you want to remove this Class Teacher assignment?\');">
                            <input type="hidden" name="action_type" value="delete_class_teacher">
                            <input type="hidden" name="del_id" value="' . $row['id'] . '">
                            <input type="hidden" name="active_tab" value="class_teacher">
                            <button type="submit" class="btn btn-outline-danger" title="Remove Class Teacher">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>';
        }
    } else {
        $htmlRows = '<tr><td colspan="8" class="text-center text-muted py-4">No Class Teacher assignments found.</td></tr>';
    }
}

// Generate AJAX Pagination HTML
if ($totalPages > 1) {
    $htmlPagination .= '<nav aria-label="Table Navigation" class="mt-3"><ul class="pagination pagination-sm justify-content-center mb-0">';
    
    // Prev
    if ($page > 1) {
        $htmlPagination .= '<li class="page-item"><a class="page-link" href="#" onclick="loadAllocationsPage(\'' . $type . '\', ' . ($page - 1) . '); return false;"><i class="bi bi-chevron-left"></i> Prev</a></li>';
    } else {
        $htmlPagination .= '<li class="page-item disabled"><span class="page-link"><i class="bi bi-chevron-left"></i> Prev</span></li>';
    }

    // Numbered
    for ($p = 1; $p <= $totalPages; $p++) {
        if ($p == $page) {
            $htmlPagination .= '<li class="page-item active"><span class="page-link bg-primary border-primary">' . $p . '</span></li>';
        } else {
            $htmlPagination .= '<li class="page-item"><a class="page-link" href="#" onclick="loadAllocationsPage(\'' . $type . '\', ' . $p . '); return false;">' . $p . '</a></li>';
        }
    }

    // Next
    if ($page < $totalPages) {
        $htmlPagination .= '<li class="page-item"><a class="page-link" href="#" onclick="loadAllocationsPage(\'' . $type . '\', ' . ($page + 1) . '); return false;">Next <i class="bi bi-chevron-right"></i></a></li>';
    } else {
        $htmlPagination .= '<li class="page-item disabled"><span class="page-link">Next <i class="bi bi-chevron-right"></i></span></li>';
    }

    $htmlPagination .= '</ul></nav>';
}

echo json_encode([
    'success' => true,
    'html_rows' => $htmlRows,
    'html_pagination' => $htmlPagination,
    'total_records' => $totalRecords,
    'current_page' => $page,
    'total_pages' => $totalPages
]);
