<?php
// includes/header.php - Common Header Component
?>

<!-- Modern Header -->
<header class="app-header">
    <button class="icon-button" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>
    
    <div class="header-logo-container">
        <img src="logo.png" alt="TonyComm" class="header-logo-img">
    </div>
    
    <div class="app-header__actions">
        <div class="notification-dropdown">
            <button class="icon-button notification-bell" onclick="toggleNotifications()" id="notificationBell">
                <i class="fas fa-bell"></i>
                <span class="notification-badge" id="notificationCount">3</span>
            </button>
            <div class="notification-dropdown-menu" id="notificationDropdown">
                <div class="notification-header">
                    <h3>Notifications</h3>
                    <button class="mark-all-read" onclick="markAllAsRead()">Mark all read</button>
                </div>
                <div class="notification-list">
                    <div class="notification-item unread">
                        <div class="notification-icon">
                            <i class="fas fa-file-invoice text-primary"></i>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title">New invoice generated</div>
                            <div class="notification-time">2 hours ago</div>
                        </div>
                    </div>
                    <div class="notification-item unread">
                        <div class="notification-icon">
                            <i class="fas fa-tools text-warning"></i>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title">Network maintenance tomorrow</div>
                            <div class="notification-time">1 day ago</div>
                        </div>
                    </div>
                    <div class="notification-item">
                        <div class="notification-icon">
                            <i class="fas fa-check-circle text-success"></i>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title">Payment received</div>
                            <div class="notification-time">3 days ago</div>
                        </div>
                    </div>
                </div>
                <div class="notification-footer">
                    <a href="notifications.php" class="view-all-notifications">View all notifications</a>
                </div>
            </div>
        </div>
        <button class="icon-button" onclick="showProfile()">
            <i class="fas fa-user"></i>
        </button>
    </div>
</header>

<style>
/* Force light theme for header component */
.app-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.75rem 1rem;
    background: #ffffff !important;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
    position: sticky;
    top: 0;
    z-index: 1000;
    min-height: 60px;
    color-scheme: light only !important;
}

.header-logo-container {
    position: absolute;
    left: 50%;
    transform: translateX(-50%);
    display: flex;
    align-items: center;
    justify-content: center;
}

.header-logo-img {
    height: 35px;
    width: auto;
    max-width: 150px;
    object-fit: contain;
    transition: all 0.3s ease;
}

.icon-button {
    background: none;
    border: none;
    padding: 0.5rem;
    cursor: pointer;
    color: #333;
    font-size: 1.1rem;
    border-radius: 50%;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background-color 0.2s ease;
}

.icon-button:hover {
    background-color: rgba(0, 0, 0, 0.05);
}

.app-header__actions {
    display: flex;
    gap: 0.5rem;
    margin-left: auto;
    align-items: center;
}

/* Notification Dropdown Styles */
.notification-dropdown {
    position: relative;
}

.notification-bell {
    position: relative;
}

.notification-badge {
    position: absolute;
    top: -5px;
    right: -5px;
    background: #dc3545;
    color: white;
    border-radius: 50%;
    width: 18px;
    height: 18px;
    font-size: 0.7rem;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
}

.notification-dropdown-menu {
    position: absolute;
    right: 0;
    top: 100%;
    width: 320px;
    background: white;
    border-radius: 8px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
    border: 1px solid #e5e7eb;
    z-index: 1000;
    display: none;
    max-height: 400px;
    overflow: hidden;
}

.notification-dropdown-menu.show {
    display: block;
    animation: slideDown 0.2s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.notification-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 20px;
    border-bottom: 1px solid #e5e7eb;
}

.notification-header h3 {
    margin: 0;
    font-size: 1.1rem;
    font-weight: 600;
    color: #111827;
}

.mark-all-read {
    background: none;
    border: none;
    color: #1a73e8;
    font-size: 0.875rem;
    cursor: pointer;
    font-weight: 500;
}

.mark-all-read:hover {
    text-decoration: underline;
}

.notification-list {
    max-height: 280px;
    overflow-y: auto;
}

.notification-item {
    display: flex;
    padding: 12px 20px;
    border-bottom: 1px solid #f3f4f6;
    transition: background-color 0.2s ease;
    cursor: pointer;
}

.notification-item:hover {
    background-color: #f9fafb;
}

.notification-item.unread {
    background-color: #eff6ff;
}

.notification-item.unread::before {
    content: '';
    position: absolute;
    left: 0;
    width: 3px;
    height: 100%;
    background: #1a73e8;
}

.notification-icon {
    margin-right: 12px;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background-color: #f3f4f6;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.notification-content {
    flex: 1;
}

.notification-title {
    font-size: 0.875rem;
    font-weight: 500;
    color: #111827;
    margin-bottom: 2px;
}

.notification-time {
    font-size: 0.75rem;
    color: #6b7280;
}

.notification-footer {
    padding: 12px 20px;
    border-top: 1px solid #e5e7eb;
    text-align: center;
}

.view-all-notifications {
    color: #1a73e8;
    text-decoration: none;
    font-size: 0.875rem;
    font-weight: 500;
}

.view-all-notifications:hover {
    text-decoration: underline;
}

.text-primary { color: #1a73e8; }
.text-warning { color: #f59e0b; }
.text-success { color: #10b981; }

/* Responsive adjustments */
@media (max-width: 768px) {
    .app-header {
        padding: 0.5rem;
    }
    
    .header-logo-img {
        height: 30px;
        max-width: 120px;
    }
    
    .icon-button {
        width: 36px;
        height: 36px;
        font-size: 1rem;
    }
}

@media (max-width: 480px) {
    .header-logo-img {
        height: 28px;
        max-width: 100px;
    }
    
    .app-header__actions {
        gap: 0.25rem;
    }
}
</style>

<script>
// Common header JavaScript
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('mobileOverlay');
    if (sidebar && overlay) {
        sidebar.classList.toggle('show');
        overlay.style.display = sidebar.classList.contains('show') ? 'block' : 'none';
    }
}

// Notification dropdown functions
function toggleNotifications() {
    const dropdown = document.getElementById('notificationDropdown');
    dropdown.classList.toggle('show');
    
    // Close dropdown when clicking outside
    if (dropdown.classList.contains('show')) {
        document.addEventListener('click', closeNotificationsOnOutsideClick);
    } else {
        document.removeEventListener('click', closeNotificationsOnOutsideClick);
    }
}

function closeNotificationsOnOutsideClick(event) {
    const dropdown = document.getElementById('notificationDropdown');
    const bell = document.getElementById('notificationBell');
    
    if (!dropdown.contains(event.target) && !bell.contains(event.target)) {
        dropdown.classList.remove('show');
        document.removeEventListener('click', closeNotificationsOnOutsideClick);
    }
}

function markAllAsRead() {
    const unreadItems = document.querySelectorAll('.notification-item.unread');
    unreadItems.forEach(item => {
        item.classList.remove('unread');
    });
    
    // Update badge count
    const badge = document.getElementById('notificationCount');
    badge.textContent = '0';
    badge.style.display = 'none';
    
    // Here you would also make an AJAX call to mark notifications as read in the database
    console.log('All notifications marked as read');
}

function showNotifications() {
    // Navigate to full notifications page
    window.location.href = 'notifications.php';
}

function showProfile() {
    window.location.href = 'profile setting.php';
}
</script>