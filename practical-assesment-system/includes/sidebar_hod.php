<!-- ==========================================
     Sidebar - HOD Dashboard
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

        <a href="../../modules/dashboard/hod_dashboard.php"
           class="<?= ($currentPage == 'hod_dashboard.php') ? 'active' : ''; ?>">

            <i class="bi bi-house-door-fill"></i>

            <span>Home</span>

        </a>
        <!-- USER MANAGEMENT -->

<div class="menu-heading">

    <i class="bi bi-people-fill"></i>

    <span>User Management</span>

</div>

<a href="../../modules/admin/all_users.php"
   class="<?= ($currentPage == 'all_users.php') ? 'active' : ''; ?>">

    <i class="bi bi-list-ul"></i>

    <span>All Users</span>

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

<a href="../../modules/attendance/edit_attendance.php">

    <i class="bi bi-pencil-fill"></i>

    <span>Edit Attendance</span>

</a>
<!-- ==========================================
     ASSESSMENT
========================================== -->

<div class="menu-heading">

    <i class="bi bi-clipboard-check-fill"></i>

    <span>Assessment</span>

</div>

<a href="../../modules/assessment/mark_assessment.php">

    <i class="bi bi-pencil-square"></i>

    <span>Mark Assessment</span>

</a>

<a href="../../modules/assessment/edit_assessment.php">

    <i class="bi bi-pencil-fill"></i>

    <span>Edit Assessment</span>

</a>
<!-- ==========================================
     REPORTS
========================================== -->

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
<!-- ==========================================
     SETTINGS
========================================== -->

<a href="../../modules/dashboard/settings.php">

    <i class="bi bi-gear-fill"></i>

    <span>Settings</span>

</a>

<!-- ==========================================
     LOGOUT
========================================== -->

<a href="../../modules/authentication/logout.php">

    <i class="bi bi-box-arrow-right"></i>

    <span>Logout</span>

</a>

</nav>

</aside>