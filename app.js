(function() {
    'use strict';

    // Track TTFB using modern Performance API
    function measureTTFB() {
        if (performance.getEntriesByType) {
            const navigationEntry = performance.getEntriesByType('navigation')[0];
            if (navigationEntry) {
                // TTFB = responseStart - requestStart
                const ttfb = navigationEntry.responseStart - navigationEntry.requestStart;
                const ttfbElement = document.getElementById('ttfb');
                if (ttfbElement) {
                    ttfbElement.textContent = Math.round(ttfb) + 'ms';
                }
                return ttfb;
            }
        }
        
        // Fallback for older browsers
        if (performance.timing) {
            const ttfb = performance.timing.responseStart - performance.timing.navigationStart;
            const ttfbElement = document.getElementById('ttfb');
            if (ttfbElement) {
                ttfbElement.textContent = Math.round(ttfb) + 'ms';
            }
            return ttfb;
        }
        
        return null;
    }

    // Measure TTFB immediately when script loads
    const ttfb = measureTTFB();

    // Extract all placeholder IDs from the page
    function extractPlaceholderIds() {
        const placeholders = document.querySelectorAll('[data-id]');
        const ids = Array.from(placeholders).map(el => el.getAttribute('data-id'));
        return Array.from(new Set(ids)); // Remove duplicates
    }

    // Update placeholder element with resolved value
    function updatePlaceholder(id, value, isError = false) {
        const elements = document.querySelectorAll(`[data-id="${id}"]`);
        elements.forEach(el => {
            el.classList.remove('loading');
            if (isError) {
                el.classList.add('error');
                el.textContent = value || `[ERROR:${id}]`;
            } else {
                el.classList.add('resolved');
                el.textContent = value;
            }
        });
    }

    // Mark placeholder as loading
    function markPlaceholderLoading(id) {
        const elements = document.querySelectorAll(`[data-id="${id}"]`);
        elements.forEach(el => {
            el.classList.add('loading');
        });
    }

    // Log activity
    function log(message, type = 'info') {
        const logEl = document.getElementById('log');
        if (!logEl) return;

        const entry = document.createElement('div');
        entry.className = `log-entry ${type}`;
        const timestamp = new Date().toLocaleTimeString();
        entry.textContent = `[${timestamp}] ${message}`;
        logEl.appendChild(entry);
        logEl.scrollTop = logEl.scrollHeight;
    }

    // Update statistics
    let resolvedCount = 0;
    const totalPlaceholders = extractPlaceholderIds().length;
    document.getElementById('total-count').textContent = totalPlaceholders;

    function updateStats() {
        document.getElementById('resolved-count').textContent = resolvedCount;
    }

    // Fetch resolved placeholders from API (progressive mode)
    async function fetchPlaceholders(ids, useProgressive = true) {
        if (ids.length === 0) {
            return {};
        }

        const startTime = performance.now();
        
        if (useProgressive) {
            return await fetchPlaceholdersProgressive(ids, startTime);
        } else {
            return await fetchPlaceholdersStandard(ids, startTime);
        }
    }

    // Standard fetch (waits for all placeholders)
    async function fetchPlaceholdersStandard(ids, startTime) {
        log(`Fetching ${ids.length} placeholders from API (standard mode)...`, 'info');

        // Mark all as loading
        ids.forEach(id => markPlaceholderLoading(id));

        try {
            const idsParam = ids.join(',');
            const response = await fetch(`/api.php?ids=${encodeURIComponent(idsParam)}`);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const data = await response.json();
            const endTime = performance.now();
            const duration = Math.round(endTime - startTime);

            log(`Received ${Object.keys(data).length} resolved placeholders in ${duration}ms`, 'success');
            document.getElementById('resolution-time').textContent = duration + 'ms';

            // Update placeholders
            updatePlaceholdersFromData(data);
            updateStats();
            return data;

        } catch (error) {
            log(`Error fetching placeholders: ${error.message}`, 'error');
            ids.forEach(id => {
                updatePlaceholder(id, `[ERROR:${id}]`, true);
            });
            return {};
        }
    }

    // Progressive fetch (returns fast ones immediately, slow ones separately)
    async function fetchPlaceholdersProgressive(ids, startTime) {
        log(`Fetching ${ids.length} placeholders from API (progressive mode)...`, 'info');

        // Mark all as loading
        ids.forEach(id => markPlaceholderLoading(id));

        try {
            const idsParam = ids.join(',');
            // First request: get fast/medium placeholders with 500ms timeout
            const response = await fetch(`/api.php?ids=${encodeURIComponent(idsParam)}&progressive=1&timeout=500`);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const result = await response.json();
            
            // Check if this is a progressive response
            if (result.resolved !== undefined && result.pending !== undefined) {
                // Progressive response
                const firstBatchTime = performance.now();
                const firstDuration = Math.round(firstBatchTime - startTime);
                
                log(`Received ${Object.keys(result.resolved).length} fast placeholders in ${firstDuration}ms`, 'success');
                
                // Update fast placeholders immediately
                updatePlaceholdersFromData(result.resolved);
                updateStats();
                
                // If there are pending (slow) placeholders, fetch them separately
                if (result.pending && result.pending.length > 0) {
                    log(`Fetching ${result.pending.length} slow placeholders separately...`, 'info');
                    
                    // Fetch slow placeholders (no timeout, wait for all)
                    const pendingIdsParam = result.pending.join(',');
                    const slowResponse = await fetch(`/api.php?ids=${encodeURIComponent(pendingIdsParam)}`);
                    
                    if (slowResponse.ok) {
                        const slowData = await slowResponse.json();
                        const endTime = performance.now();
                        const totalDuration = Math.round(endTime - startTime);
                        
                        log(`Received ${Object.keys(slowData).length} slow placeholders in ${totalDuration}ms total`, 'success');
                        document.getElementById('resolution-time').textContent = totalDuration + 'ms';
                        
                        // Update slow placeholders
                        updatePlaceholdersFromData(slowData);
                        updateStats();
                    } else {
                        log(`Error fetching slow placeholders: ${slowResponse.status}`, 'error');
                        result.pending.forEach(id => {
                            updatePlaceholder(id, `[ERROR:${id}]`, true);
                        });
                    }
                } else {
                    const endTime = performance.now();
                    const totalDuration = Math.round(endTime - startTime);
                    document.getElementById('resolution-time').textContent = totalDuration + 'ms';
                }
                
                return { ...result.resolved, ...(result.pending ? {} : {}) };
            } else {
                // Standard response (fallback)
                const endTime = performance.now();
                const duration = Math.round(endTime - startTime);
                log(`Received ${Object.keys(result).length} resolved placeholders in ${duration}ms`, 'success');
                document.getElementById('resolution-time').textContent = duration + 'ms';
                updatePlaceholdersFromData(result);
                updateStats();
                return result;
            }

        } catch (error) {
            log(`Error fetching placeholders: ${error.message}`, 'error');
            ids.forEach(id => {
                updatePlaceholder(id, `[ERROR:${id}]`, true);
            });
            return {};
        }
    }

    // Helper function to update placeholders from data
    function updatePlaceholdersFromData(data) {
        for (const [id, value] of Object.entries(data)) {
            if (value && !value.startsWith('[') && !value.startsWith('CYCLE') && !value.startsWith('MAX_DEPTH') && !value.startsWith('NOT_FOUND')) {
                updatePlaceholder(id, value, false);
                resolvedCount++;
            } else {
                // Handle special cases (cycles, errors, etc.)
                updatePlaceholder(id, value || `[${id}]`, true);
                log(`Placeholder '${id}' resolved to: ${value}`, 'error');
            }
        }
    }

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        log('Page loaded, extracting placeholders...', 'info');
        
        const placeholderIds = extractPlaceholderIds();
        log(`Found ${placeholderIds.length} unique placeholders`, 'info');

        if (placeholderIds.length > 0) {
            // Use progressive mode by default (can be disabled by setting useProgressive = false)
            const useProgressive = true; // Set to false to use standard mode (waits for all)
            fetchPlaceholders(placeholderIds, useProgressive);
        } else {
            log('No placeholders found on page', 'info');
        }
    });

    // Log initial page load (only if log element exists)
    const logEl = document.getElementById('log');
    if (logEl) {
        log('HTML Placeholder Rendering System initialized', 'success');
    }
})();

