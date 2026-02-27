/**
 * Employee Manager - Main JavaScript File
 * 
 * This file contains shared JavaScript functionality used across
 * all pages of the Employee Manager application. It provides
 * utility functions, API handlers, and common UI interactions.
 * 
 * @version 1.0
 */

// ============================================
// CONFIGURATION
// Application configuration constants
// ============================================

const APP_CONFIG = {
    // API base URL for backend requests
    API_BASE_URL: 'api',
    
    // Session storage keys
    SESSION_KEY: 'userSession',
    
    // Local storage keys
    APPLICATION_PREFIX: 'jobApplication_',
    
    // Timeouts
    TOAST_DURATION: 3000,
    REDIRECT_DELAY: 1000,
    
    // Date formats
    DATE_FORMAT: { year: 'numeric', month: 'short', day: 'numeric' },
    DATETIME_FORMAT: { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' },
    
    // Validation patterns
    PATTERNS: {
        EMAIL: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
        USERNAME: /^[a-zA-Z0-9_]+$/,
        PASSWORD: /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/
    }
};

// ============================================
// UTILITY FUNCTIONS
// General purpose utility functions
// ============================================

/**
 * Safely get element by ID
 * @param {string} id - Element ID
 * @returns {HTMLElement|null} - The element or null
 */
function $(id) {
    return document.getElementById(id);
}

/**
 * Query selector shorthand
 * @param {string} selector - CSS selector
 * @param {HTMLElement} parent - Parent element (optional)
 * @returns {HTMLElement|null} - The element or null
 */
function qs(selector, parent = document) {
    return parent.querySelector(selector);
}

/**
 * Query selector all shorthand
 * @param {string} selector - CSS selector
 * @param {HTMLElement} parent - Parent element (optional)
 * @returns {NodeList} - List of elements
 */
function qsa(selector, parent = document) {
    return parent.querySelectorAll(selector);
}

/**
 * Create element with attributes
 * @param {string} tag - Tag name
 * @param {Object} attrs - Attributes object
 * @param {string} text - Inner text (optional)
 * @returns {HTMLElement} - Created element
 */
function createElement(tag, attrs = {}, text = '') {
    const element = document.createElement(tag);
    Object.entries(attrs).forEach(([key, value]) => {
        if (key === 'className') {
            element.className = value;
        } else if (key === 'dataset') {
            Object.entries(value).forEach(([dataKey, dataValue]) => {
                element.dataset[dataKey] = dataValue;
            });
        } else {
            element.setAttribute(key, value);
        }
    });
    if (text) {
        element.textContent = text;
    }
    return element;
}

/**
 * Format date for display
 * @param {string|Date} date - Date to format
 * @param {Object} options - Intl.DateTimeFormat options
 * @returns {string} - Formatted date string
 */
function formatDate(date, options = APP_CONFIG.DATE_FORMAT) {
    const dateObj = date instanceof Date ? date : new Date(date);
    if (isNaN(dateObj.getTime())) {
        return 'Invalid Date';
    }
    return dateObj.toLocaleDateString('en-US', options);
}

/**
 * Format time for display
 * @param {string} time - Time string (HH:MM format)
 * @returns {string} - Formatted time string
 */
function formatTime(time) {
    if (!time) return '-';
    const [hours, minutes] = time.split(':').map(Number);
    const period = hours >= 12 ? 'PM' : 'AM';
    const displayHours = hours % 12 || 12;
    return `${displayHours}:${minutes.toString().padStart(2, '0')} ${period}`;
}

/**
 * Calculate work hours from check-in and check-out times
 * @param {string} checkIn - Check-in time
 * @param {string} checkOut - Check-out time
 * @returns {number} - Work hours
 */
function calculateWorkHours(checkIn, checkOut) {
    if (!checkIn || !checkOut) return 0;
    
    const [inHours, inMinutes] = checkIn.split(':').map(Number);
    const [outHours, outMinutes] = checkOut.split(':').map(Number);
    
    const inMinutesTotal = inHours * 60 + inMinutes;
    const outMinutesTotal = outHours * 60 + outMinutes;
    
    const diffMinutes = outMinutesTotal - inMinutesTotal;
    return Math.max(0, diffMinutes / 60);
}

/**
 * Get days until a specific date
 * @param {string|Date} date - Target date
 * @returns {number} - Days until date (negative if past)
 */
function getDaysUntil(date) {
    const targetDate = new Date(date);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    targetDate.setHours(0, 0, 0, 0);
    
    const diffTime = targetDate.getTime() - today.getTime();
    return Math.ceil(diffTime / (1000 * 60 * 60 * 24));
}

/**
 * Check if a date is overdue
 * @param {string|Date} date - Date to check
 * @returns {boolean} - True if overdue
 */
function isOverdue(date) {
    return getDaysUntil(date) < 0;
}

/**
 * Escape HTML to prevent XSS
 * @param {string} text - Text to escape
 * @returns {string} - Escaped text
 */
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

/**
 * Generate unique ID
 * @returns {string} - Unique ID string
 */
function generateId() {
    return Date.now().toString(36) + Math.random().toString(36).substr(2);
}

/**
 * Deep clone an object
 * @param {Object} obj - Object to clone
 * @returns {Object} - Cloned object
 */
function deepClone(obj) {
    return JSON.parse(JSON.stringify(obj));
}

/**
 * Debounce function execution
 * @param {Function} func - Function to debounce
 * @param {number} wait - Wait time in milliseconds
 * @returns {Function} - Debounced function
 */
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// ============================================
// SESSION MANAGEMENT
// Functions for handling user sessions
// ============================================

/**
 * Get current user session
 * @returns {Object|null} - User session data or null
 */
function getSession() {
    const sessionData = sessionStorage.getItem(APP_CONFIG.SESSION_KEY);
    if (sessionData) {
        try {
            return JSON.parse(sessionData);
        } catch (e) {
            sessionStorage.removeItem(APP_CONFIG.SESSION_KEY);
            return null;
        }
    }
    return null;
}

/**
 * Set user session
 * @param {Object} userData - User data to store
 */
function setSession(userData) {
    sessionStorage.setItem(APP_CONFIG.SESSION_KEY, JSON.stringify(userData));
}

/**
 * Update session data
 * @param {Object} updates - Data to update
 */
function updateSession(updates) {
    const session = getSession();
    if (session) {
        setSession({ ...session, ...updates });
    }
}

/**
 * Clear user session
 */
function clearSession() {
    sessionStorage.removeItem(APP_CONFIG.SESSION_KEY);
}

/**
 * Check if user is logged in
 * @returns {boolean} - True if logged in
 */
function isLoggedIn() {
    return getSession() !== null;
}

/**
 * Check if user is admin
 * @returns {boolean} - True if admin
 */
function isAdmin() {
    const session = getSession();
    return session && session.role === 'admin';
}

/**
 * Check if user is employee
 * @returns {boolean} - True if employee
 */
function isEmployee() {
    const session = getSession();
    return session && session.role === 'employee';
}

/**
 * Check if employee is approved
 * @returns {boolean} - True if approved
 */
function isApproved() {
    const session = getSession();
    return session && session.status === 'approved';
}

/**
 * Require authentication - redirect if not logged in
 * @param {string} redirectUrl - URL to redirect to
 */
function requireAuth(redirectUrl = 'auth.html') {
    if (!isLoggedIn()) {
        window.location.href = redirectUrl;
    }
}

/**
 * Redirect based on user role and status
 */
function redirectBasedOnRole() {
    const session = getSession();
    if (!session) {
        window.location.href = 'auth.html';
        return;
    }
    
    if (session.role === 'admin') {
        window.location.href = 'admin.html';
    } else if (session.status === 'pending') {
        window.location.href = 'jobapplication.html';
    } else if (session.status === 'approved') {
        window.location.href = 'employee.html';
    } else if (session.status === 'rejected') {
        window.location.href = 'rejected.html';
    }
}

/**
 * Logout user
 */
function logout() {
    clearSession();
    window.location.href = 'index.html';
}

// ============================================
// API HANDLERS
// Functions for making API requests
// ============================================

/**
 * Make API request
 * @param {string} endpoint - API endpoint
 * @param {Object} options - Fetch options
 * @returns {Promise<Object>} - Response data
 */
async function apiRequest(endpoint, options = {}) {
    const defaultOptions = {
        method: 'GET',
        headers: {
            'Content-Type': 'application/json'
        }
    };
    
    const mergedOptions = { ...defaultOptions, ...options };
    
    if (mergedOptions.body && typeof mergedOptions.body === 'object') {
        mergedOptions.body = JSON.stringify(mergedOptions.body);
    }
    
    try {
        const response = await fetch(`${APP_CONFIG.API_BASE_URL}/${endpoint}`, mergedOptions);
        const data = await response.json();
        
        if (!response.ok) {
            throw new Error(data.error || 'An error occurred');
        }
        
        return data;
    } catch (error) {
        console.error('API Request Error:', error);
        throw error;
    }
}

/**
 * API GET request
 * @param {string} endpoint - API endpoint
 * @returns {Promise<Object>} - Response data
 */
async function apiGet(endpoint) {
    return apiRequest(endpoint, { method: 'GET' });
}

/**
 * API POST request
 * @param {string} endpoint - API endpoint
 * @param {Object} data - Request body data
 * @returns {Promise<Object>} - Response data
 */
async function apiPost(endpoint, data) {
    return apiRequest(endpoint, { method: 'POST', body: data });
}

/**
 * API PUT request
 * @param {string} endpoint - API endpoint
 * @param {Object} data - Request body data
 * @returns {Promise<Object>} - Response data
 */
async function apiPut(endpoint, data) {
    return apiRequest(endpoint, { method: 'PUT', body: data });
}

/**
 * API DELETE request
 * @param {string} endpoint - API endpoint
 * @returns {Promise<Object>} - Response data
 */
async function apiDelete(endpoint) {
    return apiRequest(endpoint, { method: 'DELETE' });
}

// ============================================
// FORM VALIDATION
// Functions for form validation
// ============================================

/**
 * Validate email format
 * @param {string} email - Email to validate
 * @returns {boolean} - True if valid
 */
function isValidEmail(email) {
    return APP_CONFIG.PATTERNS.EMAIL.test(email);
}

/**
 * Validate username format
 * @param {string} username - Username to validate
 * @returns {boolean} - True if valid
 */
function isValidUsername(username) {
    return username.length >= 3 && APP_CONFIG.PATTERNS.USERNAME.test(username);
}

/**
 * Validate password strength
 * @param {string} password - Password to validate
 * @returns {Object} - Validation result
 */
function validatePassword(password) {
    const errors = [];
    
    if (password.length < 8) {
        errors.push('Password must be at least 8 characters long');
    }
    if (!/[A-Z]/.test(password)) {
        errors.push('Password must contain at least one uppercase letter');
    }
    if (!/[a-z]/.test(password)) {
        errors.push('Password must contain at least one lowercase letter');
    }
    if (!/[0-9]/.test(password)) {
        errors.push('Password must contain at least one number');
    }
    
    return {
        isValid: errors.length === 0,
        errors: errors
    };
}

/**
 * Clear form errors
 * @param {HTMLFormElement} form - Form element
 */
function clearFormErrors(form) {
    form.querySelectorAll('.form-error').forEach(el => el.textContent = '');
    form.querySelectorAll('.error').forEach(el => el.classList.remove('error'));
}

/**
 * Show form error
 * @param {string} fieldId - Field ID
 * @param {string} message - Error message
 */
function showFormError(fieldId, message) {
    const errorEl = $(fieldId + 'Error');
    const inputEl = $(fieldId);
    
    if (errorEl) {
        errorEl.textContent = message;
    }
    if (inputEl) {
        inputEl.classList.add('error');
    }
}

/**
 * Validate required fields
 * @param {HTMLFormElement} form - Form element
 * @param {Array<string>} fields - Array of field IDs
 * @returns {boolean} - True if all valid
 */
function validateRequired(form, fields) {
    let isValid = true;
    
    fields.forEach(fieldId => {
        const field = form.querySelector(`#${fieldId}`);
        if (field && !field.value.trim()) {
            showFormError(fieldId, 'This field is required');
            isValid = false;
        }
    });
    
    return isValid;
}

// ============================================
// UI COMPONENTS
// Functions for UI components
// ============================================

/**
 * Show toast notification
 * @param {string} message - Toast message
 * @param {string} type - Toast type (success, error, warning, info)
 * @param {number} duration - Duration in milliseconds
 */
function showToast(message, type = 'info', duration = APP_CONFIG.TOAST_DURATION) {
    let container = qs('.toast-container');
    
    if (!container) {
        container = createElement('div', { className: 'toast-container' });
        document.body.appendChild(container);
    }
    
    const toast = createElement('div', { className: `toast ${type}` }, message);
    container.appendChild(toast);
    
    setTimeout(() => {
        toast.style.opacity = '0';
        setTimeout(() => toast.remove(), 300);
    }, duration);
}

/**
 * Show alert message
 * @param {string} containerId - Container element ID
 * @param {string} message - Alert message
 * @param {string} type - Alert type
 */
function showAlert(containerId, message, type = 'info') {
    const container = $(containerId);
    if (container) {
        container.innerHTML = `
            <div class="alert alert-${type}" style="margin: 1rem;">
                ${escapeHtml(message)}
            </div>
        `;
    }
}

/**
 * Open modal
 * @param {string} modalId - Modal element ID
 */
function openModal(modalId) {
    const modal = $(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

/**
 * Close modal
 * @param {string} modalId - Modal element ID
 */
function closeModal(modalId) {
    const modal = $(modalId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

/**
 * Close all modals
 */
function closeAllModals() {
    qsa('.modal-overlay.active').forEach(modal => {
        modal.classList.remove('active');
    });
    document.body.style.overflow = '';
}

/**
 * Get badge HTML
 * @param {string} text - Badge text
 * @param {string} type - Badge type
 * @returns {string} - Badge HTML
 */
function getBadge(text, type = 'primary') {
    return `<span class="badge badge-${type}">${escapeHtml(text)}</span>`;
}

/**
 * Get status badge HTML
 * @param {string} status - Status value
 * @returns {string} - Badge HTML
 */
function getStatusBadge(status) {
    const statusConfig = {
        pending: { class: 'warning', label: 'Pending' },
        in_progress: { class: 'info', label: 'In Progress' },
        completed: { class: 'success', label: 'Completed' },
        cancelled: { class: 'danger', label: 'Cancelled' },
        present: { class: 'success', label: 'Present' },
        absent: { class: 'danger', label: 'Absent' },
        late: { class: 'warning', label: 'Late' },
        half_day: { class: 'info', label: 'Half Day' },
        leave: { class: 'secondary', label: 'Leave' },
        holiday: { class: 'secondary', label: 'Holiday' },
        approved: { class: 'success', label: 'Approved' },
        rejected: { class: 'danger', label: 'Rejected' },
        active: { class: 'success', label: 'Active' }
    };
    
    const config = statusConfig[status] || { class: 'secondary', label: status };
    return getBadge(config.label, config.class);
}

/**
 * Get priority badge HTML
 * @param {string} priority - Priority value
 * @returns {string} - Badge HTML
 */
function getPriorityBadge(priority) {
    const labels = {
        low: 'Low',
        medium: 'Medium',
        high: 'High',
        urgent: 'Urgent'
    };
    return getBadge(labels[priority] || priority, priority);
}

/**
 * Create progress bar HTML
 * @param {number} percentage - Progress percentage
 * @param {string} color - Progress bar color class
 * @returns {string} - Progress bar HTML
 */
function createProgressBar(percentage, color = '') {
    const colorClass = percentage >= 100 ? 'success' : color;
    return `
        <div class="progress">
            <div class="progress-bar ${colorClass}" style="width: ${Math.min(100, Math.max(0, percentage))}%"></div>
        </div>
    `;
}

// ============================================
// DATA TABLES
// Functions for rendering data tables
// ============================================

/**
 * Render data table
 * @param {string} tableId - Table body element ID
 * @param {Array} data - Data array
 * @param {Function} rowRenderer - Function to render each row
 */
function renderTable(tableId, data, rowRenderer) {
    const tbody = $(tableId);
    if (!tbody) return;
    
    if (!data || data.length === 0) {
        tbody.innerHTML = `<tr><td colspan="100" class="text-center" style="padding: 2rem;">No data available</td></tr>`;
        return;
    }
    
    tbody.innerHTML = data.map((item, index) => rowRenderer(item, index)).join('');
}

/**
 * Sort data array
 * @param {Array} data - Data array
 * @param {string} key - Sort key
 * @param {string} direction - Sort direction (asc/desc)
 * @returns {Array} - Sorted array
 */
function sortData(data, key, direction = 'asc') {
    return [...data].sort((a, b) => {
        let aVal = a[key];
        let bVal = b[key];
        
        // Handle dates
        if (key.toLowerCase().includes('date')) {
            aVal = new Date(aVal).getTime();
            bVal = new Date(bVal).getTime();
        }
        
        // Handle priority
        if (key === 'priority') {
            const order = { urgent: 0, high: 1, medium: 2, low: 3 };
            aVal = order[aVal] ?? 99;
            bVal = order[bVal] ?? 99;
        }
        
        if (aVal < bVal) return direction === 'asc' ? -1 : 1;
        if (aVal > bVal) return direction === 'asc' ? 1 : -1;
        return 0;
    });
}

/**
 * Filter data array
 * @param {Array} data - Data array
 * @param {Object} filters - Filter criteria
 * @returns {Array} - Filtered array
 */
function filterData(data, filters) {
    return data.filter(item => {
        return Object.entries(filters).every(([key, value]) => {
            if (!value) return true;
            return item[key] === value;
        });
    });
}

// ============================================
// EVENT HANDLERS
// Common event handlers
// ============================================

/**
 * Handle form submission with loading state
 * @param {Event} event - Submit event
 * @param {Function} handler - Async handler function
 * @param {string} buttonId - Submit button ID
 */
async function handleFormSubmit(event, handler, buttonId) {
    event.preventDefault();
    
    const button = $(buttonId);
    const originalText = button ? button.textContent : '';
    
    try {
        if (button) {
            button.disabled = true;
            button.textContent = 'Processing...';
        }
        
        await handler(event);
    } catch (error) {
        console.error('Form submission error:', error);
        showToast(error.message || 'An error occurred', 'error');
    } finally {
        if (button) {
            button.disabled = false;
            button.textContent = originalText;
        }
    }
}

/**
 * Initialize modal close handlers
 */
function initModalHandlers() {
    // Close on overlay click
    qsa('.modal-overlay').forEach(overlay => {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) {
                overlay.classList.remove('active');
                document.body.style.overflow = '';
            }
        });
    });
    
    // Close on escape key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeAllModals();
        }
    });
}

// ============================================
// INITIALIZATION
// Initialize common functionality
// ============================================

/**
 * Initialize common functionality on page load
 */
function initCommon() {
    initModalHandlers();
    
    // Add loading class removal after page load
    document.body.classList.add('loaded');
}

// Run initialization when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCommon);
} else {
    initCommon();
}

// ============================================
// EXPORT FOR MODULE USE
// ============================================
// If using ES modules, export functions here
// export { $, qs, qsa, formatDate, showToast, ... };
