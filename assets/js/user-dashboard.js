/**
 * User Dashboard JavaScript
 * 
 * Handles user-specific functionality including file uploads,
 * geolocation, and offline capabilities
 */

/**
 * User Dashboard Controller
 */
window.UserDashboard = {
    currentLocation: null,
    uploadQueue: [],
    isUploading: false,
    
    /**
     * Initialize user dashboard
     */
    init: function() {
        this.initGeolocation();
        this.initFileUpload();
        this.initOfflineSupport();
        this.bindEvents();
        console.log('User Dashboard initialized');
    },
    
    /**
     * Initialize geolocation
     */
    initGeolocation: function() {
        const locationStatus = document.getElementById('locationStatus');
        const locationDetails = document.getElementById('locationDetails');
        
        if (!('geolocation' in navigator)) {
            if (locationStatus) {
                locationStatus.innerHTML = '<span class="text-muted">Geolocation not supported</span>';
            }
            return;
        }
        
        if (locationStatus) {
            locationStatus.innerHTML = '<span class="text-info">Getting location...</span>';
        }
        
        const options = {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 300000 // 5 minutes
        };
        
        navigator.geolocation.getCurrentPosition(
            (position) => {
                this.currentLocation = {
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                    timestamp: new Date().toISOString()
                };
                
                if (locationStatus) {
                    locationStatus.innerHTML = '<span class="text-success">Location captured</span>';
                }
                
                if (locationDetails) {
                    const coordsElement = document.getElementById('coordinates');
                    const accuracyElement = document.getElementById('accuracy');
                    
                    if (coordsElement) {
                        coordsElement.textContent = `${this.currentLocation.latitude.toFixed(6)}, ${this.currentLocation.longitude.toFixed(6)}`;
                    }
                    
                    if (accuracyElement) {
                        accuracyElement.textContent = this.currentLocation.accuracy.toFixed(0);
                    }
                    
                    locationDetails.style.display = 'block';
                }
                
                console.log('Location captured:', this.currentLocation);
            },
            (error) => {
                let errorMessage = 'Location unavailable';
                
                switch (error.code) {
                    case error.PERMISSION_DENIED:
                        errorMessage = 'Location access denied';
                        break;
                    case error.POSITION_UNAVAILABLE:
                        errorMessage = 'Location unavailable';
                        break;
                    case error.TIMEOUT:
                        errorMessage = 'Location timeout';
                        break;
                }
                
                if (locationStatus) {
                    locationStatus.innerHTML = `<span class="text-warning">${errorMessage}</span>`;
                }
                
                console.warn('Geolocation error:', error);
            },
            options
        );
    },
    
    /**
     * Initialize file upload functionality
     */
    initFileUpload: function() {
        const fileInput = document.getElementById('fileInput');
        const uploadForm = document.getElementById('uploadForm');
        
        if (fileInput) {
            fileInput.addEventListener('change', (e) => {
                const file = e.target.files[0];
                if (file) {
                    this.showFilePreview(file);
                }
            });
        }
        
        if (uploadForm) {
            uploadForm.addEventListener('submit', (e) => {
                e.preventDefault();
                this.handleFileUpload();
            });
        }
    },
    
    /**
     * Show file preview
     */
    showFilePreview: function(file) {
        const preview = document.getElementById('filePreview');
        const content = document.getElementById('previewContent');
        const info = document.getElementById('fileInfo');
        
        if (!preview || !content || !info) return;
        
        // Validate file first
        if (!window.LoanTracker.validation.validateFile(file, document.getElementById('fileInput'))) {
            preview.style.display = 'none';
            return;
        }
        
        // Show file info
        info.textContent = `${file.name} (${window.LoanTracker.utils.formatFileSize(file.size)})`;
        
        if (file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = function(e) {
                content.innerHTML = `<img src="${e.target.result}" class="img-thumbnail" style="max-width: 200px; max-height: 200px;" alt="Preview">`;
            };
            reader.readAsDataURL(file);
        } else {
            let iconClass = 'fa-file';
            if (file.type.includes('video')) iconClass = 'fa-video';
            else if (file.type.includes('pdf')) iconClass = 'fa-file-pdf';
            else if (file.type.includes('word')) iconClass = 'fa-file-word';
            
            content.innerHTML = `<i class="fas ${iconClass} fa-4x text-primary"></i>`;
        }
        
        preview.style.display = 'block';
        preview.classList.add('fade-in');
    },
    
    /**
     * Handle file upload
     */
    handleFileUpload: function() {
        const fileInput = document.getElementById('fileInput');
        const uploadBtn = document.getElementById('uploadBtn');
        
        if (!fileInput || !fileInput.files[0]) {
            window.LoanTracker.utils.showToast('Please select a file to upload', 'warning');
            return;
        }
        
        if (this.isUploading) {
            window.LoanTracker.utils.showToast('Upload in progress, please wait', 'info');
            return;
        }
        
        const file = fileInput.files[0];
        
        // Validate file
        if (!window.LoanTracker.validation.validateFile(file, fileInput)) {
            return;
        }
        
        // Check if online
        if (!navigator.onLine) {
            this.storeOfflineUpload(file);
            return;
        }
        
        this.uploadFile(file);
    },
    
    /**
     * Upload file to server
     */
    uploadFile: function(file) {
        this.isUploading = true;
        this.showUploadProgress();
        
        const additionalData = {};
        if (this.currentLocation) {
            additionalData.geo_location = JSON.stringify(this.currentLocation);
        }
        
        window.LoanTracker.api.uploadFile(file, additionalData, this.updateUploadProgress.bind(this))
            .then((response) => {
                this.hideUploadProgress();
                this.isUploading = false;
                
                if (response.success) {
                    window.LoanTracker.utils.showToast('File uploaded successfully!', 'success');
                    this.resetUploadForm();
                    this.refreshUploadHistory();
                } else {
                    window.LoanTracker.utils.showToast(response.message || 'Upload failed', 'danger');
                }
            })
            .catch((error) => {
                this.hideUploadProgress();
                this.isUploading = false;
                console.error('Upload error:', error);
                window.LoanTracker.utils.showToast('Upload failed: ' + error.message, 'danger');
            });
    },
    
    /**
     * Store upload for offline processing
     */
    storeOfflineUpload: function(file) {
        if (!('indexedDB' in window)) {
            window.LoanTracker.utils.showToast('Offline uploads not supported in this browser', 'warning');
            return;
        }
        
        const uploadData = {
            file: file,
            location: this.currentLocation,
            timestamp: new Date().toISOString(),
            id: 'upload_' + Date.now()
        };
        
        // Store in IndexedDB via offline manager
        if (window.OfflineManager) {
            window.OfflineManager.storeUpload(uploadData)
                .then(() => {
                    window.LoanTracker.utils.showToast('File queued for upload when online', 'info');
                    this.resetUploadForm();
                })
                .catch((error) => {
                    console.error('Failed to store offline upload:', error);
                    window.LoanTracker.utils.showToast('Failed to queue file for offline upload', 'danger');
                });
        } else {
            // Fallback to localStorage for small files
            this.storeInLocalStorage(uploadData);
        }
    },
    
    /**
     * Fallback storage in localStorage
     */
    storeInLocalStorage: function(uploadData) {
        try {
            // Convert file to base64 for storage (only for small files)
            if (uploadData.file.size > 1024 * 1024) { // 1MB limit for localStorage
                window.LoanTracker.utils.showToast('File too large for offline storage', 'warning');
                return;
            }
            
            const reader = new FileReader();
            reader.onload = function(e) {
                const storedData = {
                    ...uploadData,
                    fileData: e.target.result,
                    fileName: uploadData.file.name,
                    fileType: uploadData.file.type,
                    fileSize: uploadData.file.size
                };
                delete storedData.file;
                
                let offlineUploads = JSON.parse(localStorage.getItem('offlineUploads') || '[]');
                offlineUploads.push(storedData);
                localStorage.setItem('offlineUploads', JSON.stringify(offlineUploads));
                
                window.LoanTracker.utils.showToast('File queued for upload when online', 'info');
            };
            reader.readAsDataURL(uploadData.file);
            this.resetUploadForm();
        } catch (error) {
            console.error('localStorage storage failed:', error);
            window.LoanTracker.utils.showToast('Failed to store file for offline upload', 'danger');
        }
    },
    
    /**
     * Show upload progress
     */
    showUploadProgress: function() {
        const progressContainer = document.getElementById('uploadProgress');
        const uploadBtn = document.getElementById('uploadBtn');
        
        if (progressContainer) {
            progressContainer.style.display = 'block';
        }
        
        if (uploadBtn) {
            window.LoanTracker.utils.showLoading(uploadBtn, 'Uploading...');
        }
    },
    
    /**
     * Update upload progress
     */
    updateUploadProgress: function(percentComplete) {
        const progressBar = document.querySelector('#uploadProgress .progress-bar');
        const progressText = document.getElementById('progressText');
        
        if (progressBar) {
            progressBar.style.width = percentComplete + '%';
            progressBar.setAttribute('aria-valuenow', percentComplete);
        }
        
        if (progressText) {
            progressText.textContent = `Uploading... ${Math.round(percentComplete)}%`;
        }
    },
    
    /**
     * Hide upload progress
     */
    hideUploadProgress: function() {
        const progressContainer = document.getElementById('uploadProgress');
        const uploadBtn = document.getElementById('uploadBtn');
        
        if (progressContainer) {
            progressContainer.style.display = 'none';
        }
        
        if (uploadBtn) {
            window.LoanTracker.utils.hideLoading(uploadBtn);
        }
    },
    
    /**
     * Reset upload form
     */
    resetUploadForm: function() {
        const uploadForm = document.getElementById('uploadForm');
        const filePreview = document.getElementById('filePreview');
        
        if (uploadForm) {
            uploadForm.reset();
        }
        
        if (filePreview) {
            filePreview.style.display = 'none';
        }
        
        // Clear validation classes
        const fileInput = document.getElementById('fileInput');
        if (fileInput) {
            fileInput.classList.remove('is-valid', 'is-invalid');
        }
    },
    
    /**
     * Refresh upload history
     */
    refreshUploadHistory: function() {
        // In a real application, you would make an AJAX call here
        // For now, just reload the page after a short delay
        setTimeout(() => {
            window.location.reload();
        }, 2000);
    },
    
    /**
     * Initialize offline support
     */
    initOfflineSupport: function() {
        // Listen for online/offline events
        window.addEventListener('online', this.handleOnline.bind(this));
        window.addEventListener('offline', this.handleOffline.bind(this));
        
        // Update UI based on current status
        this.updateOnlineStatus();
    },
    
    /**
     * Handle coming online
     */
    handleOnline: function() {
        this.updateOnlineStatus();
        
        // Try to sync offline uploads
        this.syncOfflineUploads();
    },
    
    /**
     * Handle going offline
     */
    handleOffline: function() {
        this.updateOnlineStatus();
    },
    
    /**
     * Update online status indicator
     */
    updateOnlineStatus: function() {
        const statusText = document.getElementById('statusText');
        const onlineStatus = document.getElementById('onlineStatus');
        
        if (navigator.onLine) {
            if (statusText) {
                statusText.innerHTML = '<i class="fas fa-wifi me-2"></i>Online - Ready to upload';
            }
            if (onlineStatus) {
                onlineStatus.className = 'alert alert-success';
            }
        } else {
            if (statusText) {
                statusText.innerHTML = '<i class="fas fa-wifi-slash me-2"></i>Offline - Files will be queued';
            }
            if (onlineStatus) {
                onlineStatus.className = 'alert alert-warning';
            }
        }
    },
    
    /**
     * Sync offline uploads when back online
     */
    syncOfflineUploads: function() {
        // Check IndexedDB first
        if (window.OfflineManager) {
            window.OfflineManager.syncUploads();
        }
        
        // Check localStorage
        this.syncLocalStorageUploads();
    },
    
    /**
     * Sync uploads from localStorage
     */
    syncLocalStorageUploads: function() {
        const offlineUploads = JSON.parse(localStorage.getItem('offlineUploads') || '[]');
        
        if (offlineUploads.length === 0) {
            return;
        }
        
        console.log(`Found ${offlineUploads.length} offline uploads to sync`);
        
        offlineUploads.forEach((uploadData, index) => {
            // Convert base64 back to File object
            fetch(uploadData.fileData)
                .then(res => res.blob())
                .then(blob => {
                    const file = new File([blob], uploadData.fileName, { type: uploadData.fileType });
                    
                    const additionalData = {};
                    if (uploadData.location) {
                        additionalData.geo_location = JSON.stringify(uploadData.location);
                    }
                    
                    return window.LoanTracker.api.uploadFile(file, additionalData);
                })
                .then(response => {
                    if (response.success) {
                        // Remove from offline storage
                        const remainingUploads = offlineUploads.filter((_, i) => i !== index);
                        localStorage.setItem('offlineUploads', JSON.stringify(remainingUploads));
                        
                        window.LoanTracker.utils.showToast(`Offline upload "${uploadData.fileName}" synced successfully`, 'success');
                    }
                })
                .catch(error => {
                    console.error('Failed to sync offline upload:', error);
                });
        });
    },
    
    /**
     * Bind event handlers
     */
    bindEvents: function() {
        // Refresh location button
        const refreshLocationBtn = document.getElementById('refreshLocation');
        if (refreshLocationBtn) {
            refreshLocationBtn.addEventListener('click', () => {
                this.initGeolocation();
            });
        }
        
        // File drag and drop
        const uploadForm = document.getElementById('uploadForm');
        if (uploadForm) {
            this.initDragAndDrop(uploadForm);
        }
    },
    
    /**
     * Initialize drag and drop functionality
     */
    initDragAndDrop: function(element) {
        element.addEventListener('dragover', (e) => {
            e.preventDefault();
            element.classList.add('drag-over');
        });
        
        element.addEventListener('dragleave', (e) => {
            e.preventDefault();
            element.classList.remove('drag-over');
        });
        
        element.addEventListener('drop', (e) => {
            e.preventDefault();
            element.classList.remove('drag-over');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                const fileInput = document.getElementById('fileInput');
                if (fileInput) {
                    fileInput.files = files;
                    this.showFilePreview(files[0]);
                }
            }
        });
    }
};

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    // Only initialize if we're on the user dashboard
    if (document.getElementById('uploadForm')) {
        window.UserDashboard.init();
    }
});

// Global functions for inline event handlers
window.showAIResult = function(result) {
    const modal = document.getElementById('aiResultModal');
    const content = document.getElementById('aiResultContent');
    
    if (content) {
        content.innerHTML = `<pre class="bg-light p-3 rounded" style="max-height: 400px; overflow-y: auto; white-space: pre-wrap;">${window.LoanTracker.utils.sanitizeHtml(result)}</pre>`;
    }
    
    if (modal) {
        const bsModal = new bootstrap.Modal(modal);
        bsModal.show();
    }
};

window.showLocation = function(locationJson) {
    try {
        const location = JSON.parse(locationJson);
        const modal = document.getElementById('locationModal');
        const content = document.getElementById('locationContent');
        
        if (content) {
            content.innerHTML = `
                <div class="row mb-2">
                    <div class="col-4 fw-bold">Latitude:</div>
                    <div class="col-8">${location.latitude}</div>
                </div>
                <div class="row mb-2">
                    <div class="col-4 fw-bold">Longitude:</div>
                    <div class="col-8">${location.longitude}</div>
                </div>
                <div class="row mb-2">
                    <div class="col-4 fw-bold">Accuracy:</div>
                    <div class="col-8">${location.accuracy} meters</div>
                </div>
                <div class="row mb-3">
                    <div class="col-4 fw-bold">Timestamp:</div>
                    <div class="col-8">${new Date(location.timestamp).toLocaleString()}</div>
                </div>
                <a href="https://www.google.com/maps?q=${location.latitude},${location.longitude}" 
                   target="_blank" class="btn btn-primary w-100">
                    <i class="fas fa-map me-2"></i>View on Google Maps
                </a>
            `;
        }
        
        if (modal) {
            const bsModal = new bootstrap.Modal(modal);
            bsModal.show();
        }
    } catch (error) {
        console.error('Error parsing location data:', error);
        window.LoanTracker.utils.showToast('Error displaying location data', 'danger');
    }
};

window.viewFile = function(filePath) {
    window.open(filePath, '_blank');
};

window.refreshHistory = function() {
    window.location.reload();
};