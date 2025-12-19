<?php

require_once __DIR__ . '/PlaceholderResolver.php';

class ProgressiveResolver extends PlaceholderResolver
{
    private $skipSlowIds = [];
    
    /**
     * Resolve placeholders with timeout - returns what's ready within the timeout
     * 
     * @param array $placeholderIds Array of placeholder IDs to resolve
     * @param int $timeoutMs Maximum time to wait in milliseconds
     * @return array ['resolved' => [...], 'pending' => [...], 'partial' => [...]]
     */
    public function resolveWithTimeout(array $placeholderIds, int $timeoutMs = 500): array
    {
        $startTime = microtime(true);
        $timeoutSeconds = $timeoutMs / 1000.0;
        
        // Categorize placeholders by expected delay
        $categorized = $this->categorizeBySpeed($placeholderIds);
        
        error_log(sprintf(
            "[ProgressiveResolver] Categorized: fast=%d, medium=%d, slow=%d",
            count($categorized['fast'] ?? []),
            count($categorized['medium'] ?? []),
            count($categorized['slow'] ?? [])
        ));
        
        $resolved = [];
        $pending = [];
        
        // Always defer slow placeholders immediately (they take > 1000ms, won't fit in 500ms timeout)
        $slowIds = $categorized['slow'] ?? [];
        error_log(sprintf("[ProgressiveResolver] Slow IDs: %s", implode(', ', $slowIds)));
        $pending = array_merge($pending, $slowIds);
        
        // Try to resolve fast + medium placeholders (should complete within timeout)
        $fastAndMedium = array_merge($categorized['fast'] ?? [], $categorized['medium'] ?? []);
        
        if (!empty($fastAndMedium)) {
            try {
                // Filter out any fast/medium placeholders that depend on slow ones
                // (we'll defer those to the second request)
                $fastAndMediumFiltered = $this->filterSlowDependencies($fastAndMedium, $slowIds);
                $deferredDueToDeps = array_diff($fastAndMedium, $fastAndMediumFiltered);
                if (!empty($deferredDueToDeps)) {
                    $pending = array_merge($pending, $deferredDueToDeps);
                    error_log(sprintf(
                        "[ProgressiveResolver] Deferring %d placeholders due to slow dependencies: %s",
                        count($deferredDueToDeps),
                        implode(', ', $deferredDueToDeps)
                    ));
                }
                
                if (!empty($fastAndMediumFiltered)) {
                    // Set slow IDs to skip during batch fetching
                    $this->skipSlowIds = $slowIds;
                    error_log(sprintf(
                        "[ProgressiveResolver] Setting skipSlowIds: %s, resolving: %s",
                        implode(', ', $slowIds),
                        implode(', ', $fastAndMediumFiltered)
                    ));
                    
                    // Use parent's resolveBatch for filtered list
                    // It will call batchFetchRawValues which we override to skip slow IDs
                    $results = parent::resolveBatch($fastAndMediumFiltered);
                    
                    // Clear skip list
                    $this->skipSlowIds = [];
                    
                    // Check if we exceeded timeout
                    $elapsed = microtime(true) - $startTime;
                    if ($elapsed <= $timeoutSeconds) {
                        // Within timeout - return resolved
                        $resolved = $results;
                    } else {
                        // Exceeded timeout - add to pending
                        $pending = array_merge($pending, $fastAndMediumFiltered);
                        error_log(sprintf(
                            "[ProgressiveResolver] Timeout exceeded (%.2fms > %dms), deferring %d placeholders",
                            $elapsed * 1000,
                            $timeoutMs,
                            count($fastAndMediumFiltered)
                        ));
                    }
                }
            } catch (Exception $e) {
                error_log("[ProgressiveResolver] Error resolving placeholders: " . $e->getMessage());
                $pending = array_merge($pending, $fastAndMedium);
            }
        }
        
        return [
            'resolved' => $resolved,
            'pending' => array_unique($pending),
            'partial' => []
        ];
    }
    
    /**
     * Categorize placeholders by their expected delay
     * 
     * @param array $placeholderIds
     * @return array ['fast' => [...], 'medium' => [...], 'slow' => [...]]
     */
    private function categorizeBySpeed(array $placeholderIds): array
    {
        $categorized = [
            'fast' => [],    // ≤ 200ms
            'medium' => [],  // 200-1000ms
            'slow' => []     // > 1000ms
        ];
        
        $placeholders = $this->config['placeholders'] ?? [];
        
        foreach ($placeholderIds as $id) {
            if (!isset($placeholders[$id])) {
                $categorized['fast'][] = $id; // Unknown = assume fast
                continue;
            }
            
            $delayMs = $placeholders[$id]['delay_ms'] ?? 0;
            
            if ($delayMs <= 200) {
                $categorized['fast'][] = $id;
            } elseif ($delayMs <= 1000) {
                $categorized['medium'][] = $id;
            } else {
                $categorized['slow'][] = $id;
            }
        }
        
        return $categorized;
    }
    
    /**
     * Get placeholder delay category
     * 
     * @param string $id
     * @return string 'fast', 'medium', or 'slow'
     */
    public function getPlaceholderCategory(string $id): string
    {
        $placeholders = $this->config['placeholders'] ?? [];
        
        if (!isset($placeholders[$id])) {
            return 'fast';
        }
        
        $delayMs = $placeholders[$id]['delay_ms'] ?? 0;
        
        if ($delayMs <= 200) {
            return 'fast';
        } elseif ($delayMs <= 1000) {
            return 'medium';
        } else {
            return 'slow';
        }
    }
    
    /**
     * Filter out placeholders that depend on slow placeholders
     * 
     * @param array $placeholderIds
     * @param array $slowIds
     * @return array Filtered placeholder IDs
     */
    private function filterSlowDependencies(array $placeholderIds, array $slowIds): array
    {
        if (empty($slowIds)) {
            return $placeholderIds;
        }
        
        $placeholders = $this->config['placeholders'] ?? [];
        $filtered = [];
        
        foreach ($placeholderIds as $id) {
            if (!isset($placeholders[$id])) {
                $filtered[] = $id;
                continue;
            }
            
            $value = $placeholders[$id]['value'] ?? '';
            
            // Check if this placeholder's value contains any slow placeholder references
            $hasSlowDependency = false;
            foreach ($slowIds as $slowId) {
                if (strpos($value, "{{{$slowId}}}") !== false) {
                    $hasSlowDependency = true;
                    break;
                }
            }
            
            if (!$hasSlowDependency) {
                $filtered[] = $id;
            }
        }
        
        return $filtered;
    }
    
    /**
     * Override batch fetch to skip slow placeholders
     */
    protected function batchFetchRawValues(array $ids): array
    {
        error_log(sprintf(
            "[ProgressiveResolver] batchFetchRawValues called with %d IDs, skipSlowIds has %d: %s",
            count($ids),
            count($this->skipSlowIds),
            implode(', ', $this->skipSlowIds)
        ));
        
        // Filter out slow IDs
        $filteredIds = array_values(array_filter($ids, function($id) {
            $shouldSkip = in_array($id, $this->skipSlowIds);
            if ($shouldSkip) {
                error_log(sprintf("[ProgressiveResolver] Filtering out slow placeholder: %s", $id));
            }
            return !$shouldSkip;
        }));
        
        if (empty($filteredIds)) {
            error_log("[ProgressiveResolver] All IDs filtered out, returning empty");
            return [];
        }
        
        error_log(sprintf(
            "[ProgressiveResolver] Batch fetching %d placeholders (filtered out %d slow ones: %s)",
            count($filteredIds),
            count($ids) - count($filteredIds),
            implode(', ', array_diff($ids, $filteredIds))
        ));
        
        // Call parent method with filtered IDs
        return parent::batchFetchRawValues($filteredIds);
    }
    
    /**
     * Override dependency extraction to skip slow placeholders
     */
    protected function extractDependencies(array $ids, array &$graph, array &$visited)
    {
        $placeholders = $this->config['placeholders'] ?? [];
        
        foreach ($ids as $id) {
            // Skip slow placeholders
            if (in_array($id, $this->skipSlowIds)) {
                continue;
            }
            
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;

            // Get placeholder value from config (raw, may contain nested placeholders)
            $rawValue = $placeholders[$id]['value'] ?? null;
            if ($rawValue === null) {
                $graph[$id] = [];
                continue;
            }

            // Extract nested placeholder IDs, but filter out slow ones
            $dependencies = $this->extractPlaceholderIds($rawValue);
            $dependencies = array_filter($dependencies, function($depId) {
                return !in_array($depId, $this->skipSlowIds);
            });
            $graph[$id] = array_values($dependencies);

            // Recursively extract dependencies of dependencies
            if (!empty($dependencies)) {
                $this->extractDependencies($dependencies, $graph, $visited);
            }
        }
    }
}

