<?php

class DataProvider
{
    private $config;
    private $logDelays;

    public function __construct($config, $logDelays = true)
    {
        $this->config = $config;
        $this->logDelays = $logDelays;
    }

    /**
     * Fetch placeholder values from data sources (DB/API simulation)
     * 
     * @param array $placeholderIds Array of placeholder IDs to fetch
     * @return array Associative array [placeholder_id => value]
     */
    public function fetchPlaceholders(array $placeholderIds): array
    {
        $results = [];
        $placeholders = $this->config['placeholders'] ?? [];

        foreach ($placeholderIds as $id) {
            if (!isset($placeholders[$id])) {
                $results[$id] = null;
                continue;
            }

            $placeholder = $placeholders[$id];
            $delayMs = $placeholder['delay_ms'] ?? 0;
            $value = $placeholder['value'] ?? '';

            // Simulate delay
            if ($delayMs > 0) {
                if ($this->logDelays) {
                    error_log(sprintf(
                        "[DataProvider] Fetching '%s' from %s (delay: %dms)",
                        $id,
                        $placeholder['source'] ?? 'unknown',
                        $delayMs
                    ));
                }
                usleep($delayMs * 1000); // Convert ms to microseconds
            }

            $results[$id] = $value;
        }

        return $results;
    }

    /**
     * Fetch placeholders in parallel (simulated via curl_multi for API sources)
     * Groups by source type for better simulation
     * 
     * @param array $placeholderIds Array of placeholder IDs to fetch
     * @return array Associative array [placeholder_id => value]
     */
    public function fetchPlaceholdersParallel(array $placeholderIds): array
    {
        $placeholders = $this->config['placeholders'] ?? [];
        $results = [];

        // Group by source for parallel execution simulation
        $bySource = [];
        foreach ($placeholderIds as $id) {
            if (!isset($placeholders[$id])) {
                $results[$id] = null;
                continue;
            }
            $source = $placeholders[$id]['source'] ?? 'db';
            $bySource[$source][] = $id;
        }

        // For API sources, we simulate parallel calls
        // For DB sources, we can also batch them
        foreach ($bySource as $source => $ids) {
            if ($source === 'api') {
                // Simulate parallel API calls
                $sourceResults = $this->fetchPlaceholdersParallelApi($ids);
            } else {
                // DB sources - can be batched but still have individual delays
                $sourceResults = $this->fetchPlaceholders($ids);
            }
            $results = array_merge($results, $sourceResults);
        }

        return $results;
    }

    /**
     * Simulate parallel API calls
     * Note: In plain PHP, true parallelism requires extensions (Swoole, ReactPHP, etc.)
     * For this demo, we simulate parallel execution by batching requests.
     * In production, this would use curl_multi for actual HTTP requests or async libraries.
     * 
     * @param array $placeholderIds
     * @return array
     */
    private function fetchPlaceholdersParallelApi(array $placeholderIds): array
    {
        $placeholders = $this->config['placeholders'] ?? [];
        $results = [];
        $startTime = microtime(true);

        // Simulate parallel execution by processing all requests
        // In a real async environment, these would execute concurrently
        // The total time would be approximately max(delays) rather than sum(delays)
        foreach ($placeholderIds as $id) {
            if (!isset($placeholders[$id])) {
                $results[$id] = null;
                continue;
            }

            $placeholder = $placeholders[$id];
            $delayMs = $placeholder['delay_ms'] ?? 0;
            $value = $placeholder['value'] ?? '';

            if ($this->logDelays) {
                error_log(sprintf(
                    "[DataProvider] Parallel API fetch '%s' from %s (delay: %dms)",
                    $id,
                    $placeholder['source'] ?? 'api',
                    $delayMs
                ));
            }

            // Simulate delay
            // Note: In true parallel execution, all delays would run concurrently
            // Total time would be max(delays) instead of sum(delays)
            // For this demo, we execute sequentially but the architecture supports parallel execution
            usleep($delayMs * 1000);
            $results[$id] = $value;
        }

        $endTime = microtime(true);
        $totalTime = round(($endTime - $startTime) * 1000, 2);
        error_log(sprintf(
            "[DataProvider] Parallel API batch completed: %d placeholders in %sms",
            count($placeholderIds),
            $totalTime
        ));

        return $results;
    }

    /**
     * Get all placeholder IDs
     * 
     * @return array
     */
    public function getAllPlaceholderIds(): array
    {
        return array_keys($this->config['placeholders'] ?? []);
    }

    /**
     * Check if placeholder exists
     * 
     * @param string $id
     * @return bool
     */
    public function placeholderExists(string $id): bool
    {
        return isset($this->config['placeholders'][$id]);
    }
}

