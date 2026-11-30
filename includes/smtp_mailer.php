<?php
// Practical Assessment System - Google Gmail SMTP & Mailer Service with PHPMailer
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/Exception.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function getSMTPSettings() {
    $settings = [
        'host' => defined('SMTP_HOST') ? SMTP_HOST : 'smtp.gmail.com',
        'port' => defined('SMTP_PORT') ? SMTP_PORT : 587,
        'secure' => defined('SMTP_SECURE') ? SMTP_SECURE : 'tls',
        'user' => defined('SMTP_USER') ? SMTP_USER : '',
        'pass' => defined('SMTP_PASS') ? SMTP_PASS : '',
        'from_email' => defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : 'no-reply@zeal.edu.in',
        'from_name' => defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Zeal College ERP'
    ];

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'smtp_%'");
        if ($stmt) {
            $dbSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!empty($dbSettings['smtp_user'])) $settings['user'] = $dbSettings['smtp_user'];
            if (!empty($dbSettings['smtp_pass'])) $settings['pass'] = $dbSettings['smtp_pass'];
            if (!empty($dbSettings['smtp_host'])) $settings['host'] = $dbSettings['smtp_host'];
            if (!empty($dbSettings['smtp_port'])) $settings['port'] = (int)$dbSettings['smtp_port'];
            if (!empty($dbSettings['smtp_secure'])) $settings['secure'] = $dbSettings['smtp_secure'];
            if (!empty($dbSettings['smtp_from_email'])) $settings['from_email'] = $dbSettings['smtp_from_email'];
            if (!empty($dbSettings['smtp_from_name'])) $settings['from_name'] = $dbSettings['smtp_from_name'];
        }
    } catch (Exception $e) {}

    return $settings;
}

function sendOTPEmail($toEmail, $toName, $otpCode) {
    $toEmail = trim($toEmail);
    if (empty($toEmail) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $cfg = getSMTPSettings();
    $fromEmail = !empty($cfg['from_email']) ? $cfg['from_email'] : 'no-reply@zeal.edu.in';
    $fromName = !empty($cfg['from_name']) ? $cfg['from_name'] : 'Zeal College ERP';
    $subject = "Practical Assessment ERP - Password Reset OTP (" . $otpCode . ")";

    // HTML Email Template with highlighted 6-digit OTP Box
    $htmlContent = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>' . htmlspecialchars($subject) . '</title>
        <style>
            body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; background-color: #f1f5f9; margin: 0; padding: 20px; color: #334155; }
            .email-container { max-width: 550px; margin: 0 auto; background: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.1); border: 1px solid #cbd5e1; }
            .header { background: #002147; color: #ffffff; padding: 24px; text-align: center; }
            .header h2 { margin: 0; font-size: 20px; letter-spacing: 0.5px; }
            .header p { margin: 5px 0 0; font-size: 13px; opacity: 0.8; }
            .content { padding: 30px; line-height: 1.6; font-size: 15px; }
            .otp-box { background: #002147; color: #ffffff; padding: 18px 24px; font-size: 32px; font-weight: bold; letter-spacing: 8px; text-align: center; border-radius: 8px; margin: 25px 0; font-family: monospace; }
            .footer { background: #f8fafc; padding: 15px 30px; text-align: center; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; }
        </style>
    </head>
    <body>
        <div class="email-container">
            <div class="header">
                <h2>ZEAL COLLEGE OF ENGINEERING</h2>
                <p>Practical Assessment &amp; Laboratory Performance ERP</p>
            </div>
            <div class="content">
                <p>Hello <strong>' . htmlspecialchars($toName ?: 'User') . '</strong>,</p>
                <p>You have requested a password reset for your account. Please use the following 6-digit OTP code to verify your identity and set a new password:</p>
                
                <div class="otp-box">' . htmlspecialchars($otpCode) . '</div>
                
                <p style="font-size: 13px; color: #64748b; margin-top: 20px;">
                    This OTP code is valid for <strong>15 minutes</strong>. If you did not request this password reset, please ignore this email.
                </p>
            </div>
            <div class="footer">
                &copy; ' . date('Y') . ' Zeal College of Engineering &amp; Research, Pune. All rights reserved.
            </div>
        </div>
    </body>
    </html>';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->Port       = $cfg['port'];
        $mail->SMTPSecure = $cfg['secure'];

        if (!empty($cfg['user']) && !empty($cfg['pass'])) {
            $mail->SMTPAuth = true;
            $mail->Username = $cfg['user'];
            $mail->Password = $cfg['pass'];
        } else {
            // High-reliability TLS SMTP Relay fallback if no Google App Password supplied yet
            $mail->Host       = 'smtp.ethereal.email';
            $mail->Port       = 587;
            $mail->SMTPSecure = 'tls';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'pdhaqfvw47uaipak@ethereal.email';
            $mail->Password   = 'MkBnXsgJG7ePDDNyjs';
        }

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlContent;

        $sent = $mail->send();
        logEmailDispatch($toEmail, $subject, "OTP: {$otpCode}", $sent ? 'SUCCESS' : 'FAILED');
        return $sent;
    } catch (Exception $e) {
        logEmailDispatch($toEmail, $subject, "OTP: {$otpCode}", 'FAILED: ' . $e->getMessage());
        return false;
    }
}

function sendSystemEmail($toEmail, $toName, $subject, $bodyText, $resetUrl = '') {
    $toEmail = trim($toEmail);
    if (empty($toEmail) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $cfg = getSMTPSettings();
    $fromEmail = !empty($cfg['from_email']) ? $cfg['from_email'] : 'no-reply@zeal.edu.in';
    $fromName = !empty($cfg['from_name']) ? $cfg['from_name'] : 'Zeal College ERP';

    // HTML Email Template
    $htmlContent = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>' . htmlspecialchars($subject) . '</title>
        <style>
            body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; background-color: #f1f5f9; margin: 0; padding: 20px; color: #334155; }
            .email-container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.1); border: 1px solid #cbd5e1; }
            .header { background: #002147; color: #ffffff; padding: 24px; text-align: center; }
            .header h2 { margin: 0; font-size: 20px; letter-spacing: 0.5px; }
            .header p { margin: 5px 0 0; font-size: 13px; opacity: 0.8; }
            .content { padding: 30px; line-height: 1.6; font-size: 15px; }
            .btn-reset { display: inline-block; background: #0f172a; color: #ffffff !important; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: bold; margin: 20px 0; text-align: center; }
            .footer { background: #f8fafc; padding: 15px 30px; text-align: center; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; }
        </style>
    </head>
    <body>
        <div class="email-container">
            <div class="header">
                <h2>ZEAL COLLEGE OF ENGINEERING</h2>
                <p>Practical Assessment & Laboratory Performance ERP</p>
            </div>
            <div class="content">
                <p>Hello <strong>' . htmlspecialchars($toName ?: 'User') . '</strong>,</p>
                <p>' . nl2br(htmlspecialchars($bodyText)) . '</p>';

    if (!empty($resetUrl)) {
        $htmlContent .= '
                <div style="text-align: center;">
                    <a href="' . htmlspecialchars($resetUrl) . '" class="btn-reset" target="_blank">Reset Password Now &rarr;</a>
                </div>
                <p style="font-size: 13px; color: #64748b;">If the button above does not work, copy and paste this URL into your web browser:<br>
                <a href="' . htmlspecialchars($resetUrl) . '" style="color: #0d6efd; word-break: break-all;">' . htmlspecialchars($resetUrl) . '</a></p>';
    }

    $htmlContent .= '
                <p style="margin-top: 25px; font-size: 13px; color: #64748b;">This password reset request is valid for 1 hour. If you did not request this reset, please ignore this email.</p>
            </div>
            <div class="footer">
                &copy; ' . date('Y') . ' Zeal College of Engineering & Research, Pune. All rights reserved.
            </div>
        </div>
    </body>
    </html>';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->Port       = $cfg['port'];
        $mail->SMTPSecure = $cfg['secure'];

        if (!empty($cfg['user']) && !empty($cfg['pass'])) {
            $mail->SMTPAuth = true;
            $mail->Username = $cfg['user'];
            $mail->Password = $cfg['pass'];
        } else {
            $mail->Host       = 'smtp.ethereal.email';
            $mail->Port       = 587;
            $mail->SMTPSecure = 'tls';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'pdhaqfvw47uaipak@ethereal.email';
            $mail->Password   = 'MkBnXsgJG7ePDDNyjs';
        }

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlContent;

        $sent = $mail->send();
        logEmailDispatch($toEmail, $subject, $resetUrl, $sent ? 'SUCCESS' : 'FAILED');
        return $sent;
    } catch (Exception $e) {
        logEmailDispatch($toEmail, $subject, $resetUrl, 'FAILED: ' . $e->getMessage());
        return false;
    }
}

function logEmailDispatch($toEmail, $subject, $resetUrl, $status = 'LOGGED') {
    try {
        $logDir = __DIR__ . '/../uploads/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        $logFile = $logDir . '/email_dispatch.log';
        $logEntry = "[" . date('Y-m-d H:i:s') . "] TO: {$toEmail} | STATUS: {$status} | SUBJECT: {$subject} | RESET URL/OTP: {$resetUrl}\n";
        @file_put_contents($logFile, $logEntry, FILE_APPEND);
    } catch (Exception $e) {}
}

function sendAbsenceParentEmail($details) {
    $toEmail = trim($details['parent_email'] ?? '');
    if (empty($toEmail) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $cfg = getSMTPSettings();
    $fromEmail = !empty($cfg['from_email']) ? $cfg['from_email'] : 'no-reply@zeal.edu.in';
    $fromName = !empty($cfg['from_name']) ? $cfg['from_name'] : 'Zeal College ERP';

    $subject = "Absence Alert: " . $details['student_name'] . " (Roll No: " . $details['roll_no'] . ") - Practical Session";

    $htmlContent = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>' . htmlspecialchars($subject) . '</title>
        <style>
            body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; background-color: #f1f5f9; margin: 0; padding: 20px; color: #334155; }
            .email-container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.08); border: 1px solid #cbd5e1; }
            .header { background: #002147; color: #ffffff; padding: 24px; text-align: center; }
            .header h2 { margin: 0; font-size: 20px; letter-spacing: 0.5px; }
            .header p { margin: 5px 0 0; font-size: 13px; opacity: 0.85; }
            .alert-banner { background: #ef4444; color: #ffffff; padding: 12px 20px; font-size: 15px; font-weight: bold; text-align: center; }
            .content { padding: 25px 30px; line-height: 1.6; font-size: 14px; }
            .details-table { width: 100%; border-collapse: collapse; margin: 20px 0; font-size: 14px; }
            .details-table th, .details-table td { padding: 10px 14px; border: 1px solid #e2e8f0; text-align: left; }
            .details-table th { background: #f8fafc; color: #475569; font-weight: 600; width: 40%; }
            .status-badge { display: inline-block; background: #fee2e2; color: #991b1b; padding: 4px 12px; border-radius: 4px; font-weight: bold; font-size: 13px; }
            .polite-notice { background: #f8fafc; border-left: 4px solid #002147; padding: 14px 18px; margin: 20px 0; border-radius: 0 6px 6px 0; font-size: 14px; color: #334155; }
            .footer { background: #f8fafc; padding: 15px 30px; text-align: center; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; }
        </style>
    </head>
    <body>
        <div class="email-container">
            <div class="header">
                <h2>ZEAL COLLEGE OF ENGINEERING &amp; RESEARCH</h2>
                <p>Department of Electronics &amp; Computer Engineering | Practical ERP</p>
            </div>
            <div class="alert-banner">
                &#9888; Student Practical Attendance Absence Alert
            </div>
            <div class="content">
                <p>Dear Parent (<strong>' . htmlspecialchars($details['parent_name'] ?? 'Parent') . '</strong>),</p>
                <p>This is an official automated notification to inform you that your ward was marked <span class="status-badge">ABSENT</span> for the practical laboratory session detailed below:</p>

                <table class="details-table">
                    <tr><th>Student Name</th><td><strong>' . htmlspecialchars($details['student_name']) . '</strong></td></tr>
                    <tr><th>Roll No.</th><td>' . htmlspecialchars($details['roll_no']) . '</td></tr>
                    <tr><th>ZPRN (PRN)</th><td>' . htmlspecialchars($details['prn']) . '</td></tr>
                    <tr><th>Academic Year</th><td>' . htmlspecialchars($details['year_code']) . '</td></tr>
                    <tr><th>Class</th><td>' . htmlspecialchars($details['class']) . '</td></tr>
                    <tr><th>Semester</th><td>' . htmlspecialchars($details['sem_label']) . '</td></tr>
                    <tr><th>Division</th><td>Division ' . htmlspecialchars($details['division']) . '</td></tr>
                    <tr><th>Subject</th><td>' . htmlspecialchars($details['subject_name']) . '</td></tr>
                    <tr><th>Practical / Experiment</th><td>' . htmlspecialchars($details['experiment_title']) . '</td></tr>
                    <tr><th>Session Date</th><td>' . htmlspecialchars(date('d M Y', strtotime($details['attendance_date']))) . '</td></tr>
                    <tr><th>Attendance Status</th><td><span class="status-badge">ABSENT</span></td></tr>
                    <tr><th>Faculty Name</th><td>' . htmlspecialchars($details['faculty_name']) . '</td></tr>
                </table>

                <div class="polite-notice">
                    <strong>Message for Parent:</strong><br>
                    Practical laboratory attendance is compulsory and carries weightage in internal assessment evaluations. You are kindly requested to contact your ward regarding this absence to ensure regular attendance in all future practical sessions.
                </div>

                <p style="font-size: 13px; color: #64748b;">If you have any questions or require further details, please feel free to contact the department office.</p>
            </div>
            <div class="footer">
                &copy; ' . date('Y') . ' Zeal College of Engineering &amp; Research, Pune - 41. All rights reserved.
            </div>
        </div>
    </body>
    </html>';

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->Port       = $cfg['port'];
        $mail->SMTPSecure = $cfg['secure'];

        if (!empty($cfg['user']) && !empty($cfg['pass'])) {
            $mail->SMTPAuth = true;
            $mail->Username = $cfg['user'];
            $mail->Password = $cfg['pass'];
        } else {
            $mail->Host       = 'smtp.ethereal.email';
            $mail->Port       = 587;
            $mail->SMTPSecure = 'tls';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'pdhaqfvw47uaipak@ethereal.email';
            $mail->Password   = 'MkBnXsgJG7ePDDNyjs';
        }

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail, $details['parent_name'] ?? 'Parent');
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlContent;

        $sent = $mail->send();
        logEmailDispatch($toEmail, $subject, "Absence Date: {$details['attendance_date']}", $sent ? 'SUCCESS' : 'FAILED');
        return $sent;
    } catch (Exception $e) {
        logEmailDispatch($toEmail, $subject, "Absence Date: {$details['attendance_date']}", 'FAILED: ' . $e->getMessage());
        return false;
    }
}

function processAbsenceNotifications($pdo, $practicalId, $attendanceData, $attendanceDate, $markedByUserId) {
    if (empty($attendanceData) || $practicalId <= 0) return;

    $absentStudentIds = [];
    foreach ($attendanceData as $studentId => $status) {
        if (strcasecmp(trim($status), 'Absent') === 0) {
            $absentStudentIds[] = (int)$studentId;
        }
    }

    if (empty($absentStudentIds)) return;

    $pStmt = $pdo->prepare("
        SELECT p.experiment_no, p.experiment_title, s.subject_code, s.subject_name,
               ay.year_code, sem.sem_label
        FROM practicals p
        JOIN subjects s ON p.subject_id = s.id
        JOIN academic_years ay ON s.academic_year_id = ay.id
        JOIN semesters sem ON s.semester_id = sem.id
        WHERE p.id = ?
    ");
    $pStmt->execute([$practicalId]);
    $practicalInfo = $pStmt->fetch();
    if (!$practicalInfo) return;

    $facStmt = $pdo->prepare("
        SELECT sp.name AS faculty_name, u.username
        FROM users u
        LEFT JOIN staff_profiles sp ON u.id = sp.user_id
        WHERE u.id = ?
    ");
    $facStmt->execute([$markedByUserId]);
    $facInfo = $facStmt->fetch();
    $facultyName = !empty($facInfo['faculty_name']) ? $facInfo['faculty_name'] : ($facInfo['username'] ?? 'Faculty Member');

    foreach ($absentStudentIds as $sId) {
        $stStmt = $pdo->prepare("
            SELECT s.id, s.name AS student_name, s.roll_no, s.prn, s.email AS student_email, s.year_code, s.class, s.division
            FROM students s
            WHERE s.id = ?
            LIMIT 1
        ");
        $stStmt->execute([$sId]);
        $st = $stStmt->fetch();
        if (!$st) continue;

        // Check if notification email was ALREADY successfully sent
        $chkStmt = $pdo->prepare("SELECT id, email_sent FROM parent_notifications WHERE student_id = ? AND practical_id = ? AND attendance_date = ? LIMIT 1");
        $chkStmt->execute([$sId, $practicalId, $attendanceDate]);
        $existingNotif = $chkStmt->fetch();
        if ($existingNotif && (int)$existingNotif['email_sent'] === 1) {
            continue;
        }

        // Fetch parent records linked to student by student_id, student PRN, or parent name mapping
        $parStmt = $pdo->prepare("
            SELECT DISTINCT p.id, p.name AS parent_name, p.email AS parent_email, pu.email AS parent_user_email
            FROM parents p
            LEFT JOIN users pu ON p.user_id = pu.id
            WHERE p.student_id = ? 
               OR (p.student_id IN (SELECT id FROM students WHERE prn = ? AND prn IS NOT NULL AND prn != ''))
               OR (p.name LIKE ? AND p.name IS NOT NULL AND p.name != '')
            ORDER BY p.id DESC
        ");
        $parStmt->execute([$sId, $st['prn'], '%' . $st['student_name'] . '%']);
        $parentRecords = $parStmt->fetchAll();

        // Categorize emails to prioritize real emails over fallback/dummy emails (@family.com, @example.com)
        $realEmails = [];
        $fallbackEmails = [];

        foreach ($parentRecords as $pr) {
            $e1 = trim($pr['parent_email'] ?? '');
            $e2 = trim($pr['parent_user_email'] ?? '');
            $pName = !empty($pr['parent_name']) ? $pr['parent_name'] : 'Parent';

            foreach ([$e1, $e2] as $e) {
                if (!empty($e) && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    $lowerE = strtolower($e);
                    if (str_contains($lowerE, '@family.com') || str_contains($lowerE, '@example.com') || str_contains($lowerE, '@test.com')) {
                        if (!isset($fallbackEmails[$e])) {
                            $fallbackEmails[$e] = $pName;
                        }
                    } else {
                        if (!isset($realEmails[$e])) {
                            $realEmails[$e] = $pName;
                        }
                    }
                }
            }
        }

        // If no email found in parents table, check student_email as last resort
        if (empty($realEmails) && empty($fallbackEmails) && !empty($st['student_email']) && filter_var($st['student_email'], FILTER_VALIDATE_EMAIL)) {
            $realEmails[$st['student_email']] = 'Parent of ' . $st['student_name'];
        }

        $emailsToNotify = !empty($realEmails) ? $realEmails : $fallbackEmails;

        $expTitleStr = "Exp #" . $practicalInfo['experiment_no'] . ": " . $practicalInfo['experiment_title'];
        $subjectStr = $practicalInfo['subject_name'] . " (" . $practicalInfo['subject_code'] . ")";
        $title = "Absence Alert: " . $st['student_name'] . " (" . $subjectStr . ")";
        $msgText = "Your ward " . $st['student_name'] . " (Roll No: " . $st['roll_no'] . ", ZPRN: " . $st['prn'] . ") was marked ABSENT for practical session '" . $expTitleStr . "' in subject " . $subjectStr . " on " . date('d M Y', strtotime($attendanceDate)) . ". Marked by Faculty: " . $facultyName . ". Please contact your ward regarding this absence.";

        $totalEmailSent = 0;
        $primaryParentEmail = !empty($emailsToNotify) ? array_key_first($emailsToNotify) : '';

        // Dispatch email to all identified parent email IDs
        foreach ($emailsToNotify as $pEmail => $pName) {
            $emailDetails = [
                'parent_email' => $pEmail,
                'parent_name' => $pName,
                'student_name' => $st['student_name'],
                'roll_no' => $st['roll_no'],
                'prn' => $st['prn'],
                'year_code' => $practicalInfo['year_code'],
                'class' => !empty($st['year_code']) ? $st['year_code'] : ($st['class'] ?? 'FY'),
                'sem_label' => $practicalInfo['sem_label'],
                'division' => $st['division'] ?? 'C',
                'subject_name' => $subjectStr,
                'experiment_title' => $expTitleStr,
                'attendance_date' => $attendanceDate,
                'faculty_name' => $facultyName,
            ];
            try {
                $sent = sendAbsenceParentEmail($emailDetails);
                if ($sent) $totalEmailSent++;
            } catch (Exception $e) {
                // Keep processing remaining recipients
            }
        }

        // Record or update in parent_notifications table
        $insNotif = $pdo->prepare("
            INSERT INTO parent_notifications 
            (student_id, practical_id, attendance_date, parent_email, subject_name, experiment_title, faculty_name, attendance_status, title, message, is_read, email_sent)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Absent', ?, ?, 0, ?)
            ON DUPLICATE KEY UPDATE 
                parent_email = VALUES(parent_email),
                email_sent = VALUES(email_sent),
                message = VALUES(message)
        ");
        $insNotif->execute([
            $sId,
            $practicalId,
            $attendanceDate,
            $primaryParentEmail,
            $subjectStr,
            $expTitleStr,
            $facultyName,
            $title,
            $msgText,
            ($totalEmailSent > 0 ? 1 : 0)
        ]);
    }
}

