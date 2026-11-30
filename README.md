# Practical Assessment & Laboratory Performance Management System

A complete production-ready College ERP developed in PHP, MySQL, HTML5, CSS3, JavaScript, Bootstrap 5, Font Awesome, and Bootstrap Icons for **Zeal College of Engineering & Research, Pune**.

## System Features

- **Multi-Role Authentication & Security**: Secure login system with PHP Sessions and `password_hash()` for **Admin**, **HOD**, **GFM**, **Faculty**, **Student**, and **Parent**.
- **Role-based Dashboards**: Oxford Blue (`#002147`) themed dashboards with live data widgets for each user role.
- **Theme Switcher**: Supports Light Mode and Dark Mode toggled via a single button.
- **Academic Cascade Workflow**: Academic Year &rarr; Semester &rarr; Subject &rarr; Batch selection.
- **Laboratory Practical Assessment**: Real-time evaluation based on 4 parameters (Regularity 5m, Conduction 10m, Output 5m, Viva 5m = Total 25 Marks).
- **Comprehensive Reporting**: Subject-wise and Consolidated Reports with Search, Filter, Sort, Print, PDF, and Excel export capabilities.
- **Seeded Records**: Pre-populated with 56 real student records, staff accounts (Admin Sumit Patil, HOD Mahesh Navale, GFM Somesh Naik, Faculty Pravin Sangle, Sana Mitkari, Sampada Gaikwad), and linked parent accounts.

## Technology Stack
- PHP 8.2+
- MariaDB / MySQL (phpMyAdmin)
- Bootstrap 5 & FontAwesome 6
- Vanilla JavaScript & Chart.js

## Database Setup
1. Open XAMPP Control Panel and start Apache and MySQL.
2. Run `php database/setup.php` via command prompt or visit `http://localhost/Practical-Assessment-System/database/setup.php`.
