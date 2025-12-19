<?php

class PlaceholderResolver
{
    private $dataProvider;
    private $config;
    private $cache;
    private $resolved = []; // Memoization cache
    private $resolving = []; // Track currently resolving IDs (for cycle detection)
    private $rawValuesCache = []; // Cache for batch-fetched raw values
    private $maxDepth;
    private $currentDepth = 0;

    public function __construct($dataProvider, $config)
    {
        $this->dataProvider = $dataProvider;
        $this->config = $config;
        $this->maxDepth = $config['resolution']['max_nesting_depth'] ?? 10;
        $this->cache = $this->initCache();
    }

    /**
     * Initialize cache (Redis or in-memory fallback)
     * 
     * @return CacheInterface
     */
    private function initCache()
    {
        $cacheConfig = $this->config['cache'] ?? [];
        
        if ($cacheConfig['enabled'] ?? true) {
            try {
                $redis = new Redis();
                $redisConfig = $this->config['redis'] ?? [];
                $connected = $redis->connect(
                    $redisConfig['host'] ?? 'localhost',
                    $redisConfig['port'] ?? 6379,
                    $redisConfig['timeout'] ?? 2.0
                );
                
                if ($connected) {
                    return new RedisCache($redis, $cacheConfig['ttl'] ?? 60);
                }
            } catch (Exception $e) {
                error_log("[PlaceholderResolver] Redis connection failed, using in-memory cache: " . $e->getMessage());
            }
        }
        
        return new InMemoryCache($cacheConfig['ttl'] ?? 60);
    }

    /**
     * Resolve multiple placeholders in batch
     * Uses dependency graph and parallel fetching for optimal performance
     * 
     * @param array $placeholderIds Array of placeholder IDs to resolve
     * @return array Associative array [placeholder_id => resolved_value]
     */
    public function resolveBatch(array $placeholderIds): array
    {
        // Reset state
        $this->resolved = [];
        $this->resolving = [];
        $this->currentDepth = 0;

        // Build dependency graph and collect all required placeholder IDs
        $dependencies = $this->buildDependencyGraph($placeholderIds);
        
        // Collect all placeholder IDs that need to be fetched (including dependencies)
        $allIds = array_unique(array_merge(
            $placeholderIds,
            array_merge(...array_values($dependencies))
        ));
        
        // Batch fetch all raw placeholder values upfront (parallel)
        error_log(sprintf("[PlaceholderResolver] Batch fetching %d placeholders", count($allIds)));
        $rawValues = $this->batchFetchRawValues($allIds);
        
        // Store raw values in cache for quick access during resolution
        $this->rawValuesCache = $rawValues;
        
        // Resolve all placeholders using DFS
        $results = [];
        foreach ($placeholderIds as $id) {
            if (!isset($results[$id])) {
                $results[$id] = $this->resolve($id, $dependencies);
            }
        }

        return $results;
    }

    /**
     * Build dependency graph by extracting nested placeholders
     * 
     * @param array $placeholderIds
     * @return array Dependency graph [id => [dependencies]]
     */
    private function buildDependencyGraph(array $placeholderIds): array
    {
        $graph = [];
        $allIds = array_unique($placeholderIds);
        $visited = [];

        // Recursively extract all dependencies
        $this->extractDependencies($allIds, $graph, $visited);

        return $graph;
    }

    /**
     * Recursively extract dependencies from placeholder values
     * Reads from config directly to avoid fetching during graph building
     * 
     * @param array $ids
     * @param array &$graph
     * @param array &$visited
     */
    protected function extractDependencies(array $ids, array &$graph, array &$visited)
    {
        $placeholders = $this->config['placeholders'] ?? [];
        
        foreach ($ids as $id) {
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

            // Extract nested placeholder IDs
            $dependencies = $this->extractPlaceholderIds($rawValue);
            $graph[$id] = $dependencies;

            // Recursively extract dependencies of dependencies
            if (!empty($dependencies)) {
                $this->extractDependencies($dependencies, $graph, $visited);
            }
        }
    }

    /**
     * Extract placeholder IDs from a string
     * 
     * @param string $text
     * @return array Array of placeholder IDs found
     */
    private function extractPlaceholderIds(string $text): array
    {
        $ids = [];
        if (preg_match_all('/\{\{([^}]+)\}\}/', $text, $matches)) {
            $ids = array_unique($matches[1]);
        }
        return $ids;
    }

    /**
     * Batch fetch raw placeholder values (parallel)
     * 
     * @param array $ids
     * @return array
     */
    protected function batchFetchRawValues(array $ids): array
    {
        $results = [];
        $uncachedIds = [];
        
        // Check cache for each ID
        foreach ($ids as $id) {
            $cacheKey = "raw:{$id}";
            $cached = $this->cache->get($cacheKey);
            if ($cached !== null) {
                $results[$id] = $cached;
            } else {
                $uncachedIds[] = $id;
            }
        }
        
        // Batch fetch uncached placeholders in parallel
        if (!empty($uncachedIds)) {
            $fetched = $this->dataProvider->fetchPlaceholdersParallel($uncachedIds);
            foreach ($fetched as $id => $value) {
                if ($value !== null) {
                    $results[$id] = $value;
                    $cacheKey = "raw:{$id}";
                    $this->cache->set($cacheKey, $value);
                }
            }
        }
        
        return $results;
    }

    /**
     * Get raw placeholder value (before resolution)
     * Uses batch-fetched cache if available
     * 
     * @param string $id
     * @return string|null
     */
    private function getRawPlaceholderValue(string $id): ?string
    {
        // Check batch-fetched cache first
        if (isset($this->rawValuesCache[$id])) {
            return $this->rawValuesCache[$id];
        }
        
        // Fallback to individual fetch (shouldn't happen in normal flow)
        $cacheKey = "raw:{$id}";
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        // Fetch from data provider
        $results = $this->dataProvider->fetchPlaceholders([$id]);
        $value = $results[$id] ?? null;

        if ($value !== null) {
            $this->cache->set($cacheKey, $value);
        }

        return $value;
    }

    /**
     * Resolve a single placeholder (DFS with memoization)
     * 
     * @param string $id
     * @param array $dependencies
     * @return string
     */
    private function resolve(string $id, array $dependencies): string
    {
        // Check if already resolved (memoization)
        if (isset($this->resolved[$id])) {
            return $this->resolved[$id];
        }

        // Check cache
        $cacheKey = "resolved:{$id}";
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            $this->resolved[$id] = $cached;
            return $cached;
        }

        // Cycle detection
        if (isset($this->resolving[$id])) {
            error_log("[PlaceholderResolver] Cycle detected for '{$id}'");
            $this->resolved[$id] = "[CYCLE:{$id}]";
            return $this->resolved[$id];
        }

        // Check max depth
        if ($this->currentDepth >= $this->maxDepth) {
            error_log("[PlaceholderResolver] Max nesting depth reached for '{$id}'");
            $this->resolved[$id] = "[MAX_DEPTH:{$id}]";
            return $this->resolved[$id];
        }

        // Mark as resolving
        $this->resolving[$id] = true;
        $this->currentDepth++;

        // Get raw value
        $rawValue = $this->getRawPlaceholderValue($id);
        if ($rawValue === null) {
            $this->resolved[$id] = "[NOT_FOUND:{$id}]";
            unset($this->resolving[$id]);
            $this->currentDepth--;
            return $this->resolved[$id];
        }

        // Resolve dependencies
        $deps = $dependencies[$id] ?? [];
        $resolvedValue = $rawValue;

        if (!empty($deps)) {
            // Resolve all dependencies first (in parallel where possible)
            $depValues = [];
            foreach ($deps as $depId) {
                $depValues[$depId] = $this->resolve($depId, $dependencies);
            }

            // Replace all placeholders in single pass
            foreach ($depValues as $depId => $depValue) {
                $resolvedValue = str_replace("{{{$depId}}}", $depValue, $resolvedValue);
            }
        }

        // Store resolved value
        $this->resolved[$id] = $resolvedValue;
        $this->cache->set($cacheKey, $resolvedValue);

        // Unmark as resolving
        unset($this->resolving[$id]);
        $this->currentDepth--;

        return $resolvedValue;
    }

    /**
     * Optimized batch fetch for multiple placeholders
     * Fetches all required placeholders in parallel
     * 
     * @param array $placeholderIds
     * @return array
     */
    public function batchFetchPlaceholders(array $placeholderIds): array
    {
        // Use parallel fetching from data provider
        return $this->dataProvider->fetchPlaceholdersParallel($placeholderIds);
    }
}

/**
 * Cache interface
 */
interface CacheInterface
{
    public function get(string $key): ?string;
    public function set(string $key, string $value): void;
}

/**
 * Redis cache implementation
 */
class RedisCache implements CacheInterface
{
    private $redis;
    private $ttl;

    public function __construct(Redis $redis, int $ttl)
    {
        $this->redis = $redis;
        $this->ttl = $ttl;
    }

    public function get(string $key): ?string
    {
        $value = $this->redis->get("placeholder:{$key}");
        return $value !== false ? $value : null;
    }

    public function set(string $key, string $value): void
    {
        $this->redis->setex("placeholder:{$key}", $this->ttl, $value);
    }
}

/**
 * In-memory cache implementation (fallback)
 */
class InMemoryCache implements CacheInterface
{
    private $cache = [];
    private $ttl;
    private $timestamps = [];

    public function __construct(int $ttl)
    {
        $this->ttl = $ttl;
    }

    public function get(string $key): ?string
    {
        if (!isset($this->cache[$key])) {
            return null;
        }

        // Check if expired
        if (isset($this->timestamps[$key])) {
            $age = time() - $this->timestamps[$key];
            if ($age > $this->ttl) {
                unset($this->cache[$key], $this->timestamps[$key]);
                return null;
            }
        }

        return $this->cache[$key];
    }

    public function set(string $key, string $value): void
    {
        $this->cache[$key] = $value;
        $this->timestamps[$key] = time();
    }
}

