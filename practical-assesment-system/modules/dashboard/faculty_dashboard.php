<?php
// ========================================
// Faculty Dashboard
// Practical Assessment System
// ========================================

/* ==========================================
   Temporary Data
   (Will come from MySQL later)
========================================== */

$facultyName = "Faculty";

$todaysPracticals = 5;
$pendingAssessments = 8;
$attendanceToday = "92%";
$averageScore = "84%";

/* ==========================================
   Temporary Announcements
========================================== */

$announcements = [

    [
        "title" => "Physics Practical Schedule Updated",
        "message" => "Lab timings changed from 10:00 AM",
        "icon" => "bi-info-circle-fill",
        "color" => "blue"
    ],

    [
        "title" => "Internal Viva Begins Next Week",
        "message" => "Prepare practical records before Monday",
        "icon" => "bi-check-circle-fill",
        "color" => "green"
    ],

    [
        "title" => "Laboratory Maintenance",
        "message" => "Electronics Lab Closed on Friday",
        "icon" => "bi-exclamation-circle-fill",
        "color" => "orange"
    ]

];

/* ==========================================
   Temporary Deadlines
========================================== */

$deadlines = [

    [
        "title" => "Physics Journal Submission",
        "date" => "25 July 2026",
        "icon" => "bi-clock-fill",
        "color" => "red"
    ],

    [
        "title" => "Java Practical Assessment",
        "date" => "27 July 2026",
        "icon" => "bi-alarm-fill",
        "color" => "orange"
    ],

    [
        "title" => "DBMS Record Submission",
        "date" => "30 July 2026",
        "icon" => "bi-calendar-check-fill",
        "color" => "blue"
    ]

];

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Faculty Dashboard | Practical Assessment System</title>

<!-- Bootstrap Icons -->

<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<!-- Google Font -->

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
rel="stylesheet">

<!-- Dashboard CSS -->

<link rel="stylesheet"
href="../../assets/css/dashboard.css">

</head>

<body class="light-theme">

<div class="dashboard-container">

    <!-- Sidebar -->

    <?php include("../../includes/sidebar_faculty.php"); ?>

    <!-- Main Content -->

    <main class="main-content full">

        <!-- Navbar -->

        <?php include("../../includes/navbar_faculty.php"); ?>

        <!-- Dashboard Content -->

        <section class="dashboard-content">

            <!-- Welcome Card -->

            <div class="welcome-card">

                <h1>

                    Welcome,
                    <?php echo $facultyName; ?> 👋

                </h1>

                <p>

                    Manage practicals, attendance, assessments,
                    announcements and upcoming deadlines efficiently.

                </p>

            </div>
            <!-- ==========================================
     Faculty Statistics Cards
========================================== -->

<div class="stats-grid">

    <!-- Today's Classes -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon blue">

                <i class="bi bi-easel-fill"></i>

            </div>

        </div>

        <h2><?php echo $todayClasses; ?></h2>

        <h3>Today's Classes</h3>

    </div>

    <!-- Practicals Conducted -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon green">

                <i class="bi bi-journal-bookmark-fill"></i>

            </div>

        </div>

        <h2><?php echo $practicalsConducted; ?></h2>

        <h3>Practicals Conducted</h3>

    </div>

    <!-- Pending Assessments -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon orange">

                <i class="bi bi-clipboard-check-fill"></i>

            </div>

        </div>

        <h2><?php echo $pendingAssessments; ?></h2>

        <h3>Pending Assessments</h3>

    </div>

    <!-- Average Attendance -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon red">

                <i class="bi bi-bar-chart-fill"></i>

            </div>

        </div>

        <h2><?php echo $averageAttendance; ?>%</h2>

        <h3>Average Attendance</h3>

    </div>

</div>
<!-- ==========================================
     Faculty Bottom Section
========================================== -->

<div class="dashboard-bottom">

    <!-- ==========================
         Announcements
    =========================== -->

    <div class="dashboard-box">

        <div class="box-header">

            <h3>

                <i class="bi bi-megaphone-fill"></i>

                Announcements

            </h3>

        </div>

        <?php foreach ($announcements as $announcement) { ?>

            <div class="announcement-item">

                <div class="announcement-icon <?= $announcement['color']; ?>">

                    <i class="bi <?= $announcement['icon']; ?>"></i>

                </div>

                <div>

                    <h4><?= $announcement['title']; ?></h4>

                    <p><?= $announcement['message']; ?></p>

                </div>

            </div>

        <?php } ?>

    </div>

    <!-- ==========================
         Upcoming Deadlines
    =========================== -->

    <div class="dashboard-box">

        <div class="box-header">

            <h3>

                <i class="bi bi-calendar-event-fill"></i>

                Upcoming Deadlines

            </h3>

        </div>

        <?php foreach ($deadlines as $deadline) { ?>

            <div class="announcement-item">

                <div class="announcement-icon <?= $deadline['color']; ?>">

                    <i class="bi <?= $deadline['icon']; ?>"></i>

                </div>

                <div>

                    <h4><?= $deadline['title']; ?></h4>

                    <p>Due Date : <?= $deadline['date']; ?></p>

                </div>

            </div>

        <?php } ?>

    </div>

</div>
        </section>

    </main>

</div>

<!-- Dashboard JavaScript -->
<script src="../../assets/js/dashboard.js"></script>

</body>

</html>