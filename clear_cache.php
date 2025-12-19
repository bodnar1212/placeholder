<?php

require_once __DIR__ . '/config.php';

$config = require __DIR__ . '/config.php';
$redisConfig = $config['redis'] ?? [];

try {
    $redis = new Redis();
    $connected = $redis->connect(
        $redisConfig['host'] ?? 'localhost',
        $redisConfig['port'] ?? 6379,
        $redisConfig['timeout'] ?? 2.0
    );
    
    if ($connected) {
        // Get all keys matching the pattern
        $keys = $redis->keys("placeholder:*");
        
        if (empty($keys)) {
            echo "Cache is already empty.\n";
        } else {
            // Delete all matching keys
            $deleted = 0;
            foreach ($keys as $key) {
                if ($redis->del($key)) {
                    $deleted++;
                }
            }
            echo "Cleared {$deleted} cache entries.\n";
        }
    } else {
        echo "Could not connect to Redis. Cache may be using in-memory storage.\n";
        echo "To clear in-memory cache, restart the PHP container.\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Cache may be using in-memory storage. Restart the PHP container to clear it.\n";
}

