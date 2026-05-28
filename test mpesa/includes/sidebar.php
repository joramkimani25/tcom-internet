<?php
// includes/sidebar.php - Enhanced Mobile Navigation Sidebar
require_once 'auth.php';
$customer = getCustomerData();

// Function to get user initials
function getInitials($name) {
    if (empty($name)) return 'U';
    $words = explode(' ', trim($name));
    $initials = '';
    foreach ($words as $word) {
        if (!empty($word)) {
            $initials .= strtoupper($word[0]);
        }
    }
    return substr($initials, 0, 2);
}
?>

<!-- Enhanced Mobile Overlay -->
<div class="mobile-overlay" id="mobileOverlay" onclick="closeSidebar()"></div>

<!-- Enhanced Sidebar Navigation -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <!-- Enhanced Close Button -->
        <button class="sidebar-close" onclick="closeSidebar()">
            <i class="fas fa-times"></i>
        </button>
        
        <!-- Enhanced Customer Profile Section -->
        <div class="sidebar-profile">
            <div class="profile-avatar-container">
                <div class="profile-avatar">
                    <?php if (!empty($customer['avatar_url'])): ?>
                        <img src="<?php echo htmlspecialchars($customer['avatar_url']); ?>" 
                             alt="<?php echo htmlspecialchars($customer['name']); ?>" 
                             class="avatar-image">
                    <?php else: ?>
                        <div class="avatar-fallback">
                            <?php echo getInitials($customer['name'] ?? 'User'); ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="avatar-status-indicator"></div>
            </div>
            
            <div class="profile-info">
                <div class="profile-name"><?php echo htmlspecialchars($customer['name'] ?? 'User'); ?></div>
                <div class="profile-phone">
                    <i class="fas fa-phone-alt"></i>
                    <?php echo htmlspecialchars($customer['phone_number'] ?? 'No phone'); ?>
                </div>
                <?php if (!empty($customer['email'])): ?>
                <div class="profile-email">
                    <i class="fas fa-envelope"></i>
                    <?php echo htmlspecialchars($customer['email']); ?>
                </div>
                <?php endif; ?>
                <div class="profile-status status-online">
                    <i class="fas fa-circle"></i>
                    Active Account
                </div>
            </div>
        </div>
    </div>

    <!-- Enhanced Navigation -->
    <nav class="sidebar-nav">
        <div class="nav-section">
            <div class="nav-section-label">Main</div>
            <a href="dashboard.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-home"></i>
                </div>
                <span class="nav-text">Dashboard</span>
            </a>
            
            <a href="usage.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <span class="nav-text">Data Usage</span>
            </a>
            
            <a href="billing.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-credit-card"></i>
                </div>
                <span class="nav-text">Billing & Payments</span>
            </a>
        </div>

        <div class="nav-section">
            <div class="nav-section-label">Services</div>
            <a href="plans.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-wifi"></i>
                </div>
                <span class="nav-text">Internet Plans</span>
                <span class="nav-badge nav-badge-new">Upgrade</span>
            </a>
            
            <a href="customer_statement.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>
                <span class="nav-text">Download Statement</span>
            </a>
            
            <a href="payment.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-mobile-alt"></i>
                </div>
                <span class="nav-text">M-Pesa Payment</span>
                <span class="nav-badge nav-badge-new">New</span>
            </a>
        </div>

        <div class="nav-section">
            <div class="nav-section-label">Account</div>
            <a href="profile setting.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-user-cog"></i>
                </div>
                <span class="nav-text">Profile Settings</span>
            </a>
            
            <a href="support.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-headset"></i>
                </div>
                <span class="nav-text">Support</span>
            </a>
            
            <a href="notifications.php" class="nav-item">
                <div class="nav-icon">
                    <i class="fas fa-bell"></i>
                </div>
                <span class="nav-text">Notifications</span>
                <span class="nav-badge">3</span>
            </a>
        </div>
        
        <!-- Enhanced Logout Section -->
        <div class="nav-section nav-section-bottom">
            <a href="logout.php" class="nav-item nav-item-logout">
                <div class="nav-icon">
                    <i class="fas fa-sign-out-alt"></i>
                </div>
                <span class="nav-text">Logout</span>
            </a>
        </div>
    </nav>
    
    <!-- Enhanced Footer -->
    <div class="sidebar-footer">
        <div class="app-info">
            <div class="app-logo">
                <i class="fas fa-bolt"></i>
            </div>
            <div class="app-details">
                <div class="app-version">TonyComm v1.0</div>
                <div class="app-status">
                    <i class="fas fa-circle"></i>
                    All systems operational
                </div>
            </div>
        </div>
    </div>
</aside>

<style>
/* Enhanced Variables */
:root {
    --sidebar-width: 340px;
    --sidebar-bg: rgba(255, 255, 255, 0.98);
    --sidebar-backdrop: blur(20px);
    --primary-color: #1a73e8;
    --primary-gradient: linear-gradient(135deg, #1a73e8 0%, #6c8ef5 100%);
    --success-color: #10b981;
    --danger-color: #ef4444;
    --warning-color: #f59e0b;
    --text-primary: #1f2937;
    --text-secondary: #6b7280;
    --text-tertiary: #9ca3af;
    --border-color: rgba(0, 0, 0, 0.08);
    --hover-bg: rgba(26, 115, 232, 0.06);
    --radius-sm: 8px;
    --radius-md: 12px;
    --radius-lg: 16px;
    --radius-xl: 20px;
    --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.08);
    --shadow-md: 0 8px 24px rgba(0, 0, 0, 0.12);
    --shadow-lg: 0 16px 48px rgba(0, 0, 0, 0.15);
    --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Enhanced Sidebar Base */
.sidebar {
    position: fixed;
    top: 0;
    left: -340px;
    width: var(--sidebar-width);
    height: 100vh;
    background: var(--sidebar-bg);
    z-index: 1000;
    overflow-y: auto;
    transition: var(--transition);
    box-shadow: var(--shadow-lg);
    display: flex;
    flex-direction: column;
    backdrop-filter: var(--sidebar-backdrop);
    border-right: 1px solid var(--border-color);
    transform: translateX(-20px);
    opacity: 0;
}

.sidebar.show {
    left: 0;
    transform: translateX(0);
    opacity: 1;
}

/* Enhanced Header */
.sidebar-header {
    padding: 24px 24px 20px;
    background: var(--sidebar-bg);
    border-bottom: 1px solid var(--border-color);
    position: relative;
    background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
}

.sidebar-close {
    position: absolute;
    top: 16px;
    right: 16px;
    width: 36px;
    height: 36px;
    border: none;
    background: rgba(0, 0, 0, 0.06);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: var(--text-secondary);
    transition: var(--transition);
    font-size: 0.95rem;
    backdrop-filter: blur(10px);
}

.sidebar-close:hover {
    background: var(--danger-color);
    color: white;
    transform: rotate(90deg) scale(1.1);
    box-shadow: var(--shadow-sm);
}

/* Enhanced Profile Section */
.sidebar-profile {
    text-align: center;
    margin-top: 8px;
}

.profile-avatar-container {
    position: relative;
    display: inline-block;
    margin-bottom: 16px;
}

.profile-avatar {
    width: 88px;
    height: 88px;
    border-radius: var(--radius-xl);
    background: var(--primary-gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
    font-size: 1.75rem;
    color: white;
    border: 4px solid #ffffff;
    box-shadow: var(--shadow-md);
    overflow: hidden;
    position: relative;
    transition: var(--transition);
}

.profile-avatar:hover {
    transform: scale(1.05);
    box-shadow: var(--shadow-lg);
}

.avatar-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: var(--radius-xl);
}

.avatar-fallback {
    font-weight: 700;
    font-size: 1.5rem;
    color: white;
}

.avatar-status-indicator {
    position: absolute;
    bottom: 4px;
    right: 4px;
    width: 16px;
    height: 16px;
    background: var(--success-color);
    border: 2px solid white;
    border-radius: 50%;
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.4);
    animation: status-pulse 2s infinite;
}

@keyframes status-pulse {
    0%, 100% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.2); opacity: 0.8; }
}

.profile-info {
    color: var(--text-primary);
}

.profile-name {
    font-size: 1.25rem;
    font-weight: 700;
    margin-bottom: 8px;
    color: var(--text-primary);
    line-height: 1.2;
}

.profile-phone,
.profile-email {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font-size: 0.875rem;
    color: var(--text-secondary);
    margin-bottom: 6px;
    font-weight: 400;
}

.profile-phone i,
.profile-email i {
    font-size: 0.75rem;
    opacity: 0.7;
}

.profile-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    background: rgba(16, 185, 129, 0.1);
    color: var(--success-color);
    border: 1px solid rgba(16, 185, 129, 0.2);
    transition: var(--transition);
    margin-top: 8px;
}

.profile-status:hover {
    background: rgba(16, 185, 129, 0.15);
    transform: translateY(-1px);
}

.profile-status i {
    font-size: 0.5rem;
    animation: pulse-dot 2s infinite;
}

/* Enhanced Navigation */
.sidebar-nav {
    flex: 1;
    padding: 20px 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.nav-section {
    margin-bottom: 16px;
}

.nav-section-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--text-tertiary);
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 0 24px 8px;
    margin-bottom: 8px;
    border-bottom: 1px solid var(--border-color);
}

.nav-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 20px;
    color: var(--text-primary);
    text-decoration: none;
    transition: var(--transition);
    margin: 0 12px;
    border-radius: var(--radius-lg);
    font-weight: 500;
    position: relative;
    overflow: hidden;
}

.nav-item::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    height: 100%;
    width: 3px;
    background: var(--primary-color);
    transform: scaleY(0);
    transition: var(--transition);
    border-radius: 0 2px 2px 0;
}

.nav-item:hover,
.nav-item:active,
.nav-item:focus {
    background: var(--hover-bg);
    color: var(--primary-color);
    transform: translateX(4px);
    box-shadow: var(--shadow-sm);
}

.nav-item:hover::before {
    transform: scaleY(1);
}

.nav-icon {
    width: 20px;
    height: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: var(--transition);
}

.nav-item:hover .nav-icon {
    transform: scale(1.1);
}

.nav-text {
    flex: 1;
    font-weight: 500;
}

.nav-badge {
    background: var(--danger-color);
    color: white;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 0.7rem;
    font-weight: 700;
    min-width: 20px;
    text-align: center;
    animation: gentle-pulse 2s ease-in-out infinite;
}

.nav-badge-new {
    background: var(--warning-color);
    font-size: 0.65rem;
    padding: 3px 6px;
}

/* Enhanced Logout Item */
.nav-section-bottom {
    margin-top: auto;
    margin-bottom: 0;
    padding-top: 16px;
    border-top: 1px solid var(--border-color);
}

.nav-item-logout {
    color: var(--danger-color);
    background: rgba(239, 68, 68, 0.04);
}

.nav-item-logout:hover {
    background: rgba(239, 68, 68, 0.1);
    color: #dc2626;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.15);
}

.nav-item-logout::before {
    background: var(--danger-color);
}

/* Enhanced Footer */
.sidebar-footer {
    padding: 20px;
    border-top: 1px solid var(--border-color);
    background: #f8fafc;
}

.app-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.app-logo {
    width: 36px;
    height: 36px;
    background: var(--primary-gradient);
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 0.9rem;
}

.app-details {
    flex: 1;
}

.app-version {
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 600;
    margin-bottom: 2px;
}

.app-status {
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--success-color);
    font-size: 0.75rem;
    font-weight: 600;
}

.app-status i {
    font-size: 0.5rem;
    animation: status-pulse 2s infinite;
}

/* Enhanced Mobile Overlay */
.mobile-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(8px);
    z-index: 999;
    display: none;
    opacity: 0;
    animation: overlay-fade-in 0.3s ease forwards;
}

@keyframes overlay-fade-in {
    to { opacity: 1; }
}

@keyframes gentle-pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.05); }
}

/* Active State */
.nav-item.active {
    background: rgba(26, 115, 232, 0.12);
    color: var(--primary-color);
    font-weight: 600;
}

.nav-item.active::before {
    transform: scaleY(1);
}

/* Scrollbar Styling */
.sidebar {
    scrollbar-width: thin;
    scrollbar-color: rgba(0, 0, 0, 0.2) transparent;
}

.sidebar::-webkit-scrollbar {
    width: 4px;
}

.sidebar::-webkit-scrollbar-track {
    background: transparent;
}

.sidebar::-webkit-scrollbar-thumb {
    background: rgba(0, 0, 0, 0.2);
    border-radius: 10px;
}

.sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(0, 0, 0, 0.3);
}

/* Responsive Design */
@media (max-width: 768px) {
    .sidebar {
        width: 300px;
        left: -300px;
    }
    
    .sidebar-header {
        padding: 20px 20px 16px;
    }
    
    .profile-avatar {
        width: 76px;
        height: 76px;
    }
    
    .nav-section-label,
    .nav-item {
        padding-left: 16px;
        padding-right: 16px;
    }
}

/* Accessibility */
@media (prefers-reduced-motion: reduce) {
    .sidebar,
    .nav-item,
    .profile-avatar,
    .profile-status,
    .nav-badge,
    .sidebar-close {
        transition: none;
        animation: none;
    }
}

/* High contrast mode support */
@media (prefers-contrast: high) {
    .sidebar {
        background: white;
        border-right: 2px solid #000;
    }
    
    .nav-item:hover {
        background: #e5e5e5;
        border: 1px solid #000;
    }
}
</style>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('mobileOverlay');
    const isOpening = !sidebar.classList.contains('show');
    
    sidebar.classList.toggle('show');
    
    if (isOpening) {
        overlay.style.display = 'block';
        setTimeout(() => overlay.style.opacity = '1', 10);
        document.body.style.overflow = 'hidden';
    } else {
        closeSidebar();
    }
}

function closeSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('mobileOverlay');
    
    sidebar.classList.remove('show');
    overlay.style.opacity = '0';
    setTimeout(() => {
        overlay.style.display = 'none';
        document.body.style.overflow = '';
    }, 300);
}

// Enhanced initialization
document.addEventListener('DOMContentLoaded', function() {
    const navLinks = document.querySelectorAll('.sidebar-nav a');
    
    // Add click handlers with ripple effect
    navLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            // Add ripple effect
            const ripple = document.createElement('span');
            const rect = this.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;
            
            ripple.style.cssText = `
                position: absolute;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.6);
                transform: scale(0);
                animation: ripple 0.6s linear;
                width: ${size}px;
                height: ${size}px;
                left: ${x}px;
                top: ${y}px;
                pointer-events: none;
            `;
            
            this.style.position = 'relative';
            this.style.overflow = 'hidden';
            this.appendChild(ripple);
            
            setTimeout(() => {
                ripple.remove();
            }, 600);
            
            // Close sidebar after delay for mobile
            if (window.innerWidth <= 768) {
                setTimeout(closeSidebar, 300);
            }
        });
    });
    
    // Enhanced active page detection
    const currentPage = window.location.pathname.split('/').pop() || 'dashboard.php';
    navLinks.forEach(link => {
        const linkPage = link.getAttribute('href');
        if (linkPage === currentPage || 
            (currentPage === '' && linkPage === 'dashboard.php') ||
            linkPage.includes(currentPage)) {
            link.classList.add('active');
        }
    });
    
    // Enhanced keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeSidebar();
        }
        
        // Tab navigation within sidebar
        if (e.key === 'Tab' && document.getElementById('sidebar').classList.contains('show')) {
            const focusableElements = document.querySelectorAll('.sidebar a, .sidebar button');
            const firstElement = focusableElements[0];
            const lastElement = focusableElements[focusableElements.length - 1];
            
            if (e.shiftKey) {
                if (document.activeElement === firstElement) {
                    lastElement.focus();
                    e.preventDefault();
                }
            } else {
                if (document.activeElement === lastElement) {
                    firstElement.focus();
                    e.preventDefault();
                }
            }
        }
    });
    
    // Close on resize
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            closeSidebar();
        }
    });
});

// Add ripple animation
const style = document.createElement('style');
style.textContent = `
    @keyframes ripple {
        to {
            transform: scale(4);
            opacity: 0;
        }
    }
`;
document.head.appendChild(style);
</script>