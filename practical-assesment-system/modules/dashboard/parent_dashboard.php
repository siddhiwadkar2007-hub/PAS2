<?php

session_start();

$pageTitle = "Parent Dashboard";

include("../../config/database.php");

/*==========================================
  DATABASE READY VARIABLES
==========================================*/

// Logged in Parent Name
$parent_name = "Parent";

// Cards (Temporary)
$attendance = "--";
$timetable = "--";
$assessment = "--";

// Later these values will come from database.

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title><?php echo $pageTitle; ?></title>

<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<link rel="stylesheet"
href="../../assets/css/dashboard.css">

</head>

<body>

<div class="dashboard-container">

    <?php include("../../includes/sidebar_student.php"); ?>

    <main class="main-content full">

        <?php include("../../includes/navbar_parent.php"); ?>

        <section class="dashboard-content">
            <!-- ==========================================
     Welcome Card
========================================== -->

<div class="welcome-card">

    <h1>

        <i class="bi bi-people-fill"></i>

        Welcome,

        <?php echo $parent_name; ?>

    </h1>

    <p>

        Monitor your child's attendance,
        timetable and practical assessment.

    </p>

</div>
<!-- ==========================================
     Parent Dashboard Cards
========================================== -->

<div class="dashboard-cards">

    <!-- Attendance -->

    <div class="dashboard-card">

        <div class="card-icon">

            <i class="bi bi-calendar-check-fill"></i>

        </div>

        <div class="card-details">

            <h3>Attendance</h3>

            <h2>

                <?php echo $attendance; ?>

            </h2>

            <p>

                Overall Attendance

            </p>

        </div>

    </div>

    <!-- Timetable -->

    <div class="dashboard-card">

        <div class="card-icon">

            <i class="bi bi-calendar3"></i>

        </div>

        <div class="card-details">

            <h3>Timetable</h3>

            <h2>

                <?php echo $timetable; ?>

            </h2>

            <p>

                Today's Schedule

            </p>

        </div>

    </div>

    <!-- Assessment -->

    <div class="dashboard-card">

        <div class="card-icon">

            <i class="bi bi-award-fill"></i>

        </div>

        <div class="card-details">

            <h3>Assessment</h3>

            <h2>

                <?php echo $assessment; ?>

            </h2>

            <p>

                Practical Performance

            </p>

        </div>

    </div>

</div>
</section>

</main>

</div>

<script src="../../assets/js/dashboard.js"></script>

</body>

</html>