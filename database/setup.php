<?php
// Practical Assessment System - Automated Setup & Data Seeder

$host = '127.0.0.1';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
    ]);

    echo "Executing SQL Schema...\n";
    $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
    $pdo->exec($schemaSql);
    echo "Database & tables created successfully!\n";

    $dbPdo = new PDO("mysql:host=$host;dbname=practical_assessment_db", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
    ]);

    $defaultPasswordHash = password_hash('password123', PASSWORD_DEFAULT);

    echo "Seeding Staff Accounts...\n";
    $staffData = [
        [
            'username' => 'admin',
            'emp_id' => 'EMP001',
            'name' => 'Sumit Patil',
            'email' => 'sumit.patil@zeal.edu.in',
            'role_key' => 'admin',
            'phone' => '9822011223'
        ],
        [
            'username' => 'hod',
            'emp_id' => 'EMP002',
            'name' => 'Mahesh Navale',
            'email' => 'mahesh.navale@zeal.edu.in',
            'role_key' => 'hod',
            'phone' => '9822022334'
        ],
        [
            'username' => 'gfm',
            'emp_id' => 'EMP003',
            'name' => 'Somesh Naik',
            'email' => 'somesh.naik@zeal.edu.in',
            'role_key' => 'gfm',
            'phone' => '9822033445'
        ],
        [
            'username' => 'pravin.sangle',
            'emp_id' => 'EMP004',
            'name' => 'Pravin Sangle',
            'email' => 'pravin.sangle@zeal.edu.in',
            'role_key' => 'faculty',
            'phone' => '9822044556'
        ],
        [
            'username' => 'sana.mitkari',
            'emp_id' => 'EMP005',
            'name' => 'Sana Mitkari',
            'email' => 'sana.mitkari@zeal.edu.in',
            'role_key' => 'faculty',
            'phone' => '9822055667'
        ],
        [
            'username' => 'sampada.gaikwad',
            'emp_id' => 'EMP006',
            'name' => 'Sampada Gaikwad',
            'email' => 'sampada.gaikwad@zeal.edu.in',
            'role_key' => 'faculty',
            'phone' => '9822066778'
        ]
    ];

    $userStmt = $dbPdo->prepare("INSERT INTO users (username, password, email, role_key) VALUES (?, ?, ?, ?)");
    $staffStmt = $dbPdo->prepare("INSERT INTO staff_profiles (user_id, emp_id, name, department_id, phone) VALUES (?, ?, ?, ?, ?)");

    $staffUserIds = [];

    foreach ($staffData as $st) {
        $userStmt->execute([$st['username'], $defaultPasswordHash, $st['email'], $st['role_key']]);
        $uId = $dbPdo->lastInsertId();
        $staffStmt->execute([$uId, $st['emp_id'], $st['name'], 1, $st['phone']]);
        $staffUserIds[$st['username']] = $uId;
    }

    echo "Seeding Subjects...\n";
    $subjectsData = [
        ['ECE201', 'Programming in C / C++', 1, 1, 2],
        ['ECE202', 'Electronic Devices & Circuits', 1, 1, 2],
        ['ECE203', 'Digital Electronics & Logic Design', 1, 1, 2]
    ];

    $subStmt = $dbPdo->prepare("INSERT INTO subjects (subject_code, subject_name, department_id, academic_year_id, semester_id) VALUES (?, ?, ?, ?, ?)");
    $subjectIds = [];
    foreach ($subjectsData as $s) {
        $subStmt->execute($s);
        $subjectIds[$s[0]] = $dbPdo->lastInsertId();
    }

    echo "Seeding Batches...\n";
    $batchesData = [
        ['Batch C1', 'C', 1, 2, $subjectIds['ECE201']],
        ['Batch C2', 'C', 1, 2, $subjectIds['ECE201']],
        ['Batch C3', 'C', 1, 2, $subjectIds['ECE201']],
        
        ['Batch C1', 'C', 1, 2, $subjectIds['ECE202']],
        ['Batch C2', 'C', 1, 2, $subjectIds['ECE202']],
        ['Batch C3', 'C', 1, 2, $subjectIds['ECE202']],

        ['Batch C1', 'C', 1, 2, $subjectIds['ECE203']],
        ['Batch C2', 'C', 1, 2, $subjectIds['ECE203']],
        ['Batch C3', 'C', 1, 2, $subjectIds['ECE203']]
    ];

    $batchStmt = $dbPdo->prepare("INSERT INTO batches (batch_name, division, academic_year_id, semester_id, subject_id) VALUES (?, ?, ?, ?, ?)");
    $batchMap = [];
    foreach ($batchesData as $b) {
        $batchStmt->execute($b);
        $bId = $dbPdo->lastInsertId();
        $batchMap[$b[4]][$b[0]] = $bId;
    }

    echo "Assigning Subject Faculty (1 Faculty per Subject & Batch)...\n";
    $allocStmt = $dbPdo->prepare("INSERT INTO subject_faculty (subject_id, batch_id, faculty_user_id) VALUES (?, ?, ?)");
    
    // ECE201 assigned to Pravin Sangle
    foreach ($batchMap[$subjectIds['ECE201']] as $bName => $bId) {
        $allocStmt->execute([$subjectIds['ECE201'], $bId, $staffUserIds['pravin.sangle']]);
    }
    // ECE202 assigned to Sana Mitkari
    foreach ($batchMap[$subjectIds['ECE202']] as $bName => $bId) {
        $allocStmt->execute([$subjectIds['ECE202'], $bId, $staffUserIds['sana.mitkari']]);
    }
    // ECE203 assigned to Sampada Gaikwad
    foreach ($batchMap[$subjectIds['ECE203']] as $bName => $bId) {
        $allocStmt->execute([$subjectIds['ECE203'], $bId, $staffUserIds['sampada.gaikwad']]);
    }

    echo "Seeding Real Students from Excel Sheets...\n";
    $rawStudents = [
        ['1301', '125UEC1160', 'AMBHORE PRAFUL RAJU', '9371215742', 'prafulambhore2580@gmail.com'],
        ['1302', '125UEC1102', 'AMBURE KRISHNA GANESHRAO', '7843001885', 'krishambure07@gmail.com'],
        ['1303', '125UEC1042', 'ATHARVA KISHOR CHINCHOLE', '8983677359', 'atharva110207@gmail.com'],
        ['1304', '125UEC1108', 'BEDRE TUKARAM PRADIP', '8390710440', 'tukarambedre3@gmail.com'],
        ['1305', '125UEC1147', 'BHAGAT SNEHAL PRAWESH', '7822944688', 'prajwalbhagat890@gmail.com'],
        ['1306', '125UEC1105', 'CHAVHAN YASH AMARSING', '9579961660', 'ychavhan858@gmail.com'],
        ['1307', '125UEC1063', 'CHEVALE OMKAR RAJKUMAR', '8605783905', 'omkarchevale@gmail.com'],
        ['1308', '125UEC1072', 'CHOPADE PAVAN DNYANESHWAR', '9860181354', 'pawanchopade35@gmail.com'],
        ['1309', '125UEC1038', 'DESHMUKH VEDANTI KISHOR', '9370885767', 'vedantideshmukh86@gmail.com'],
        ['1310', '125UEC1166', 'GEETHA SANGVE', '8374015602', 'geethasangve@gmail.com'],
        ['1311', '125UEC1034', 'GULHANE KRISHNA PRASHANT', '8806413377', 'krishnagulhane2007@gmail.com'],
        ['1312', '125UEC1015', 'INGOLE GOVIND RAJARAM', '9588499961', 'govindingole34547@gmail.com'],
        ['1313', '125UEC1027', 'ISHWAR SHATRUGHNA UNHALE', '9511217554', 'ishwarunhale38@gmail.com'],
        ['1314', '125UEC1131', 'JADHAV MAULI VYANKATRAO', '8626090683', 'shubhangijadhav66035@gmail.com'],
        ['1315', '125UEC1179', 'KACHARE SEJAL SANTOSH', '8767443283', 'sejalkachare2007@gmail.com'],
        ['1316', '125UEC1086', 'KACHE VEDANT RAJU', '8999952105', 'vedantkache@gmail.com'],
        ['1317', '125UEC1040', 'KALSAI PRAJKTA ANIL', '8055574322', 'kalsaiprajkta@gmail.com'],
        ['1318', '125UEC1090', 'KARANDE SAHIL SANJAY', '8806890629', 'sahilkarande1011@gmail.com'],
        ['1319', '125UEC1123', 'KARIKANTE SANDESH CHANDRAKANT', '8263877670', 'sandeshkarikante838@gmail.com'],
        ['1320', '125UEC1149', 'KARTIK RATNAKAR SHINDE', '9922066212', 'shindekartik269@gmail.com'],
        ['1321', '125UEC1073', 'KASTE RUTUJA NAMDEV', '9922438704', 'namdevkaste123@gmail.com'],
        ['1322', '125UEC1004', 'KHAMKAR DIPTI DATTA', '9420930725', 'khamkardipti6@gmail.com'],
        ['1323', '125UEC1161', 'KHANDAGALE SHRAVANI SHARAD', '7058979032', 'shravanikhandagale2007@gmail.com'],
        ['1326', '125UEC1076', 'KHUSHI RAJESH KET', '8080191278', 'khushiket18@gmail.com'],
        ['1327', '125UEC1051', 'KOKARE SAKSHI DIPAK', '9730999239', 'dkokare241@gmail.com'],
        ['1328', '125UEC1155', 'KOKATE VIJAY DADASAHED', '7776856263', 'vijaykokate7776@gmail.com'],
        ['1329', '125UEC1024', 'MANE BHAKTI BALWANT', '9370476500', 'manebhakti50@gmail.com'],
        ['1330', '125UEC1188', 'MANMATH SHARAD PARANKAR', '9860509449', 'manmathparankar@gmail.com'],
        ['1331', '125UEC1171', 'MATAL MAYURI RAVINDRA', '7276962851', 'mayurimatal1307@gmail.com'],
        ['1332', '125UEC1100', 'MATE PALLAV PRASHANT', '8888835378', 'pallavmate@gmail.com'],
        ['1333', '125UEC1046', 'MATHWALE PRATHMESH SHIVKUMAR', '9730910989', 'prathmeshmathwale@gmail.com'],
        ['1334', '125UEC1128', 'MITKARI OM VASANT', '7559177972', 'mitkariom426@gmail.com'],
        ['1335', '125UEC1003', 'NALAWADE ADITYA JALINDAR', '8468825215', 'nalawadeaditya206@gmail.com'],
        ['1336', '125UEC1075', 'ONKAR VITTHAL DORKE', '7972540544', 'sarthakdorke@gmail.com'],
        ['1337', '125UEC1020', 'PALHADE SHREYA SANTOSH', '9325273198', 'santoshpalhade19@gmail.com'],
        ['1338', '125UEC1061', 'PANGHATE PANKAJ SANTOSH', '9021040245', 'pankajpanghate49@gmail.com'],
        ['1339', '125UEC1099', 'PATARE ANUSHREE RAMESH', '9561822802', 'anushreepatare18@gmail.com'],
        ['1340', '125UEC1142', 'PAWAR SARVESH SHANTARAM', '8446290672', 'sarveshpawar818@gmail.com'],
        ['1341', '125UEC1036', 'PAWAR YOGESH ANKUSH', '8149972705', 'py8149972705@gmail.com'],
        ['1342', '125UEC1006', 'PRAJAPATI RAVITA DIPAK PRASAD', '7058349565', 'info.dipak90@gmail.com'],
        ['1343', '125UEC1023', 'PRATIKSHA BHAGWAN DOIPHODE', '7498130477', 'pratikshadoiphode010@gmail.com'],
        ['1344', '125UEC1148', 'RENUSE SWARALI PRAKASH', '9923609272', 'mrunalrenuse25@gmail.com'],
        ['1345', '125UEC1030', 'ROKADE MAYUR MANOJ', '9405212259', 'mayurrokade407@gmail.com'],
        ['1346', '125UEC1146', 'SARVALE AJINKYA MARUTI', '7030658009', 'ajinkyasarvale6@gmail.com'],
        ['1347', '125UEC1116', 'SARVARI VINAYAK MHETRE', '8446802394', 'vinayak9404@gmail.com'],
        ['1348', '125UEC1033', 'SAWALE OMKAR MARUTI', '9209258881', 'savaleomkar7@gmail.com'],
        ['1349', '125UEC1167', 'SHELKE PARNIKA ARVIND', '8591240458', 'parnikashelke@gmail.com'],
        ['1350', '125UEC1022', 'SHINDE SANIKA PARASHARAM', '8530687141', 'parsharamshinde60@gmail.com'],
        ['1351', '125UEC1170', 'SNEHA JHA', '7979838157', 'snehajha004@gmail.com'],
        ['1352', '125UEC1101', 'SONAWNE RAJWARDHAN GOVARDHAN', '9021115743', 'aonawanemanisha@gmail.com'],
        ['1353', '125UEC1066', 'SONTAKKE SANKET DHANRAJ', '9763271053', 'sanketsontakke2317@gmail.com'],
        ['1354', '125UEC1118', 'SURYAWANSHI ANUSHKA SURESH', '9850901255', 'vimalsuryawanshi2480@gmail.com'],
        ['1355', '125UEC1174', 'THORAT GAURI SATISH', '7387937512', 'gaurithorat7512@gmail.com'],
        ['1356', '125UEC1130', 'WADKAR SIDDHI BALASAHEB', '9881371509', 'bswadkar@gmail.com'],
        ['1357', '125UEC1083', 'WASU HARSHAD NARAYAN', '9021510646', 'wasuharshad@gmail.com'],
        ['1358', '125UEC1062', 'WAVHALE HARSHDEEP DHARMARAJ', '9822424834', 'harshwavhale293@gmail.com']
    ];

    $studentStmt = $dbPdo->prepare("INSERT INTO students (user_id, prn, roll_no, name, email, phone, year_code, class, division, department_id, batch_id, academic_year_id, semester_id) VALUES (?, ?, ?, ?, ?, ?, 'FY', 'FY', 'C', 1, ?, 1, 1)");
    $studentIds = [];

    $b1Id = $batchMap[$subjectIds['ECE201']]['Batch C1'];
    $b2Id = $batchMap[$subjectIds['ECE201']]['Batch C2'];
    $b3Id = $batchMap[$subjectIds['ECE201']]['Batch C3'];

    foreach ($rawStudents as $index => $st) {
        $rollNum = (int)$st[0];
        if ($rollNum <= 1320) {
            $assignedBatchId = $b1Id;
        } elseif ($rollNum <= 1340) {
            $assignedBatchId = $b2Id;
        } else {
            $assignedBatchId = $b3Id;
        }

        // Insert into users
        $userStmt->execute([$st[1], $defaultPasswordHash, $st[4], 'student']);
        $sUserId = $dbPdo->lastInsertId();

        // Insert into students
        $studentStmt->execute([$sUserId, $st[1], $st[0], $st[2], $st[4], $st[3], $assignedBatchId]);
        $studentIds[$st[1]] = $dbPdo->lastInsertId();
    }

    echo "Seeding Parent Accounts...\n";
    $initialParents = [
        ['Sarika', 'parent_sarika', 'sarika@gmail.com', '125UEC1160'], // AMBHORE PRAFUL
        ['Ashwini', 'parent_ashwini', 'ashwini@gmail.com', '125UEC1102'], // AMBURE KRISHNA
        ['Sharad', 'parent_sharad', 'sharad@gmail.com', '125UEC1042'], // ATHARVA KISHOR
        ['Kanchan', 'parent_kanchan', 'kanchan@gmail.com', '125UEC1108'] // BEDRE TUKARAM
    ];

    $parentStmt = $dbPdo->prepare("INSERT INTO parents (user_id, student_id, name, email, phone) VALUES (?, ?, ?, ?, ?)");

    foreach ($initialParents as $p) {
        $uName = $p[1];
        $stPrn = $p[3];
        if (isset($studentIds[$stPrn])) {
            $userStmt->execute([$uName, $defaultPasswordHash, $p[2], 'parent']);
            $pUserId = $dbPdo->lastInsertId();
            $parentStmt->execute([$pUserId, $studentIds[$stPrn], $p[0], $p[2], '9890001122']);
        }
    }

    // Seed remaining parents automatically
    foreach ($rawStudents as $idx => $st) {
        $prn = $st[1];
        $sId = $studentIds[$prn];
        // Check if already created
        $chk = $dbPdo->prepare("SELECT COUNT(*) FROM parents WHERE student_id = ?");
        $chk->execute([$sId]);
        if ($chk->fetchColumn() == 0) {
            $pUsername = 'parent_' . strtolower($prn);
            $pEmail = 'parent.' . strtolower($prn) . '@family.com';
            $pName = 'Parent of ' . explode(' ', $st[2])[0];

            $userStmt->execute([$pUsername, $defaultPasswordHash, $pEmail, 'parent']);
            $pUserId = $dbPdo->lastInsertId();
            $parentStmt->execute([$pUserId, $sId, $pName, $pEmail, '989000' . str_pad($idx, 4, '0', STR_PAD_LEFT)]);
        }
    }

    echo "Seeding Sample Practicals, Attendance, and Assessments...\n";
    $practicalsList = [
        [1, 'C Program Structure & Data Types', $subjectIds['ECE201'], $staffUserIds['pravin.sangle'], '2026-02-10'],
        [2, 'Control Structures & Conditional Statements', $subjectIds['ECE201'], $staffUserIds['pravin.sangle'], '2026-02-17'],
        [3, 'Arrays & String Operations', $subjectIds['ECE201'], $staffUserIds['pravin.sangle'], '2026-02-24'],
        [4, 'Functions and Pointer Applications', $subjectIds['ECE201'], $staffUserIds['pravin.sangle'], '2026-03-03'],

        [1, 'Diode Characteristics & Clipper Circuits', $subjectIds['ECE202'], $staffUserIds['sana.mitkari'], '2026-02-11'],
        [2, 'BJT Amplifier & Frequency Response', $subjectIds['ECE202'], $staffUserIds['sana.mitkari'], '2026-02-18'],

        [1, 'Verification of Logic Gates & De Morgan Theorem', $subjectIds['ECE203'], $staffUserIds['sampada.gaikwad'], '2026-02-12'],
        [2, 'Multiplexer & Demultiplexer Implementation', $subjectIds['ECE203'], $staffUserIds['sampada.gaikwad'], '2026-02-19']
    ];

    $pracStmt = $dbPdo->prepare("INSERT INTO practicals (experiment_no, experiment_title, subject_id, faculty_id, practical_date, total_marks) VALUES (?, ?, ?, ?, ?, 25)");
    $attStmt = $dbPdo->prepare("INSERT INTO attendance (practical_id, student_id, status, attendance_date, marked_by) VALUES (?, ?, ?, ?, ?)");
    $assStmt = $dbPdo->prepare("INSERT INTO assessments (practical_id, student_id, regularity_marks, conduction_marks, output_marks, viva_marks, total_marks, remarks, assessed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

    foreach ($practicalsList as $pItem) {
        $pracStmt->execute($pItem);
        $pId = $dbPdo->lastInsertId();

        // Get students in Batch C1 for demo seeding
        $stQuery = $dbPdo->prepare("SELECT id FROM students WHERE batch_id = ? OR batch_id IS NOT NULL LIMIT 20");
        $stQuery->execute([$b1Id]);
        $batchStudents = $stQuery->fetchAll(PDO::FETCH_COLUMN);

        foreach ($batchStudents as $idx => $stId) {
            $isAbsent = ($idx % 7 == 0);
            $status = $isAbsent ? 'Absent' : 'Present';
            $attStmt->execute([$pId, $stId, $status, $pItem[4], $pItem[3]]);

            if ($status == 'Present') {
                $reg = 5;
                $cond = 10;
                $out = 5;
                $viva = ($idx % 2 == 0) ? 5 : 4;
                $tot = $reg + $cond + $out + $viva;
                $assStmt->execute([$pId, $stId, $reg, $cond, $out, $viva, $tot, 'Excellent Performance', $pItem[3]]);
            } else {
                $reg = 0;
                $cond = 0;
                $out = 0;
                $viva = 0;
                $tot = 0;
                $assStmt->execute([$pId, $stId, $reg, $cond, $out, $viva, $tot, 'Absent for practical session', $pItem[3]]);
            }
        }
    }

    echo "Database Setup & Seeding Completed Successfully!\n";

} catch (Exception $e) {
    echo "Setup Error: " . $e->getMessage() . "\n";
    exit(1);
}
