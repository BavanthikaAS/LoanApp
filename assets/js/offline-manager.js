/**
 * Offline Manager
 * 
 * Handles offline functionality using IndexedDB for storage
 * and synchronization when connection is restored
 */

window.OfflineManager = {
    dbName: 'LoanTrackerDB',
    dbVersion: 1,
    db: null,
    
    /**
     * Initialize IndexedDB
     */
    init: function() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(this.dbName, this.dbVersion);
            
            request.onerror = () => {
                console.error('IndexedDB failed to open:', request.error);
                reject(request.error);
            };
            
            request.onsuccess = () => {
                this.db = request.result;
                console.log('IndexedDB opened successfully');
                resolve(this.db);
            };
            
            request.onupgradeneeded = (event) => {
                const db = event.target.result;
                console.log('Upgrading IndexedDB...');
                
                // Create uploads store
                if (!db.objectStoreNames.contains('uploads')) {
                    const uploadsStore = db.createObjectStore('uploads', { keyPath: 'id' });
                    uploadsStore.createIndex('timestamp', 'timestamp', { unique: false });
                    uploadsStore.createIndex('synced', 'synced', { unique: false });
                }
                
                // Create cache store for API responses
                if (!db.objectStoreNames.contains('apiCache')) {
                    const apiCacheStore = db.createObjectStore('apiCache', { keyPath: 'url' });
                    apiCacheStore.createIndex('timestamp', 'timestamp', { unique: false });
                }
                
                console.log('IndexedDB upgrade complete');
            };
        });
    },
    
    /**
     * Store upload data for offline processing
     */
    storeUpload: function(uploadData) {
        return new Promise((resolve, reject) => {
            if (!this.db) {
                this.init().then(() => this.storeUpload(uploadData)).then(resolve).catch(reject);
                return;
            }
            
            // Convert File to ArrayBuffer for storage
            const reader = new FileReader();
            reader.onload = () => {
                const transaction = this.db.transaction(['uploads'], 'readwrite');
                const store = transaction.objectStore('uploads');
                
                const storeData = {
                    id: uploadData.id || 'upload_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9),
                    fileName: uploadData.file.name,
                    fileType: uploadData.file.type,
                    fileSize: uploadData.file.size,
                    fileData: reader.result, // ArrayBuffer
                    location: uploadData.location,
                    timestamp: uploadData.timestamp || new Date().toISOString(),
                    synced: false,
                    attempts: 0,
                    lastAttempt: null
                };
                
                const request = store.add(storeData);
                
                request.onsuccess = () => {
                    console.log('Upload stored offline:', storeData.id);
                    resolve(storeData.id);
                };
                
                request.onerror = () => {
                    console.error('Failed to store upload:', request.error);
                    reject(request.error);
                };
            };
            
            reader.onerror = () => {
                reject(new Error('Failed to read file for storage'));
            };
            
            reader.readAsArrayBuffer(uploadData.file);
        });
    },
    
    /**
     * Get all pending uploads
     */
    getPendingUploads: function() {
        return new Promise((resolve, reject) => {
            if (!this.db) {
                reject(new Error('Database not initialized'));
                return;
            }
            
            const transaction = this.db.transaction(['uploads'], 'readonly');
            const store = transaction.objectStore('uploads');
            const index = store.index('synced');
            const request = index.getAll(false); // Get unsynced uploads
            
            request.onsuccess = () => {
                resolve(request.result);
            };
            
            request.onerror = () => {
                reject(request.error);
            };
        });
    },
    
    /**
     * Sync all pending uploads
     */
    syncUploads: function() {
        if (!navigator.onLine) {
            console.log('Cannot sync uploads - offline');
            return Promise.resolve();
        }
        
        return this.getPendingUploads()
            .then(uploads => {
                if (uploads.length === 0) {
                    console.log('No pending uploads to sync');
                    return Promise.resolve();
                }
                
                console.log(`Found ${uploads.length} uploads to sync`);
                
                // Sync uploads one by one to avoid overwhelming the server
                return this.syncUploadsSequentially(uploads);
            })
            .catch(error => {
                console.error('Failed to sync uploads:', error);
            });
    },
    
    /**
     * Sync uploads one by one
     */
    syncUploadsSequentially: function(uploads) {
        if (uploads.length === 0) {
            return Promise.resolve();
        }
        
        const upload = uploads[0];
        const remainingUploads = uploads.slice(1);
        
        return this.syncSingleUpload(upload)
            .then(() => {
                // Continue with remaining uploads
                return this.syncUploadsSequentially(remainingUploads);
            })
            .catch(error => {
                console.error('Failed to sync upload:', upload.id, error);
                // Update attempt count and continue with other uploads
                return this.updateUploadAttempt(upload.id)
                    .then(() => this.syncUploadsSequentially(remainingUploads));
            });
    },
    
    /**
     * Sync a single upload
     */
    syncSingleUpload: function(uploadData) {
        return new Promise((resolve, reject) => {
            // Convert ArrayBuffer back to File
            const file = new File([uploadData.fileData], uploadData.fileName, {
                type: uploadData.fileType,
                lastModified: new Date(uploadData.timestamp).getTime()
            });
            
            const additionalData = {};
            if (uploadData.location) {
                additionalData.geo_location = JSON.stringify(uploadData.location);
            }
            
            // Use the global API function
            window.LoanTracker.api.uploadFile(file, additionalData)
                .then(response => {
                    if (response.success) {
                        // Mark as synced
                        return this.markUploadAsSynced(uploadData.id);
                    } else {
                        throw new Error(response.message || 'Upload failed');
                    }
                })
                .then(() => {
                    if (window.LoanTracker && window.LoanTracker.utils) {
                        window.LoanTracker.utils.showToast(
                            `Synced offline upload: ${uploadData.fileName}`,
                            'success',
                            3000
                        );
                    }
                    resolve();
                })
                .catch(error => {
                    console.error('Sync failed for:', uploadData.fileName, error);
                    reject(error);
                });
        });
    },
    
    /**
     * Mark upload as synced
     */
    markUploadAsSynced: function(uploadId) {
        return new Promise((resolve, reject) => {
            const transaction = this.db.transaction(['uploads'], 'readwrite');
            const store = transaction.objectStore('uploads');
            
            const getRequest = store.get(uploadId);
            
            getRequest.onsuccess = () => {
                const uploadData = getRequest.result;
                if (uploadData) {
                    uploadData.synced = true;
                    uploadData.syncedAt = new Date().toISOString();
                    
                    const putRequest = store.put(uploadData);
                    
                    putRequest.onsuccess = () => {
                        console.log('Upload marked as synced:', uploadId);
                        resolve();
                    };
                    
                    putRequest.onerror = () => {
                        reject(putRequest.error);
                    };
                } else {
                    reject(new Error('Upload not found: ' + uploadId));
                }
            };
            
            getRequest.onerror = () => {
                reject(getRequest.error);
            };
        });
    },
    
    /**
     * Update upload attempt count
     */
    updateUploadAttempt: function(uploadId) {
        return new Promise((resolve, reject) => {
            const transaction = this.db.transaction(['uploads'], 'readwrite');
            const store = transaction.objectStore('uploads');
            
            const getRequest = store.get(uploadId);
            
            getRequest.onsuccess = () => {
                const uploadData = getRequest.result;
                if (uploadData) {
                    uploadData.attempts = (uploadData.attempts || 0) + 1;
                    uploadData.lastAttempt = new Date().toISOString();
                    
                    // Remove uploads that have failed too many times
                    if (uploadData.attempts >= 5) {
                        const deleteRequest = store.delete(uploadId);
                        deleteRequest.onsuccess = () => {
                            console.log('Removed failed upload after 5 attempts:', uploadId);
                            if (window.LoanTracker && window.LoanTracker.utils) {
                                window.LoanTracker.utils.showToast(
                                    `Failed to sync: ${uploadData.fileName}`,
                                    'danger',
                                    5000
                                );
                            }
                            resolve();
                        };
                        deleteRequest.onerror = () => reject(deleteRequest.error);
                    } else {
                        const putRequest = store.put(uploadData);
                        putRequest.onsuccess = () => resolve();
                        putRequest.onerror = () => reject(putRequest.error);
                    }
                } else {
                    resolve(); // Upload doesn't exist, nothing to update
                }
            };
            
            getRequest.onerror = () => {
                reject(getRequest.error);
            };
        });
    },
    
    /**
     * Get offline storage stats
     */
    getStorageStats: function() {
        return new Promise((resolve, reject) => {
            if (!this.db) {
                reject(new Error('Database not initialized'));
                return;
            }
            
            const transaction = this.db.transaction(['uploads'], 'readonly');
            const store = transaction.objectStore('uploads');
            
            const allRequest = store.getAll();
            
            allRequest.onsuccess = () => {
                const uploads = allRequest.result;
                const stats = {
                    total: uploads.length,
                    pending: uploads.filter(u => !u.synced).length,
                    synced: uploads.filter(u => u.synced).length,
                    failed: uploads.filter(u => u.attempts >= 5).length,
                    totalSize: uploads.reduce((sum, u) => sum + (u.fileSize || 0), 0)
                };
                
                resolve(stats);
            };
            
            allRequest.onerror = () => {
                reject(allRequest.error);
            };
        });
    },
    
    /**
     * Clear old synced uploads
     */
    cleanupOldUploads: function(olderThanDays = 7) {
        return new Promise((resolve, reject) => {
            if (!this.db) {
                reject(new Error('Database not initialized'));
                return;
            }
            
            const cutoffDate = new Date();
            cutoffDate.setDate(cutoffDate.getDate() - olderThanDays);
            
            const transaction = this.db.transaction(['uploads'], 'readwrite');
            const store = transaction.objectStore('uploads');
            
            const request = store.getAll();
            
            request.onsuccess = () => {
                const uploads = request.result;
                const toDelete = uploads.filter(upload => {
                    return upload.synced && new Date(upload.syncedAt) < cutoffDate;
                });
                
                if (toDelete.length === 0) {
                    resolve(0);
                    return;
                }
                
                // Delete old uploads
                let deleted = 0;
                toDelete.forEach(upload => {
                    const deleteRequest = store.delete(upload.id);
                    deleteRequest.onsuccess = () => {
                        deleted++;
                        if (deleted === toDelete.length) {
                            console.log(`Cleaned up ${deleted} old uploads`);
                            resolve(deleted);
                        }
                    };
                });
            };
            
            request.onerror = () => {
                reject(request.error);
            };
        });
    },
    
    /**
     * Cache API response
     */
    cacheApiResponse: function(url, data, ttl = 3600000) { // 1 hour default TTL
        return new Promise((resolve, reject) => {
            if (!this.db) {
                resolve(); // Don't fail if DB is not available
                return;
            }
            
            const transaction = this.db.transaction(['apiCache'], 'readwrite');
            const store = transaction.objectStore('apiCache');
            
            const cacheData = {
                url: url,
                data: data,
                timestamp: Date.now(),
                ttl: ttl
            };
            
            const request = store.put(cacheData);
            
            request.onsuccess = () => {
                resolve();
            };
            
            request.onerror = () => {
                console.warn('Failed to cache API response:', request.error);
                resolve(); // Don't fail the main operation
            };
        });
    },
    
    /**
     * Get cached API response
     */
    getCachedApiResponse: function(url) {
        return new Promise((resolve, reject) => {
            if (!this.db) {
                resolve(null);
                return;
            }
            
            const transaction = this.db.transaction(['apiCache'], 'readonly');
            const store = transaction.objectStore('apiCache');
            const request = store.get(url);
            
            request.onsuccess = () => {
                const cached = request.result;
                
                if (!cached) {
                    resolve(null);
                    return;
                }
                
                // Check if cache is still valid
                const now = Date.now();
                if (now - cached.timestamp > cached.ttl) {
                    // Cache expired, remove it
                    this.clearCachedResponse(url);
                    resolve(null);
                    return;
                }
                
                resolve(cached.data);
            };
            
            request.onerror = () => {
                resolve(null);
            };
        });
    },
    
    /**
     * Clear cached response
     */
    clearCachedResponse: function(url) {
        if (!this.db) return;
        
        const transaction = this.db.transaction(['apiCache'], 'readwrite');
        const store = transaction.objectStore('apiCache');
        store.delete(url);
    }
};

/**
 * Background sync manager
 */
window.BackgroundSyncManager = {
    
    /**
     * Register for background sync (if supported)
     */
    register: function() {
        if ('serviceWorker' in navigator && 'sync' in window.ServiceWorkerRegistration.prototype) {
            navigator.serviceWorker.ready.then(function(registration) {
                return registration.sync.register('upload-sync');
            }).then(function() {
                console.log('Background sync registered');
            }).catch(function(error) {
                console.log('Background sync registration failed:', error);
            });
        }
    },
    
    /**
     * Handle sync event (called by service worker)
     */
    handleSync: function() {
        console.log('Handling background sync');
        return window.OfflineManager.syncUploads();
    }
};

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    // Initialize IndexedDB
    window.OfflineManager.init()
        .then(() => {
            console.log('Offline Manager initialized');
            
            // Register for background sync
            window.BackgroundSyncManager.register();
            
            // Clean up old uploads periodically
            window.OfflineManager.cleanupOldUploads();
            
            // Sync pending uploads if online
            if (navigator.onLine) {
                setTimeout(() => {
                    window.OfflineManager.syncUploads();
                }, 2000); // Wait 2 seconds after page load
            }
        })
        .catch(error => {
            console.error('Failed to initialize Offline Manager:', error);
        });
    
    // Sync when coming back online
    window.addEventListener('online', function() {
        console.log('Connection restored, syncing uploads...');
        window.OfflineManager.syncUploads();
    });
    
    // Periodic sync when online (every 5 minutes)
    setInterval(() => {
        if (navigator.onLine) {
            window.OfflineManager.syncUploads();
        }
    }, 5 * 60 * 1000);
});

// Export for service worker
if (typeof self !== 'undefined') {
    self.OfflineManager = window.OfflineManager;
    self.BackgroundSyncManager = window.BackgroundSyncManager;
}