/**
 * Service Worker for Loan Tracker PWA
 * 
 * Provides offline functionality, caching, and background sync
 * This enables the app to work offline and sync data when connectivity is restored
 */

const CACHE_NAME = 'loan-tracker-v1';
const DATA_CACHE_NAME = 'loan-tracker-data-v1';

// Files to cache for offline functionality
const FILES_TO_CACHE = [
    '/',
    '/index.php',
    '/user_dashboard.php',
    '/admin_dashboard.php',
    '/superadmin_dashboard.php',
    '/otp_verify.php',
    '/assets/css/style.css',
    '/assets/js/app.js',
    '/assets/js/user-dashboard.js',
    '/assets/js/offline-manager.js',
    'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css',
    'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'
];

// API endpoints that can be cached
const API_CACHE_PATTERNS = [
    /\/api\/.*/,
    /\/upload\.php/,
    /\/ai_validate\.php/
];

/**
 * Install Event
 * Cache static assets when service worker is installed
 */
self.addEventListener('install', function(event) {
    console.log('[ServiceWorker] Installing...');
    
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(function(cache) {
                console.log('[ServiceWorker] Caching static assets');
                // Filter out any potentially problematic URLs
                const validUrls = FILES_TO_CACHE.filter(url => {
                    try {
                        new URL(url, location.origin);
                        return true;
                    } catch (e) {
                        console.warn('[ServiceWorker] Skipping invalid URL:', url);
                        return false;
                    }
                });
                return cache.addAll(validUrls);
            })
            .then(function() {
                console.log('[ServiceWorker] Installation complete');
                return self.skipWaiting();
            })
            .catch(function(error) {
                console.error('[ServiceWorker] Installation failed:', error);
                // Still complete installation even if caching fails
                return self.skipWaiting();
            })
    );
});

/**
 * Activate Event
 * Clean up old caches and claim clients
 */
self.addEventListener('activate', function(event) {
    console.log('[ServiceWorker] Activating...');
    
    event.waitUntil(
        caches.keys()
            .then(function(cacheNames) {
                return Promise.all(
                    cacheNames.map(function(cacheName) {
                        if (cacheName !== CACHE_NAME && cacheName !== DATA_CACHE_NAME) {
                            console.log('[ServiceWorker] Removing old cache:', cacheName);
                            return caches.delete(cacheName);
                        }
                    })
                );
            })
            .then(function() {
                console.log('[ServiceWorker] Claiming clients');
                return self.clients.claim();
            })
    );
});

/**
 * Fetch Event
 * Intercept network requests and serve from cache when offline
 */
self.addEventListener('fetch', function(event) {
    const { request } = event;
    const url = new URL(request.url);
    
    // Skip non-http(s) protocols (chrome-extension, blob, data, etc.)
    if (!request.url.startsWith('http')) {
        return;
    }
    
    // Skip requests to different origins unless it's a CDN
    if (url.origin !== location.origin && !isCdnRequest(url)) {
        return;
    }
    
    // Handle API requests
    if (isApiRequest(request)) {
        event.respondWith(handleApiRequest(request));
        return;
    }
    
    // Handle static assets and pages
    if (request.method === 'GET') {
        event.respondWith(handleStaticRequest(request));
        return;
    }
    
    // For other requests, just pass through
    event.respondWith(fetch(request));
});

/**
 * Background Sync Event
 * Handle background synchronization when connectivity is restored
 */
self.addEventListener('sync', function(event) {
    console.log('[ServiceWorker] Background sync triggered:', event.tag);
    
    if (event.tag === 'upload-sync') {
        event.waitUntil(handleBackgroundSync());
    }
});

/**
 * Message Event
 * Handle messages from the main application
 */
self.addEventListener('message', function(event) {
    console.log('[ServiceWorker] Message received:', event.data);
    
    const { type, data } = event.data;
    
    switch (type) {
        case 'SKIP_WAITING':
            self.skipWaiting();
            break;
            
        case 'CACHE_UPLOAD':
            cacheUploadData(data);
            break;
            
        case 'GET_CACHE_STATS':
            getCacheStats().then(stats => {
                event.ports[0].postMessage({ type: 'CACHE_STATS', data: stats });
            });
            break;
            
        default:
            console.log('[ServiceWorker] Unknown message type:', type);
    }
});

/**
 * Push Event (for future notifications)
 */
self.addEventListener('push', function(event) {
    console.log('[ServiceWorker] Push received:', event);
    
    const options = {
        body: event.data ? event.data.text() : 'New notification',
        icon: '/assets/icons/icon-192x192.png',
        badge: '/assets/icons/badge-72x72.png',
        vibrate: [100, 50, 100],
        data: {
            dateOfArrival: Date.now(),
            primaryKey: 1
        },
        actions: [
            {
                action: 'explore',
                title: 'Open App',
                icon: '/assets/icons/checkmark.png'
            },
            {
                action: 'close',
                title: 'Close',
                icon: '/assets/icons/xmark.png'
            }
        ]
    };
    
    event.waitUntil(
        self.registration.showNotification('Loan Tracker', options)
    );
});

/**
 * Notification Click Event
 */
self.addEventListener('notificationclick', function(event) {
    console.log('[ServiceWorker] Notification clicked:', event);
    
    event.notification.close();
    
    if (event.action === 'explore') {
        // Open the app
        event.waitUntil(
            clients.openWindow('/')
        );
    }
});

/**
 * Helper Functions
 */

/**
 * Check if request is an API call
 */
function isApiRequest(request) {
    return API_CACHE_PATTERNS.some(pattern => pattern.test(request.url)) ||
           request.url.includes('/api/') ||
           request.url.includes('.php');
}

/**
 * Check if request is to a CDN that we want to cache
 */
function isCdnRequest(url) {
    const cdnDomains = [
        'cdn.jsdelivr.net',
        'cdnjs.cloudflare.com',
        'fonts.googleapis.com',
        'fonts.gstatic.com'
    ];
    return cdnDomains.some(domain => url.hostname.includes(domain));
}

/**
 * Handle API requests with network-first strategy
 */
function handleApiRequest(request) {
    // For upload requests, don't cache
    if (request.method === 'POST' && request.url.includes('upload.php')) {
        return handleUploadRequest(request);
    }
    
    // For other API requests, use network first, fallback to cache
    return caches.open(DATA_CACHE_NAME)
        .then(cache => {
            return fetch(request)
                .then(response => {
                    // If successful, update cache
                    if (response.status === 200) {
                        cache.put(request.url, response.clone());
                    }
                    return response;
                })
                .catch(() => {
                    // Network failed, try cache
                    return cache.match(request);
                });
        });
}

/**
 * Handle upload requests
 */
function handleUploadRequest(request) {
    return fetch(request)
        .catch(error => {
            console.log('[ServiceWorker] Upload failed, storing for later sync:', error);
            
            // Store upload data for later sync
            return request.clone().formData()
                .then(formData => {
                    const uploadData = {
                        url: request.url,
                        method: request.method,
                        headers: [...request.headers.entries()],
                        formData: formData,
                        timestamp: Date.now()
                    };
                    
                    return storeOfflineUpload(uploadData);
                })
                .then(() => {
                    // Return a synthetic response indicating the upload was queued
                    return new Response(JSON.stringify({
                        success: false,
                        message: 'Upload queued for when online',
                        queued: true
                    }), {
                        status: 202,
                        statusText: 'Accepted',
                        headers: { 'Content-Type': 'application/json' }
                    });
                });
        });
}

/**
 * Handle static requests with cache-first strategy
 */
function handleStaticRequest(request) {
    return caches.match(request)
        .then(response => {
            if (response) {
                return response;
            }
            
            // Not in cache, fetch from network
            return fetch(request)
                .then(response => {
                    // Cache successful responses
                    if (response.status === 200) {
                        const responseClone = response.clone();
                        caches.open(CACHE_NAME)
                            .then(cache => {
                                cache.put(request, responseClone);
                            });
                    }
                    return response;
                })
                .catch(() => {
                    // Network failed and not in cache
                    // Return offline page for navigation requests
                    if (request.mode === 'navigate') {
                        return caches.match('/offline.html') || 
                               new Response('App is offline', { 
                                   status: 503, 
                                   statusText: 'Service Unavailable' 
                               });
                    }
                    throw error;
                });
        });
}

/**
 * Handle background sync
 */
function handleBackgroundSync() {
    console.log('[ServiceWorker] Starting background sync...');
    
    return getStoredUploads()
        .then(uploads => {
            if (uploads.length === 0) {
                console.log('[ServiceWorker] No uploads to sync');
                return Promise.resolve();
            }
            
            console.log(`[ServiceWorker] Syncing ${uploads.length} uploads`);
            
            // Process uploads one by one
            return syncUploadsSequentially(uploads);
        })
        .catch(error => {
            console.error('[ServiceWorker] Background sync failed:', error);
            throw error; // Re-throw to retry later
        });
}

/**
 * Store offline upload data
 */
function storeOfflineUpload(uploadData) {
    return new Promise((resolve, reject) => {
        // Open IndexedDB to store upload data
        const request = indexedDB.open('LoanTrackerSW', 1);
        
        request.onerror = () => reject(request.error);
        
        request.onsuccess = () => {
            const db = request.result;
            const transaction = db.transaction(['uploads'], 'readwrite');
            const store = transaction.objectStore('uploads');
            
            const storeRequest = store.add(uploadData);
            
            storeRequest.onsuccess = () => {
                console.log('[ServiceWorker] Upload data stored for sync');
                resolve();
            };
            
            storeRequest.onerror = () => reject(storeRequest.error);
        };
        
        request.onupgradeneeded = (event) => {
            const db = event.target.result;
            if (!db.objectStoreNames.contains('uploads')) {
                db.createObjectStore('uploads', { keyPath: 'timestamp' });
            }
        };
    });
}

/**
 * Get stored upload data
 */
function getStoredUploads() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open('LoanTrackerSW', 1);
        
        request.onerror = () => resolve([]); // Resolve with empty array if DB fails
        
        request.onsuccess = () => {
            const db = request.result;
            
            if (!db.objectStoreNames.contains('uploads')) {
                resolve([]);
                return;
            }
            
            const transaction = db.transaction(['uploads'], 'readonly');
            const store = transaction.objectStore('uploads');
            const getRequest = store.getAll();
            
            getRequest.onsuccess = () => {
                resolve(getRequest.result || []);
            };
            
            getRequest.onerror = () => resolve([]);
        };
        
        request.onupgradeneeded = (event) => {
            const db = event.target.result;
            if (!db.objectStoreNames.contains('uploads')) {
                db.createObjectStore('uploads', { keyPath: 'timestamp' });
            }
        };
    });
}

/**
 * Sync uploads sequentially
 */
function syncUploadsSequentially(uploads) {
    if (uploads.length === 0) {
        return Promise.resolve();
    }
    
    const upload = uploads[0];
    const remainingUploads = uploads.slice(1);
    
    return syncSingleUpload(upload)
        .then(() => {
            // Remove from storage after successful sync
            return removeStoredUpload(upload.timestamp);
        })
        .then(() => {
            // Continue with remaining uploads
            return syncUploadsSequentially(remainingUploads);
        })
        .catch(error => {
            console.error('[ServiceWorker] Failed to sync upload:', error);
            // Continue with other uploads even if one fails
            return syncUploadsSequentially(remainingUploads);
        });
}

/**
 * Sync a single upload
 */
function syncSingleUpload(uploadData) {
    const request = new Request(uploadData.url, {
        method: uploadData.method,
        headers: new Headers(uploadData.headers),
        body: uploadData.formData
    });
    
    return fetch(request)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(result => {
            if (!result.success) {
                throw new Error(result.message || 'Upload failed');
            }
            console.log('[ServiceWorker] Upload synced successfully');
            return result;
        });
}

/**
 * Remove stored upload after successful sync
 */
function removeStoredUpload(timestamp) {
    return new Promise((resolve) => {
        const request = indexedDB.open('LoanTrackerSW', 1);
        
        request.onsuccess = () => {
            const db = request.result;
            
            if (!db.objectStoreNames.contains('uploads')) {
                resolve();
                return;
            }
            
            const transaction = db.transaction(['uploads'], 'readwrite');
            const store = transaction.objectStore('uploads');
            const deleteRequest = store.delete(timestamp);
            
            deleteRequest.onsuccess = () => {
                console.log('[ServiceWorker] Stored upload removed');
                resolve();
            };
            
            deleteRequest.onerror = () => resolve(); // Don't fail if deletion fails
        };
        
        request.onerror = () => resolve();
    });
}

/**
 * Cache upload data (called from main app)
 */
function cacheUploadData(data) {
    return caches.open(DATA_CACHE_NAME)
        .then(cache => {
            const response = new Response(JSON.stringify(data), {
                headers: { 'Content-Type': 'application/json' }
            });
            return cache.put(`/cache/upload/${data.id}`, response);
        })
        .catch(error => {
            console.error('[ServiceWorker] Failed to cache upload data:', error);
        });
}

/**
 * Get cache statistics
 */
function getCacheStats() {
    return Promise.all([
        caches.open(CACHE_NAME),
        caches.open(DATA_CACHE_NAME)
    ])
    .then(([staticCache, dataCache]) => {
        return Promise.all([
            staticCache.keys(),
            dataCache.keys()
        ]);
    })
    .then(([staticKeys, dataKeys]) => {
        return {
            staticCache: staticKeys.length,
            dataCache: dataKeys.length,
            totalCached: staticKeys.length + dataKeys.length,
            lastUpdated: Date.now()
        };
    })
    .catch(() => ({
        staticCache: 0,
        dataCache: 0,
        totalCached: 0,
        lastUpdated: Date.now(),
        error: 'Failed to get cache stats'
    }));
}

console.log('[ServiceWorker] Loaded');

/**
 * TODO: Configuration Notes for Developers
 * 
 * 1. Update CACHE_NAME version when deploying new versions
 * 2. Modify FILES_TO_CACHE array to include your specific static assets
 * 3. Adjust API_CACHE_PATTERNS to match your API endpoints
 * 4. Configure push notification settings for your server
 * 5. Add your notification icons to the assets/icons/ directory
 * 6. Test offline functionality thoroughly before deployment
 * 
 * Key Features Implemented:
 * - Offline static asset caching
 * - Dynamic API response caching
 * - Background sync for failed uploads
 * - Push notifications support (basic setup)
 * - Network-first strategy for API calls
 * - Cache-first strategy for static assets
 * - Automatic cache cleanup on updates
 * 
 * For Production:
 * - Enable HTTPS (required for service workers)
 * - Configure proper push notification server
 * - Add comprehensive error handling
 * - Implement cache size limits
 * - Add analytics for offline usage
 */