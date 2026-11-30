<?php
// ========================================
// HOD Dashboard
// Practical Assessment System
// ========================================

/* ==========================================
   Temporary Data
   (Will come from MySQL later)
========================================== */

$hodName = "Head of Department";

$totalFaculty = 35;
$totalStudents = 620;
$pendingApprovals = 12;
$departmentAttendance = "91";
$totalSubjects = 18;

/* ==========================================
   Temporary Announcements
========================================== */

$announcements = [

    [
        "title" => "Faculty Meeting",
        "message" => "Meeting scheduled on Monday at 11:00 AM",
        "icon" => "bi-people-fill",
        "color" => "blue"
    ],

    [
        "title" => "Laboratory Maintenance",
        "message" => "Electronics Lab will remain closed on Friday",
        "icon" => "bi-tools",
        "color" => "orange"
    ],

    [
        "title" => "Department Circular",
        "message" => "Submit monthly reports before Saturday",
        "icon" => "bi-megaphone-fill",
        "color" => "green"
    ]

];

/* ==========================================
   Temporary Deadlines
========================================== */

$deadlines = [

    [
        "title" => "Internal Assessment",
        "date" => "25 July 2026",
        "icon" => "bi-calendar-event-fill",
        "color" => "red"
    ],

    [
        "title" => "Project Submission",
        "date" => "28 July 2026",
        "icon" => "bi-file-earmark-text-fill",
        "color" => "orange"
    ],

    [
        "title" => "Practical Viva",
        "date" => "30 July 2026",
        "icon" => "bi-mortarboard-fill",
        "color" => "blue"
    ]

];

/* ==========================================
   Temporary Top Rank Students
========================================== */

$topStudents = [

    [
        "name" => "Rahul Patil",
        "cgpa" => "9.84",
        "icon" => "bi-trophy-fill",
        "color" => "gold"
    ],

    [
        "name" => "Sneha Kulkarni",
        "cgpa" => "9.78",
        "icon" => "bi-award-fill",
        "color" => "blue"
    ],

    [
        "name" => "Aditi Joshi",
        "cgpa" => "9.71",
        "icon" => "bi-star-fill",
        "color" => "green"
    ]

];

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>HOD Dashboard | Practical Assessment System</title>

<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
rel="stylesheet">

<link rel="stylesheet"
href="../../assets/css/dashboard.css">

</head>

<body class="light-theme">

<div class="dashboard-container">

    <!-- Sidebar -->

    <?php include("../../includes/sidebar_hod.php"); ?>

    <!-- Main Content -->

    <main class="main-content full">

        <!-- Navbar -->

        <?php include("../../includes/navbar_hod.php"); ?>

        <!-- Dashboard Content -->

        <section class="dashboard-content">

            <!-- Welcome Card -->

            <div class="welcome-card">

                <h1>

                    Welcome,
                    <?php echo $hodName; ?> 👋

                </h1>

                <p>

                    Monitor faculty, students, approvals,
                    department activities and academic performance.

                </p>

            </div>
    
            <!-- ==========================================
     HOD Statistics Cards
========================================== -->

<div class="stats-grid">

    <!-- Total Faculty -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon blue">

                <i class="bi bi-person-workspace"></i>

            </div>

        </div>

        <h2><?php echo $totalFaculty; ?></h2>

        <h3>Total Faculty</h3>

    </div>

    <!-- Total Students -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon green">

                <i class="bi bi-mortarboard-fill"></i>

            </div>

        </div>

        <h2><?php echo $totalStudents; ?></h2>

        <h3>Total Students</h3>

    </div>

    <!-- Total Subjects -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon orange">

                <i class="bi bi-book-fill"></i>

            </div>

        </div>

        <h2><?php echo $totalSubjects; ?></h2>

        <h3>Total Subjects</h3>

    </div>

    <!-- Department Attendance -->

    <div class="stat-card">

        <div class="stat-header">

            <div class="stat-icon red">

                <i class="bi bi-bar-chart-fill"></i>

            </div>

        </div>

        <h2><?php echo $departmentAttendance; ?>%</h2>

        <h3>Department Attendance</h3>

    </div>

</div>
<!-- ==========================================
     HOD Bottom Section
========================================== -->

<div class="dashboard-bottom three-column">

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

        <?php foreach($announcements as $announcement){ ?>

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

        <?php foreach($deadlines as $deadline){ ?>

        <div class="announcement-item">

            <div class="announcement-icon <?= $deadline['color']; ?>">

                <i class="bi <?= $deadline['icon']; ?>"></i>

            </div>

            <div>

                <h4><?= $deadline['title']; ?></h4>

                <p>Due : <?= $deadline['date']; ?></p>

            </div>

        </div>

        <?php } ?>

    </div>

    <!-- ==========================
         Top Rank Students
    =========================== -->

    <div class="dashboard-box">

        <div class="box-header">

            <h3>

                <i class="bi bi-trophy-fill"></i>

                Top Rank Students

            </h3>

        </div>

        <?php foreach($topStudents as $student){ ?>

        <div class="announcement-item">

            <div class="announcement-icon <?= $student['color']; ?>">

                <i class="bi <?= $student['icon']; ?>"></i>

            </div>

            <div>

                <h4><?= $student['name']; ?></h4>

                <p>CGPA : <?= $student['cgpa']; ?></p>

            </div>

        </div>

        <?php } ?>

    </div>

</div>
/* ==========================================
   HOD Dashboard - Three Column Layout
========================================== */

.dashboard-bottom.three-column{

    display:grid;

    grid-template-columns:repeat(3,1fr);

    gap:20px;

    margin-top:25px;

}

@media(max-width:1100px){

.dashboard-bottom.three-column{

    grid-template-columns:1fr;

}

}