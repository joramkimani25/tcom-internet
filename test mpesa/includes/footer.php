<?php
// includes/footer.php - Common Footer Component
?>

<!-- Bottom Navigation -->
<nav class="bottom-nav">
    <a href="dashboard.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'nav-item--active' : ''; ?>">
        <i class="fas fa-home nav-item__icon"></i>
        <span class="nav-item__label">Home</span>
    </a>
    <a href="usage.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'usage.php' ? 'nav-item--active' : ''; ?>">
        <i class="fas fa-chart-line nav-item__icon"></i>
        <span class="nav-item__label">Usage</span>
    </a>
    <a href="billing.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'billing.php' ? 'nav-item--active' : ''; ?>">
        <i class="fas fa-credit-card nav-item__icon"></i>
        <span class="nav-item__label">Billing</span>
    </a>
    <a href="profile setting.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'profile setting.php' ? 'nav-item--active' : ''; ?>">
        <i class="fas fa-user nav-item__icon"></i>
        <span class="nav-item__label">Profile</span>
    </a>
</nav>