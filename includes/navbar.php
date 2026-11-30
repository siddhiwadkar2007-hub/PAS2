<?php
if (!isset($_SESSION['user_id'])) {
    return;
}

$userRole = $_SESSION['role_key'] ?? '';
$userId = $_SESSION['user_id'];
$navbarInfo = getUserNavbarDetails($userId, $userRole);
?>
<nav class="main-navbar no-print">
    <div class="d-flex align-items-center gap-3">
        <button type="button" id="sidebarCollapse" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-list fs-5"></i>
        </button>
        <div class="d-none d-md-block">
            <span class="badge bg-primary text-white text-uppercase tracking-wider px-2 py-1">
                <?php echo htmlspecialchars($navbarInfo['role_title']); ?> Dashboard
            </span>
        </div>
    </div>

    <div class="d-flex align-items-center gap-3">
        <!-- User Info Badge -->
        <div class="user-details-box text-end">
            <div class="user-info-text">
                <span class="user-name">
                    <i class="bi bi-person-circle me-1 text-primary"></i>
                    <?php echo htmlspecialchars($navbarInfo['name']); ?>
                </span>
                <?php if (!empty($navbarInfo['extra_info'])): ?>
                    <span class="user-meta small text-muted">
                        <?php echo htmlspecialchars($navbarInfo['extra_info']); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Theme Switcher Button -->
        <button type="button" class="theme-toggle-btn" id="themeToggleBtn" title="Toggle Light/Dark Theme" onclick="toggleTheme()">
            <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
            <span class="d-none d-sm-inline fs-7" id="themeText">Theme</span>
        </button>

        <!-- User Options Dropdown with Initials Avatar & Name -->
        <div class="dropdown">
            <button class="btn btn-sm btn-light border dropdown-toggle d-flex align-items-center gap-2" type="button" id="userMenuDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="badge bg-primary rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold" style="width: 28px; height: 28px; font-size: 0.75rem;">
                    <?php echo htmlspecialchars($navbarInfo['initials']); ?>
                </span>
                <span class="fw-bold fs-7"><?php echo htmlspecialchars($navbarInfo['name']); ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="userMenuDropdown">
                <li>
                    <a class="dropdown-item" href="<?php echo BASE_URL; ?>modules/authentication/reset_password.php">
                        <i class="bi bi-key-fill me-2 text-primary"></i> Reset Password
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item text-danger" href="<?php echo BASE_URL; ?>modules/authentication/logout.php">
                        <i class="bi bi-box-arrow-right me-2"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- Scrollable Main Content Body -->
<div class="main-content-body">
