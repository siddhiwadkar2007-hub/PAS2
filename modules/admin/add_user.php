<?php
$pageTitle = "User & Privilege Management - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();
$message = '';
$messageType = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    $username = sanitizeInput($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $email = sanitizeInput($_POST['email'] ?? '');
    $role = sanitizeInput($_POST['role_key'] ?? '');
    $fullName = sanitizeInput($_POST['name'] ?? '');
    $deptId = (int)($_POST['department_id'] ?? 1);
    $prn = sanitizeInput($_POST['prn'] ?? '');
    $rollNo = sanitizeInput($_POST['roll_no'] ?? '');

    // Format GFM username as firstname.lastname
    if (($role === 'gfm' || empty($username)) && !empty($fullName)) {
        $cleanName = preg_replace('/^(dr|prof|mr|mrs|ms)\.?\s+/i', '', trim($fullName));
        $cleanName = preg_replace('/[^a-zA-Z0-9\s]/', '', $cleanName);
        $parts = preg_split('/\s+/', trim($cleanName));
        if (count($parts) >= 2) {
            $username = strtolower($parts[0] . '.' . end($parts));
        } else if (!empty($parts[0])) {
            $username = strtolower($parts[0]);
        }
    }

    if (!empty($username) && !empty($password) && !empty($email) && !empty($role) && !empty($fullName)) {
        try {
            // Check duplicate email or username
            $dupStmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $dupStmt->execute([$username, $email]);
            if ($dupStmt->fetch()) {
                $message = "Username or Email address is already registered in the system!";
                $messageType = "danger";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, email, role_key) VALUES (?, ?, ?, ?)");
                $stmt->execute([$username, $hash, $email, $role]);
                $uId = $pdo->lastInsertId();

                if (in_array($role, ['faculty', 'gfm', 'hod', 'admin', 'class_teacher'])) {
                    $spStmt = $pdo->prepare("INSERT INTO staff_profiles (user_id, emp_id, name, department_id, phone) VALUES (?, ?, ?, ?, ?)");
                    $spStmt->execute([$uId, $username, $fullName, $deptId, '9822000000']);
                } elseif ($role === 'student') {
                    $stStmt = $pdo->prepare("INSERT INTO students (user_id, name, prn, roll_no, year_code, academic_year_id) VALUES (?, ?, ?, ?, 'SY', 1)");
                    $stStmt->execute([$uId, $fullName, $prn ?: $username, $rollNo ?: '01']);
                } elseif ($role === 'parent') {
                    // Link to student if PRN given
                    $stCheck = $pdo->prepare("SELECT id FROM students WHERE prn = ? LIMIT 1");
                    $stCheck->execute([$prn]);
                    $stObj = $stCheck->fetch();
                    $stId = $stObj ? $stObj['id'] : 1;

                    $relation = sanitizeInput($_POST['relation'] ?? 'Father');
                    if (empty($relation)) $relation = 'Father';

                    try {
                        $pCols = $pdo->query("SHOW COLUMNS FROM parents")->fetchAll(PDO::FETCH_COLUMN);
                        if (!in_array('relation', $pCols)) {
                            $pdo->exec("ALTER TABLE parents ADD COLUMN relation VARCHAR(50) DEFAULT 'Father'");
                        }
                    } catch (Exception $ex) {}

                    $pStmt = $pdo->prepare("INSERT INTO parents (user_id, name, student_id, relation, email) VALUES (?, ?, ?, ?, ?)");
                    $pStmt->execute([$uId, $fullName, $stId, $relation, $email]);
                }

                logAudit('ADD_USER', "Created user account: {$username} ({$role}) - {$fullName}");
                $message = "User account <strong>" . htmlspecialchars($fullName) . "</strong> ({$role}) created successfully!";
                $messageType = "success";
            }
        } catch (Exception $e) {
            $message = "Error creating user account: " . $e->getMessage();
            $messageType = "danger";
        }
    } else {
        $message = "Please fill in all required fields.";
        $messageType = "warning";
    }
}

// Fetch existing user accounts for bottom table
$search = sanitizeInput($_GET['search'] ?? '');
$roleFilter = sanitizeInput($_GET['role'] ?? '');

$query = "
    SELECT u.id, u.username, u.email, u.role_key, u.created_at,
           COALESCE(sp.name, st.name, pr.name, u.username) AS full_name
    FROM users u
    LEFT JOIN staff_profiles sp ON u.id = sp.user_id
    LEFT JOIN students st ON u.id = st.user_id
    LEFT JOIN parents pr ON u.id = pr.user_id
    WHERE 1=1
";
$params = [];

if (!empty($search)) {
    $query .= " AND (u.username LIKE ? OR u.email LIKE ? OR sp.name LIKE ? OR st.name LIKE ? OR pr.name LIKE ?)";
    $sTerm = "%{$search}%";
    $params = array_merge($params, [$sTerm, $sTerm, $sTerm, $sTerm, $sTerm]);
}
if (!empty($roleFilter)) {
    $query .= " AND u.role_key = ?";
    $params[] = $roleFilter;
}

$query .= " ORDER BY u.id DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$existingUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);
$totalAccountsCount = count($existingUsers);

// Role Badges Colors Mapping
$roleBadgeClass = [
    'admin' => 'bg-danger',
    'hod' => 'bg-warning text-dark',
    'faculty' => 'bg-primary',
    'gfm' => 'bg-info text-dark',
    'class_teacher' => 'bg-success',
    'student' => 'bg-secondary',
    'parent' => 'bg-dark'
];
?>

<style>
/* Clean dark-themed user management cards matching screenshot design */
.user-role-card {
    border: 2px solid #cbd5e1;
    border-radius: 10px;
    padding: 18px 12px;
    text-align: center;
    cursor: pointer;
    background-color: #f8fafc;
    transition: all 0.25s ease-in-out;
}
.user-role-card:hover {
    border-color: #0f172a;
    background-color: #f1f5f9;
    transform: translateY(-2px);
}
.user-role-card.active {
    border-color: #0f172a !important;
    background-color: #0f172a !important;
    color: #ffffff !important;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.25);
}
.user-role-card.active i, .user-role-card.active span {
    color: #ffffff !important;
}
</style>

<div class="container-fluid p-4">
    <!-- Header Banner -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1">
                <i class="bi bi-people-fill me-2"></i> User &amp; Privilege Management
            </h4>
            <p class="text-muted small mb-0">Manage accounts across Admin, HoD, Subject Faculty, Student, and Parent roles.</p>
        </div>
        <a href="<?php echo BASE_URL; ?>modules/dashboard/admin_dashboard.php" class="btn btn-outline-secondary btn-sm px-3 fw-bold">
            <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show mb-4" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Card 1: Add New User Account -->
    <div class="card-custom p-4 shadow-sm border mb-4">
        <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-3">
            <h5 class="fw-bold text-primary mb-0">
                <i class="bi bi-person-plus-fill me-2"></i> Add New User Account
            </h5>
            <span class="badge bg-warning text-dark border px-3 py-2 fw-semibold">
                Step 1: Select Role &rarr; Step 2: Fill Details
            </span>
        </div>

        <form action="add_user.php" method="POST" id="addUserForm">
            <input type="hidden" name="action" value="add_user">
            <input type="hidden" name="role_key" id="selected_role_key" value="student">

            <!-- STEP 1: SELECT ROLE -->
            <div class="mb-4">
                <label class="form-label text-uppercase fw-bold text-muted small mb-3">
                    STEP 1 &mdash; SELECT ROLE <span class="text-danger">*</span>
                </label>
                <div class="row g-3">
                    <!-- Admin -->
                    <div class="col-md-20 col-sm-6">
                        <div class="user-role-card" data-role="admin" onclick="selectRole('admin')">
                            <i class="bi bi-shield-lock-fill d-block fs-3 mb-1 text-primary"></i>
                            <span class="fw-bold d-block">Admin</span>
                        </div>
                    </div>
                    <!-- HoD -->
                    <div class="col-md-20 col-sm-6">
                        <div class="user-role-card" data-role="hod" onclick="selectRole('hod')">
                            <i class="bi bi-person-badge-fill d-block fs-3 mb-1 text-primary"></i>
                            <span class="fw-bold d-block">HoD</span>
                        </div>
                    </div>
                    <!-- Subject Faculty -->
                    <div class="col-md-20 col-sm-6">
                        <div class="user-role-card" data-role="faculty" onclick="selectRole('faculty')">
                            <i class="bi bi-display-fill d-block fs-3 mb-1 text-primary"></i>
                            <span class="fw-bold d-block">Subject Faculty</span>
                        </div>
                    </div>
                    <!-- Student -->
                    <div class="col-md-20 col-sm-6">
                        <div class="user-role-card active" data-role="student" onclick="selectRole('student')">
                            <i class="bi bi-mortarboard-fill d-block fs-3 mb-1 text-primary"></i>
                            <span class="fw-bold d-block">Student</span>
                        </div>
                    </div>
                    <!-- Parent -->
                    <div class="col-md-20 col-sm-6">
                        <div class="user-role-card" data-role="parent" onclick="selectRole('parent')">
                            <i class="bi bi-house-door-fill d-block fs-3 mb-1 text-primary"></i>
                            <span class="fw-bold d-block">Parent</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 2: FILL DETAILS -->
            <div class="pt-3 border-top">
                <label class="form-label text-uppercase fw-bold text-muted small mb-3">
                    STEP 2 &mdash; FILL DETAILS (<span id="role_label_display" class="text-primary fw-bold">Student</span>) <span class="text-danger">*</span>
                </label>
                <div class="row g-3">
                    <!-- Full Name -->
                    <div class="col-md-6">
                        <label class="form-label font-weight-bold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Dr. Rajesh Kumar / Aditya Nalawade" required>
                    </div>

                    <!-- Username / PRN / Emp ID -->
                    <div class="col-md-6">
                        <label class="form-label font-weight-bold" id="username_label">Username / PRN / Emp ID <span class="text-danger">*</span></label>
                        <input type="text" name="username" class="form-control" placeholder="e.g. 125UEC1003 or EMP102" required>
                    </div>

                    <!-- Email Address -->
                    <div class="col-md-6">
                        <label class="form-label font-weight-bold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" placeholder="user@zeal.edu.in" required>
                    </div>

                    <!-- Password -->
                    <div class="col-md-6">
                        <label class="form-label font-weight-bold">Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="password" id="user_pass_input" class="form-control" placeholder="Create strong password" required minlength="6">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassView()">
                                <i class="bi bi-eye-slash" id="pass_toggle_icon"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Additional Student PRN/Roll (Shown if Student/Parent) -->
                    <div class="col-md-6" id="student_extra_fields">
                        <label class="form-label font-weight-bold">Ward's ZPRN / PRN Number</label>
                        <input type="text" name="prn" class="form-control" placeholder="e.g. ZPRN20261001">
                    </div>

                    <div class="col-md-6" id="roll_extra_field">
                        <label class="form-label font-weight-bold">Roll Number</label>
                        <input type="text" name="roll_no" class="form-control" placeholder="e.g. 101">
                    </div>

                    <div class="col-md-6" id="relation_extra_field" style="display: none;">
                        <label class="form-label font-weight-bold">Relation to Student</label>
                        <select name="relation" class="form-select">
                            <option value="Father">Father</option>
                            <option value="Mother">Mother</option>
                            <option value="Guardian">Guardian</option>
                            <option value="Parent">Parent</option>
                        </select>
                    </div>
                </div>

                <div class="mt-4 text-end">
                    <button type="submit" class="btn btn-oxford px-4 py-2 fw-bold">
                        <i class="bi bi-person-plus-fill me-1"></i> Create User Account
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Card 2: Existing User Accounts Table -->
    <div class="card-custom p-4 shadow-sm border">
        <div class="row g-3 align-items-center mb-3">
            <div class="col-md-5">
                <h5 class="fw-bold text-primary mb-0">
                    <i class="bi bi-people-fill me-2"></i> Existing User Accounts
                </h5>
            </div>
            <div class="col-md-7">
                <form method="GET" action="add_user.php" class="row g-2 align-items-center justify-content-end">
                    <div class="col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" name="search" class="form-control" placeholder="Search name / email..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">All Roles</option>
                            <option value="admin" <?php echo ($roleFilter === 'admin') ? 'selected' : ''; ?>>Admin</option>
                            <option value="hod" <?php echo ($roleFilter === 'hod') ? 'selected' : ''; ?>>HoD</option>
                            <option value="faculty" <?php echo ($roleFilter === 'faculty') ? 'selected' : ''; ?>>Faculty</option>
                            <option value="gfm" <?php echo ($roleFilter === 'gfm') ? 'selected' : ''; ?>>GFM</option>
                            <option value="student" <?php echo ($roleFilter === 'student') ? 'selected' : ''; ?>>Student</option>
                            <option value="parent" <?php echo ($roleFilter === 'parent') ? 'selected' : ''; ?>>Parent</option>
                        </select>
                    </div>
                    <div class="col-md-3 text-end">
                        <span class="badge bg-success px-3 py-2 fs-7 fw-bold"><?php echo $totalAccountsCount; ?> Accounts</span>
                    </div>
                </form>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>FULL NAME</th>
                        <th>EMAIL ADDRESS</th>
                        <th>ROLE</th>
                        <th>CREATED ON</th>
                        <th class="text-center">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($existingUsers)): ?>
                        <?php foreach ($existingUsers as $idx => $u): ?>
                            <tr>
                                <td><?php echo $idx + 1; ?></td>
                                <td class="fw-bold text-dark"><?php echo htmlspecialchars($u['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($u['email']); ?></td>
                                <td>
                                    <span class="badge <?php echo $roleBadgeClass[$u['role_key']] ?? 'bg-secondary'; ?> text-uppercase">
                                        <?php echo htmlspecialchars($u['role_key']); ?>
                                    </span>
                                </td>
                                <td><small class="text-muted"><?php echo date('d M Y', strtotime($u['created_at'])); ?></small></td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="edit_user.php?id=<?php echo $u['id']; ?>" class="btn btn-outline-primary" title="Edit User">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <a href="delete_user.php?id=<?php echo $u['id']; ?>" class="btn btn-outline-danger" onclick="return confirm('Are you sure you want to delete this user account?');" title="Delete User">
                                            <i class="bi bi-trash"></i> Delete
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No user accounts found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function selectRole(roleKey) {
    document.querySelectorAll('.user-role-card').forEach(card => card.classList.remove('active'));
    let activeCard = document.querySelector(`.user-role-card[data-role="${roleKey}"]`);
    if (activeCard) activeCard.classList.add('active');
    
    document.getElementById('selected_role_key').value = roleKey;
    
    let roleTitleMap = {
        'admin': 'Administrator',
        'hod': 'Head of Department (HoD)',
        'faculty': 'Subject Faculty',
        'student': 'Student',
        'parent': 'Parent'
    };
    document.getElementById('role_label_display').textContent = roleTitleMap[roleKey] || roleKey;

    let studentFields = document.getElementById('student_extra_fields');
    let rollField = document.getElementById('roll_extra_field');
    let relationField = document.getElementById('relation_extra_field');
    
    if (roleKey === 'student') {
        studentFields.style.display = 'block';
        rollField.style.display = 'block';
        if (relationField) relationField.style.display = 'none';
    } else if (roleKey === 'parent') {
        studentFields.style.display = 'block';
        rollField.style.display = 'none';
        if (relationField) relationField.style.display = 'block';
    } else {
        studentFields.style.display = 'none';
        rollField.style.display = 'none';
        if (relationField) relationField.style.display = 'none';
    }
}

function togglePassView() {
    let input = document.getElementById('user_pass_input');
    let icon = document.getElementById('pass_toggle_icon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    } else {
        input.type = 'password';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
