<!DOCTYPE html>
<html lang="en">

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

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Practical Assessment System</title>

    <!-- Google Font -->

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
          rel="stylesheet">

    <!-- Bootstrap -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Bootstrap Icons -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <!-- Dashboard CSS -->

    <link rel="stylesheet"
          href="../../assets/css/dashboard.css">

</head>

<body>