<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/DataProvider.php';
require_once __DIR__ . '/PlaceholderResolver.php';
require_once __DIR__ . '/ProgressiveResolver.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: no-cache, must-revalidate');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    // Get placeholder IDs from query parameter
    $idsParam = $_GET['ids'] ?? '';
    
    if (empty($idsParam)) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing ids parameter']);
        exit;
    }

    // Parse comma-separated IDs
    $placeholderIds = array_map('trim', explode(',', $idsParam));
    $placeholderIds = array_filter($placeholderIds, function($id) {
        return !empty($id);
    });

    if (empty($placeholderIds)) {
        http_response_code(400);
        echo json_encode(['error' => 'No valid placeholder IDs provided']);
        exit;
    }

    // Limit to prevent abuse
    if (count($placeholderIds) > 1000) {
        http_response_code(400);
        echo json_encode(['error' => 'Too many placeholders requested (max 1000)']);
        exit;
    }

    // Get timeout parameter (optional, default 500ms for progressive loading)
    $timeoutMs = isset($_GET['timeout']) ? (int)$_GET['timeout'] : null;
    $progressive = isset($_GET['progressive']) && $_GET['progressive'] === '1';

    // Load configuration
    $config = require __DIR__ . '/config.php';

    // Initialize data provider
    $dataProvider = new DataProvider($config, true);

    // Log request
    error_log(sprintf(
        "[API] Resolving %d placeholders: %s (progressive: %s, timeout: %s)",
        count($placeholderIds),
        implode(', ', array_slice($placeholderIds, 0, 10)) . (count($placeholderIds) > 10 ? '...' : ''),
        $progressive ? 'yes' : 'no',
        $timeoutMs !== null ? $timeoutMs . 'ms' : 'none'
    ));

    $startTime = microtime(true);

    // Use progressive resolver if timeout is specified or progressive mode is enabled
    if ($progressive || $timeoutMs !== null) {
        $resolver = new ProgressiveResolver($dataProvider, $config);
        $timeout = $timeoutMs ?? 500; // Default 500ms timeout
        
        $result = $resolver->resolveWithTimeout($placeholderIds, $timeout);
        
        $endTime = microtime(true);
        $duration = round(($endTime - $startTime) * 1000, 2);
        
        error_log(sprintf(
            "[API] Progressive resolution: %d resolved, %d pending in %sms",
            count($result['resolved']),
            count($result['pending']),
            $duration
        ));
        
        // Return progressive response
        echo json_encode([
            'resolved' => $result['resolved'],
            'pending' => $result['pending'],
            'duration_ms' => $duration
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } else {
        // Standard resolver (waits for all)
        $resolver = new PlaceholderResolver($dataProvider, $config);
        
        // Resolve placeholders
        $resolved = $resolver->resolveBatch($placeholderIds);
        
        $endTime = microtime(true);
        $duration = round(($endTime - $startTime) * 1000, 2);
        
        error_log(sprintf("[API] Resolved %d placeholders in %sms", count($resolved), $duration));
        
        // Return results
        echo json_encode($resolved, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

} catch (Exception $e) {
    error_log("[API] Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ]);
}

