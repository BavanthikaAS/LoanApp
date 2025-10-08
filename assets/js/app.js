/**
 * Main Application JavaScript
 * 
 * Core functionality for the Loan Tracking Application
 * Includes common utilities, form validation, and UI interactions
 */

// Global app configuration
window.LoanTracker = {
    config: {
        maxFileSize: 10 * 1024 * 1024, // 10MB
        allowedFileTypes: [
            'image/jpeg', 'image/png', 'image/gif', 'image/webp',
            'video/mp4', 'video/webm', 'video/ogg',
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ],
        apiEndpoints: {
            upload: 'upload.php',
            aiValidate: 'ai_validate.php',
            otpRequest: 'otp_request.php',
            otpVerify: 'otp_verify.php'
        }
    },
    utils: {},
    ui: {},
    offline: {},
    validation: {}
};

/**
 * Utility Functions
 */
window.LoanTracker.utils = {
    
    /**
     * Format file size to human readable format
     */
    formatFileSize: function(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    },

    /**
     * Format date to readable format
     */
    formatDate: function(dateString, includeTime = true) {
        const date = new Date(dateString);
        const options = {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        };
        
        if (includeTime) {
            options.hour = '2-digit';
            options.minute = '2-digit';
        }
        
        return date.toLocaleDateString('en-US', options);
    },

    /**
     * Sanitize HTML to prevent XSS
     */
    sanitizeHtml: function(str) {
        const temp = document.createElement('div');
        temp.textContent = str;
        return temp.innerHTML;
    },

    /**
     * Show toast notification
     */
    showToast: function(message, type = 'info', duration = 5000) {
        // Create toast container if it doesn't exist
        let container = document.querySelector('.toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = '9999';
            document.body.appendChild(container);
        }

        // Create toast element
        const toastId = 'toast-' + Date.now();
        const toastHtml = `
            <div id="${toastId}" class="toast align-items-center text-bg-${type} border-0" role="alert">
                <div class="d-flex">
                    <div class="toast-body">
                        ${this.sanitizeHtml(message)}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        `;
        
        container.insertAdjacentHTML('beforeend', toastHtml);
        
        // Initialize and show toast
        const toastElement = document.getElementById(toastId);
        const toast = new bootstrap.Toast(toastElement, { delay: duration });
        toast.show();
        
        // Remove toast element after it's hidden
        toastElement.addEventListener('hidden.bs.toast', function() {
            this.remove();
        });
    },

    /**
     * Show loading spinner on element
     */
    showLoading: function(element, text = 'Loading...') {
        const originalContent = element.innerHTML;
        element.innerHTML = `
            <span class="spinner-border spinner-border-sm me-2" role="status"></span>
            ${text}
        `;
        element.disabled = true;
        element.dataset.originalContent = originalContent;
    },

    /**
     * Hide loading spinner and restore original content
     */
    hideLoading: function(element) {
        if (element.dataset.originalContent) {
            element.innerHTML = element.dataset.originalContent;
            delete element.dataset.originalContent;
        }
        element.disabled = false;
    },

    /**
     * Copy text to clipboard
     */
    copyToClipboard: function(text) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(() => {
                this.showToast('Copied to clipboard', 'success', 2000);
            }).catch(() => {
                this.fallbackCopyToClipboard(text);
            });
        } else {
            this.fallbackCopyToClipboard(text);
        }
    },

    /**
     * Fallback clipboard copy for older browsers
     */
    fallbackCopyToClipboard: function(text) {
        const textArea = document.createElement('textarea');
        textArea.value = text;
        textArea.style.position = 'fixed';
        textArea.style.left = '-999999px';
        textArea.style.top = '-999999px';
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        
        try {
            document.execCommand('copy');
            this.showToast('Copied to clipboard', 'success', 2000);
        } catch (err) {
            this.showToast('Failed to copy to clipboard', 'danger');
        }
        
        document.body.removeChild(textArea);
    }
};

/**
 * UI Interaction Functions
 */
window.LoanTracker.ui = {
    
    /**
     * Initialize common UI components
     */
    init: function() {
        this.initTooltips();
        this.initConfirmDialogs();
        this.initFormValidation();
        this.initFileInputs();
        this.handleNetworkStatus();
    },

    /**
     * Initialize Bootstrap tooltips
     */
    initTooltips: function() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function(tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    },

    /**
     * Initialize confirmation dialogs
     */
    initConfirmDialogs: function() {
        document.addEventListener('click', function(e) {
            if (e.target.hasAttribute('data-confirm')) {
                const message = e.target.getAttribute('data-confirm');
                if (!confirm(message)) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            }
        });
    },

    /**
     * Initialize form validation
     */
    initFormValidation: function() {
        // Add Bootstrap validation classes
        const forms = document.querySelectorAll('.needs-validation');
        Array.from(forms).forEach(form => {
            form.addEventListener('submit', function(event) {
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            });
        });

        // Real-time validation for specific fields
        this.initMobileValidation();
        this.initEmailValidation();
        this.initPasswordValidation();
    },

    /**
     * Mobile number validation
     */
    initMobileValidation: function() {
        const mobileInputs = document.querySelectorAll('input[type="tel"], input[name*="mobile"]');
        mobileInputs.forEach(input => {
            input.addEventListener('input', function() {
                // Remove non-digit characters
                this.value = this.value.replace(/[^0-9]/g, '');
                
                // Limit to 10 digits for mobile
                if (this.value.length > 10) {
                    this.value = this.value.slice(0, 10);
                }
                
                // Add validation feedback
                const isValid = this.value.length === 10;
                this.setCustomValidity(isValid ? '' : 'Please enter a valid 10-digit mobile number');
                
                // Update UI
                this.classList.toggle('is-valid', isValid);
                this.classList.toggle('is-invalid', !isValid && this.value.length > 0);
            });
        });
    },

    /**
     * Email validation
     */
    initEmailValidation: function() {
        const emailInputs = document.querySelectorAll('input[type="email"]');
        emailInputs.forEach(input => {
            input.addEventListener('blur', function() {
                const isValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.value);
                this.setCustomValidity(isValid ? '' : 'Please enter a valid email address');
                
                this.classList.toggle('is-valid', isValid);
                this.classList.toggle('is-invalid', !isValid && this.value.length > 0);
            });
        });
    },

    /**
     * Password validation
     */
    initPasswordValidation: function() {
        const passwordInputs = document.querySelectorAll('input[type="password"]');
        passwordInputs.forEach(input => {
            if (input.name === 'password') {
                input.addEventListener('input', function() {
                    const isValid = this.value.length >= 6;
                    this.setCustomValidity(isValid ? '' : 'Password must be at least 6 characters');
                    
                    this.classList.toggle('is-valid', isValid);
                    this.classList.toggle('is-invalid', !isValid && this.value.length > 0);
                    
                    // Check confirm password if exists
                    const confirmInput = document.querySelector('input[name="confirm_password"]');
                    if (confirmInput) {
                        this.validatePasswordConfirm(confirmInput, this.value);
                    }
                });
            }
            
            if (input.name === 'confirm_password') {
                input.addEventListener('input', function() {
                    const passwordInput = document.querySelector('input[name="password"]');
                    if (passwordInput) {
                        window.LoanTracker.ui.validatePasswordConfirm(this, passwordInput.value);
                    }
                });
            }
        });
    },

    /**
     * Validate password confirmation
     */
    validatePasswordConfirm: function(confirmInput, originalPassword) {
        const isValid = confirmInput.value === originalPassword && confirmInput.value.length > 0;
        confirmInput.setCustomValidity(isValid ? '' : 'Passwords do not match');
        
        confirmInput.classList.toggle('is-valid', isValid);
        confirmInput.classList.toggle('is-invalid', !isValid && confirmInput.value.length > 0);
    },

    /**
     * Initialize file input handling
     */
    initFileInputs: function() {
        const fileInputs = document.querySelectorAll('input[type="file"]');
        fileInputs.forEach(input => {
            input.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    window.LoanTracker.validation.validateFile(file, input);
                }
            });
        });
    },

    /**
     * Handle network status changes
     */
    handleNetworkStatus: function() {
        window.addEventListener('online', function() {
            window.LoanTracker.utils.showToast('Connection restored', 'success', 3000);
            document.body.classList.remove('offline');
            // Trigger offline sync if available
            if (window.LoanTracker.offline.syncOfflineUploads) {
                window.LoanTracker.offline.syncOfflineUploads();
            }
        });

        window.addEventListener('offline', function() {
            window.LoanTracker.utils.showToast('Connection lost - Working offline', 'warning', 5000);
            document.body.classList.add('offline');
        });

        // Initial status
        if (!navigator.onLine) {
            document.body.classList.add('offline');
        }
    }
};

/**
 * File Validation Functions
 */
window.LoanTracker.validation = {
    
    /**
     * Validate uploaded file
     */
    validateFile: function(file, input) {
        const errors = [];
        
        // Check file size
        if (file.size > window.LoanTracker.config.maxFileSize) {
            errors.push(`File size must be less than ${window.LoanTracker.utils.formatFileSize(window.LoanTracker.config.maxFileSize)}`);
        }
        
        // Check file type
        if (!window.LoanTracker.config.allowedFileTypes.includes(file.type)) {
            errors.push('File type not supported');
        }
        
        // Update input validation state
        if (errors.length > 0) {
            input.setCustomValidity(errors.join(', '));
            input.classList.add('is-invalid');
            input.classList.remove('is-valid');
            
            // Show error message
            window.LoanTracker.utils.showToast(errors.join(', '), 'danger');
        } else {
            input.setCustomValidity('');
            input.classList.remove('is-invalid');
            input.classList.add('is-valid');
        }
        
        return errors.length === 0;
    },

    /**
     * Validate form data
     */
    validateForm: function(formData) {
        const errors = [];
        
        // Add custom validation rules here
        
        return errors;
    }
};

/**
 * API Helper Functions
 */
window.LoanTracker.api = {
    
    /**
     * Make API request with proper error handling
     */
    request: function(url, options = {}) {
        const defaultOptions = {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        };
        
        const finalOptions = { ...defaultOptions, ...options };
        
        return fetch(url, finalOptions)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .catch(error => {
                console.error('API request failed:', error);
                throw error;
            });
    },

    /**
     * Upload file with progress tracking
     */
    uploadFile: function(file, additionalData = {}, onProgress = null) {
        return new Promise((resolve, reject) => {
            const formData = new FormData();
            formData.append('file', file);
            
            // Add additional data
            Object.keys(additionalData).forEach(key => {
                formData.append(key, additionalData[key]);
            });
            
            const xhr = new XMLHttpRequest();
            
            // Track upload progress
            if (onProgress) {
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        const percentComplete = (e.loaded / e.total) * 100;
                        onProgress(percentComplete);
                    }
                });
            }
            
            xhr.onload = function() {
                if (xhr.status === 200) {
                    try {
                        const response = JSON.parse(xhr.responseText);
                        resolve(response);
                    } catch (e) {
                        reject(new Error('Invalid response format'));
                    }
                } else {
                    reject(new Error(`Upload failed with status: ${xhr.status}`));
                }
            };
            
            xhr.onerror = function() {
                reject(new Error('Upload failed'));
            };
            
            xhr.open('POST', window.LoanTracker.config.apiEndpoints.upload);
            xhr.send(formData);
        });
    }
};

/**
 * Initialize application when DOM is loaded
 */
document.addEventListener('DOMContentLoaded', function() {
    // Initialize UI components
    window.LoanTracker.ui.init();
    
    // Register service worker for PWA functionality
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('service-worker.js')
            .then(function(registration) {
                console.log('ServiceWorker registered successfully:', registration.scope);
            })
            .catch(function(err) {
                console.log('ServiceWorker registration failed:', err);
            });
    }
    
    // Initialize geolocation if supported
    if ('geolocation' in navigator) {
        window.LoanTracker.currentLocation = null;
    }
    
    console.log('Loan Tracker App initialized successfully');
});

/**
 * Global error handler
 */
window.addEventListener('error', function(event) {
    console.error('Global error:', event.error);
    
    // Don't show error toasts for script loading errors or minor issues
    if (!event.filename || event.filename.includes('extension')) {
        return;
    }
    
    window.LoanTracker.utils.showToast(
        'An unexpected error occurred. Please refresh the page.', 
        'danger', 
        10000
    );
});

/**
 * Handle unhandled promise rejections
 */
window.addEventListener('unhandledrejection', function(event) {
    console.error('Unhandled promise rejection:', event.reason);
    
    window.LoanTracker.utils.showToast(
        'An error occurred while processing your request.', 
        'danger', 
        5000
    );
});

// Export for use in other scripts
if (typeof module !== 'undefined' && module.exports) {
    module.exports = window.LoanTracker;
}