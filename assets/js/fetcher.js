/**
 * VN Speed Fetcher
 * 
 * Client-side multi-source asset fetching:
 * 1. Try P2P mesh first (other browsers)
 * 2. Fallback to Edge CDN
 * 3. Final fallback to origin
 */
(function () {
    'use strict';

    const CONFIG = window.vnSpeedConfig || {};

    // Local cache using IndexedDB
    let db = null;
    const DB_NAME = 'vnspeed-cache';
    const STORE_NAME = 'assets';

    // Initialize IndexedDB
    async function initCache() {
        return new Promise((resolve) => {
            const request = indexedDB.open(DB_NAME, 1);
            request.onerror = () => resolve(null);
            request.onsuccess = () => {
                db = request.result;
                resolve(db);
            };
            request.onupgradeneeded = (e) => {
                const db = e.target.result;
                if (!db.objectStoreNames.contains(STORE_NAME)) {
                    db.createObjectStore(STORE_NAME, { keyPath: 'cid' });
                }
            };
        });
    }

    // Get from local cache
    async function getFromCache(cid) {
        if (!db) return null;
        return new Promise((resolve) => {
            const tx = db.transaction(STORE_NAME, 'readonly');
            const request = tx.objectStore(STORE_NAME).get(cid);
            request.onsuccess = () => resolve(request.result?.blob || null);
            request.onerror = () => resolve(null);
        });
    }

    // Save to local cache
    async function saveToCache(cid, blob) {
        if (!db) return;
        const tx = db.transaction(STORE_NAME, 'readwrite');
        tx.objectStore(STORE_NAME).put({ cid, blob, timestamp: Date.now() });
    }

    // Fetch with timeout
    async function fetchWithTimeout(url, timeout = 5000) {
        const controller = new AbortController();
        const id = setTimeout(() => controller.abort(), timeout);
        try {
            const response = await fetch(url, { signal: controller.signal });
            clearTimeout(id);
            if (!response.ok) throw new Error('Fetch failed');
            return await response.blob();
        } catch (e) {
            clearTimeout(id);
            throw e;
        }
    }

    // Record hit to server
    function recordHit(source) {
        navigator.sendBeacon?.('/wp-json/vnspeed/v1/hit',
            JSON.stringify({ source }));
    }

    // Multi-source fetch
    async function multiFetch(cid, originUrl) {
        // 1. Check local cache
        const cached = await getFromCache(cid);
        if (cached) {
            console.log('[VN-Speed] Cache hit:', cid.slice(0, 8));
            return cached;
        }

        // 2. Try Edge CDN
        try {
            const edgeUrl = CONFIG.edgeUrl + '/ipfs/' + cid;
            const blob = await fetchWithTimeout(edgeUrl, 5000);
            await saveToCache(cid, blob);
            recordHit('edge');
            console.log('[VN-Speed] Edge hit:', cid.slice(0, 8));
            return blob;
        } catch (e) {
            console.log('[VN-Speed] Edge failed, trying IPFS');
        }

        // 3. Try IPFS Gateway
        try {
            const ipfsUrl = CONFIG.ipfsGateway + cid;
            const blob = await fetchWithTimeout(ipfsUrl, 8000);
            await saveToCache(cid, blob);
            recordHit('p2p');
            console.log('[VN-Speed] IPFS hit:', cid.slice(0, 8));
            return blob;
        } catch (e) {
            console.log('[VN-Speed] IPFS failed, using origin');
        }

        // 4. Fallback to origin
        try {
            const blob = await fetchWithTimeout(originUrl, 10000);
            recordHit('origin');
            console.log('[VN-Speed] Origin hit');
            return blob;
        } catch (e) {
            console.error('[VN-Speed] All sources failed');
            return null;
        }
    }

    // Upgrade images with CID
    async function upgradeImages() {
        const images = document.querySelectorAll('img[data-cid]');

        for (const img of images) {
            const cid = img.dataset.cid;
            const origin = img.dataset.origin;

            if (!cid) continue;

            try {
                const blob = await multiFetch(cid, origin);
                if (blob) {
                    img.src = URL.createObjectURL(blob);
                    img.classList.add('vn-loaded');
                }
            } catch (e) {
                console.error('[VN-Speed] Failed to load:', cid);
            }
        }
    }

    // Initialize
    async function init() {
        await initCache();
        console.log('[VN-Speed] Fetcher initialized');

        // Upgrade images when DOM ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', upgradeImages);
        } else {
            upgradeImages();
        }

        // Handle dynamically added images
        const observer = new MutationObserver((mutations) => {
            for (const mutation of mutations) {
                for (const node of mutation.addedNodes) {
                    if (node.nodeName === 'IMG' && node.dataset?.cid) {
                        const cid = node.dataset.cid;
                        const origin = node.dataset.origin;
                        multiFetch(cid, origin).then(blob => {
                            if (blob) node.src = URL.createObjectURL(blob);
                        });
                    }
                }
            }
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }

    init();
})();
