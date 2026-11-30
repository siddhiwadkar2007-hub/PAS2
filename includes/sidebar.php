<?php
if (!isset($_SESSION['user_id'])) {
    return;
}

$role = $_SESSION['role_key'] ?? '';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<nav id="sidebar" class="no-print">
    <div class="sidebar-header d-flex align-items-center gap-2">
        <div class="bg-white text-primary rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 38px; height: 38px; font-size: 1.1rem;">
            ERP
        </div>
        <div>
            <h4 class="mb-0 fs-6">Practical Assessment</h4>
            <small class="text-white-50 fs-7">Lab Performance ERP</small>
        </div>
    </div>

    <div class="sidebar-scroll-container">
        <ul class="components flex-grow-1">
        <?php if ($role === 'student'): ?>
            <li class="<?php echo ($currentPage === 'student_dashboard.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/dashboard/student_dashboard.php">
                    <i class="bi bi-speedometer2"></i> Student Dashboard
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'view_attendance.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/view_attendance.php">
                    <i class="bi bi-calendar-check"></i> Attendance
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'view_assessment.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/assessment/view_assessment.php">
                    <i class="bi bi-pencil-square"></i> Assessment
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'final_marksheet.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/final_marksheet.php">
                    <i class="bi bi-award"></i> Marksheet
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'syllabus.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/syllabus/syllabus.php">
                    <i class="bi bi-book"></i> Syllabus
                </a>
            </li>
            <li class="sidebar-category text-white-50 px-3 pt-3 pb-1 text-uppercase fw-bold style-font-size-075">
                Reports
            </li>
            <li class="<?php echo ($currentPage === 'subject_attendance_report.php' || $currentPage === 'attendance_report.php' || $currentPage === 'all_attendance_reports.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/subject_attendance_report.php">
                    <i class="bi bi-clipboard-data"></i> Attendance Report
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'subject_assessment_report.php' || $currentPage === 'assesment_report.php' || $currentPage === 'all_assessment_reports.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/subject_assessment_report.php">
                    <i class="bi bi-file-earmark-bar-graph"></i> Assessment Report
                </a>
            </li>

        <?php elseif ($role === 'parent'): ?>
            <li class="<?php echo ($currentPage === 'parent_dashboard.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/dashboard/parent_dashboard.php">
                    <i class="bi bi-speedometer2"></i> Parent Dashboard
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'view_attendance.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/view_attendance.php">
                    <i class="bi bi-calendar-check"></i> Attendance
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'view_assessment.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/assessment/view_assessment.php">
                    <i class="bi bi-pencil-square"></i> Assessment
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'final_marksheet.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/final_marksheet.php">
                    <i class="bi bi-award"></i> Marksheet
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'syllabus.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/syllabus/syllabus.php">
                    <i class="bi bi-book"></i> Syllabus
                </a>
            </li>
            <li class="sidebar-category text-white-50 px-3 pt-3 pb-1 text-uppercase fw-bold style-font-size-075">
                Reports
            </li>
            <li class="<?php echo ($currentPage === 'subject_attendance_report.php' || $currentPage === 'attendance_report.php' || $currentPage === 'all_attendance_reports.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/subject_attendance_report.php">
                    <i class="bi bi-clipboard-data"></i> Attendance Report
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'subject_assessment_report.php' || $currentPage === 'assesment_report.php' || $currentPage === 'all_assessment_reports.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/subject_assessment_report.php">
                    <i class="bi bi-file-earmark-bar-graph"></i> Assessment Report
                </a>
            </li>

        <?php elseif ($role === 'faculty'): ?>
            <li class="<?php echo ($currentPage === 'faculty_dashboard.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/dashboard/faculty_dashboard.php">
                    <i class="bi bi-speedometer2"></i> Dashboard
                </a>
            </li>
            <li class="<?php echo in_array($currentPage, ['create_practical.php', 'all_practicals.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/practical_management/create_practical.php">
                    <i class="bi bi-journal-plus"></i> Create Practical
                </a>
            </li>
            <li class="<?php echo in_array($currentPage, ['mark_attendance.php', 'view_attendance.php', 'edit_attendance.php', 'all_attendance.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/mark_attendance.php">
                    <i class="bi bi-calendar-check"></i> Mark Attendance
                </a>
            </li>
            <li class="<?php echo in_array($currentPage, ['mark_assessment.php', 'regularity.php', 'view_assessment.php', 'edit_assessment.php', 'all_assessments.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/assessment/mark_assessment.php">
                    <i class="bi bi-pencil-square"></i> Continuous Assessment
                </a>
            </li>
            <li class="<?php echo in_array($currentPage, ['attendance_report.php', 'subject_attendance_report.php', 'all_attendance_reports.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/attendance_report.php">
                    <i class="bi bi-clipboard-data"></i> Attendance Report
                </a>
            </li>
            <li class="<?php echo in_array($currentPage, ['assesment_report.php', 'assessment_report.php', 'subject_assessment_report.php', 'all_assessment_reports.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/assesment_report.php">
                    <i class="bi bi-file-earmark-bar-graph"></i> Assessment Report
                </a>
            </li>
            <li class="<?php echo in_array($currentPage, ['final_marksheet.php', 'practical_marksheet_division.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/practical_marksheet_division.php">
                    <i class="bi bi-award"></i> Marksheet
                </a>
            </li>
            <li class="<?php echo ($currentPage === 'syllabus.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/syllabus/syllabus.php">
                    <i class="bi bi-book"></i> Syllabus
                </a>
            </li>

        <?php elseif (in_array($role, ['admin', 'hod', 'gfm', 'class_teacher'])): ?>
            <!-- 1. Dashboard -->
            <?php if ($role === 'admin'): ?>
                <li class="<?php echo ($currentPage === 'admin_dashboard.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/dashboard/admin_dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </li>
            <?php elseif ($role === 'hod'): ?>
                <li class="<?php echo ($currentPage === 'hod_dashboard.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/dashboard/hod_dashboard.php">
                        <i class="bi bi-speedometer2"></i> HOD Dashboard
                    </a>
                </li>
            <?php elseif ($role === 'gfm'): ?>
                <li class="<?php echo ($currentPage === 'gfm_dashboard.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/dashboard/gfm_dashboard.php">
                        <i class="bi bi-speedometer2"></i> GFM Dashboard
                    </a>
                </li>
            <?php else: ?>
                <li class="<?php echo ($currentPage === 'class_teacher_dashboard.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/dashboard/class_teacher_dashboard.php">
                        <i class="bi bi-speedometer2"></i> Class Teacher Dashboard
                    </a>
                </li>
            <?php endif; ?>

            <!-- Create & Edit Batches -->
            <?php if (in_array($role, ['admin', 'hod'])): ?>
                <li class="<?php echo (in_array($currentPage, ['manage_batches.php', 'edit_batches.php'])) ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/practical_management/manage_batches.php">
                        <i class="bi bi-diagram-3-fill me-1"></i> Create &amp; Edit Batches
                    </a>
                </li>
            <?php endif; ?>

            <!-- 4. Staff Allocation (renamed from Staff Management) -->
            <?php if (in_array($role, ['admin', 'hod'])): ?>
                <li class="<?php echo ($currentPage === 'staff_management.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/user_management/staff_management.php">
                        <i class="bi bi-person-gear"></i> Staff Allocation
                    </a>
                </li>
            <?php endif; ?>

            <!-- 5. View Attendance -->
            <li class="<?php echo in_array($currentPage, ['view_attendance.php', 'edit_attendance.php', 'all_attendance.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/view_attendance.php">
                    <i class="bi bi-eye"></i> View Attendance
                </a>
            </li>

            <!-- 6. View Assessment -->
            <li class="<?php echo in_array($currentPage, ['view_assessment.php', 'edit_assessment.php', 'all_assessments.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/assessment/view_assessment.php">
                    <i class="bi bi-pencil"></i> View Assessment
                </a>
            </li>

            <!-- 7. Attendance Report -->
            <li class="<?php echo in_array($currentPage, ['attendance_report.php', 'all_attendance_reports.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/attendance/attendance_report.php">
                    <i class="bi bi-clipboard-data"></i> Attendance Report
                </a>
            </li>

            <!-- 8. Assessment Report -->
            <li class="<?php echo in_array($currentPage, ['assesment_report.php', 'assessment_report.php', 'all_assessment_reports.php']) ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/assesment_report.php">
                    <i class="bi bi-file-earmark-bar-graph"></i> Assessment Report
                </a>
            </li>

            <!-- 9. Marksheet (Division Wise) -->
            <?php if ($role !== 'gfm'): ?>
            <li class="<?php echo ($currentPage === 'practical_marksheet_division.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/reports/practical_marksheet_division.php">
                    <i class="bi bi-file-earmark-spreadsheet"></i> Marksheet (Division Wise)
                </a>
            </li>
            <?php endif; ?>

            <!-- 10. Syllabus -->
            <li class="<?php echo ($currentPage === 'syllabus.php') ? 'active' : ''; ?>">
                <a href="<?php echo BASE_URL; ?>modules/syllabus/syllabus.php">
                    <i class="bi bi-book"></i> Syllabus
                </a>
            </li>

            <?php if ($role === 'hod'): ?>
                <li class="<?php echo ($currentPage === 'assessment_access.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/admin/assessment_access.php">
                        <i class="bi bi-shield-lock"></i> Assessment Access Control
                    </a>
                </li>
            <?php endif; ?>

            <!-- 11. System Audit Logs & Database Backup -->
            <?php if ($role === 'admin'): ?>
                <li class="<?php echo ($currentPage === 'audit_logs.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/admin/audit_logs.php">
                        <i class="bi bi-shield-check"></i> System Audit Logs
                    </a>
                </li>
                <li class="<?php echo ($currentPage === 'backup.php') ? 'active' : ''; ?>">
                    <a href="<?php echo BASE_URL; ?>modules/admin/backup.php">
                        <i class="bi bi-database-down"></i> Database Backup
                    </a>
                </li>
            <?php endif; ?>
        <?php endif; ?>
        </ul>
    </div>

    <div class="sidebar-footer p-3 border-top border-white-10">
        <a href="<?php echo BASE_URL; ?>modules/authentication/logout.php" class="btn btn-sm btn-outline-light w-100 text-center">
            <i class="bi bi-box-arrow-right me-1"></i> Logout
        </a>
    </div>
</nav>

<!-- Main Content Area Wrapper -->
<div id="content">
