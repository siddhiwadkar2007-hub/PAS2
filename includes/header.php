<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? APP_NAME;
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <script>
        (function() {
            var savedTheme = localStorage.getItem('erp_theme') || localStorage.getItem('theme') || 'light';
            document.documentElement.setAttribute('data-theme', savedTheme);
        })();

        window.toggleTheme = function(e) {
            if (e && e.preventDefault) e.preventDefault();
            var currentTheme = document.documentElement.getAttribute('data-theme') || (document.body && document.body.classList.contains('dark-theme') ? 'dark' : 'light');
            var newTheme = (currentTheme === 'dark') ? 'light' : 'dark';

            document.documentElement.setAttribute('data-theme', newTheme);
            if (document.body) {
                if (newTheme === 'dark') {
                    document.body.classList.add('dark-theme');
                    document.body.classList.remove('light-theme');
                } else {
                    document.body.classList.add('light-theme');
                    document.body.classList.remove('dark-theme');
                }
            }

            localStorage.setItem('erp_theme', newTheme);
            localStorage.setItem('theme', newTheme);

            var themeIcons = document.querySelectorAll('#themeIcon, .theme-icon, #themeToggleBtn i, #themeToggle i, .theme-btn i');
            var themeTexts = document.querySelectorAll('#themeText, .theme-text');

            themeIcons.forEach(function(icon) {
                if (newTheme === 'dark') {
                    icon.className = 'bi bi-sun-fill text-warning';
                } else {
                    icon.className = 'bi bi-moon-stars-fill text-dark';
                }
            });

            themeTexts.forEach(function(text) {
                text.textContent = (newTheme === 'dark') ? 'Light Mode' : 'Dark Mode';
            });
        };

        document.addEventListener('DOMContentLoaded', function() {
            var activeTheme = localStorage.getItem('erp_theme') || localStorage.getItem('theme') || 'light';
            document.documentElement.setAttribute('data-theme', activeTheme);
            if (document.body) {
                if (activeTheme === 'dark') {
                    document.body.classList.add('dark-theme');
                    document.body.classList.remove('light-theme');
                } else {
                    document.body.classList.add('light-theme');
                    document.body.classList.remove('dark-theme');
                }
            }
            var themeIcons = document.querySelectorAll('#themeIcon, .theme-icon, #themeToggleBtn i, #themeToggle i, .theme-btn i');
            var themeTexts = document.querySelectorAll('#themeText, .theme-text');
            themeIcons.forEach(function(icon) {
                if (activeTheme === 'dark') {
                    icon.className = 'bi bi-sun-fill text-warning';
                } else {
                    icon.className = 'bi bi-moon-stars-fill text-dark';
                }
            });
            themeTexts.forEach(function(text) {
                text.textContent = (activeTheme === 'dark') ? 'Light Mode' : 'Dark Mode';
            });
        });
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Google Fonts Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- ERP Stylesheets -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/dashboard.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/attendance.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/assessment.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/report.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/responsive.css">
</head>
<body>
<div id="wrapper">
