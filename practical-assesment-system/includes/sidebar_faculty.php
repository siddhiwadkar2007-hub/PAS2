<!-- ==========================================
     Sidebar - Faculty Dashboard
========================================== -->

<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>

<aside class="sidebar closed">

    <!-- Sidebar Logo -->

    <div class="sidebar-logo">

        <img src="/practical-assesment-system/assets/images/logos/logo.png"
             alt="PAS ERP Logo"
             class="logo">

        <div class="logo-text">

            <h2>PAS ERP</h2>

            <p>Practical Assessment System</p>

        </div>

    </div>

    <nav class="sidebar-menu">

        <!-- HOME -->

        <a href="../../modules/dashboard/faculty_dashboard.php"
           class="<?= ($currentPage == 'faculty_dashboard.php') ? 'active' : ''; ?>">

            <i class="bi bi-house-door-fill"></i>

            <span>Home</span>

        </a>

        <!-- PRACTICALS -->

        <div class="menu-heading">

            <i class="bi bi-journal-bookmark-fill"></i>

            <span>Practicals</span>

        </div>

        <a href="../../modules/practical_management/create_practical.php">

            <i class="bi bi-plus-square-fill"></i>

            <span>Create Practical</span>

        </a>

        <a href="../../modules/practical_management/practical_history.php">

            <i class="bi bi-card-list"></i>

            <span>All Practicals</span>

        </a>

        <!-- ATTENDANCE -->

        <div class="menu-heading">

            <i class="bi bi-calendar-check-fill"></i>

            <span>Attendance</span>

        </div>

        <a href="../../modules/attendance/mark_attendance.php">

            <i class="bi bi-pencil-square"></i>

            <span>Mark Attendance</span>

        </a>

        <a href="../../modules/attendance/view_attendance.php">

            <i class="bi bi-eye-fill"></i>

            <span>View Attendance</span>

        </a>

        <!-- ASSESSMENT -->

        <div class="menu-heading">

            <i class="bi bi-clipboard-check-fill"></i>

            <span>Assessment</span>

        </div>

        <a href="../../modules/assessment/mark_assessment.php">

            <i class="bi bi-pencil-fill"></i>

            <span>Mark Assessment</span>

        </a>

        <a href="../../modules/assessment/view_assessment.php">

            <i class="bi bi-card-checklist"></i>

            <span>View Assessment</span>

        </a>

        <!-- DEADLINES -->

        <div class="menu-heading">

            <i class="bi bi-calendar-event-fill"></i>

            <span>Deadlines</span>

        </div>

        <a href="../../modules/deadlines/create_deadline.php">

            <i class="bi bi-plus-circle-fill"></i>

            <span>Create Deadline</span>

        </a>

        <a href="../../modules/deadlines/view_deadlines.php">

            <i class="bi bi-calendar2-week-fill"></i>

            <span>View Deadlines</span>

        </a>

        <!-- REPORTS -->

        <div class="menu-heading">

            <i class="bi bi-file-earmark-text-fill"></i>

            <span>Reports</span>

        </div>

        <a href="../../modules/reports/attendance_report.php">

            <i class="bi bi-file-earmark-bar-graph-fill"></i>

            <span>Attendance Report</span>

        </a>

        <a href="../../modules/reports/assessment_report.php">

            <i class="bi bi-file-earmark-spreadsheet-fill"></i>

            <span>Assessment Report</span>

        </a>

        <!-- SETTINGS -->

        <a href="../../modules/dashboard/settings.php">

            <i class="bi bi-gear-fill"></i>

            <span>Settings</span>

        </a>

        <!-- LOGOUT -->

        <a href="../../modules/authentication/logout.php">

            <i class="bi bi-box-arrow-right"></i>

            <span>Logout</span>

        </a>

    </nav>

</aside>