<?php

// Route requests
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestUri = parse_url($requestUri, PHP_URL_PATH);

// Serve API endpoint
if ($requestUri === '/api.php' || strpos($requestUri, '/api.php') === 0) {
    require_once __DIR__ . '/api.php';
    exit;
}

// Serve JavaScript file
if ($requestUri === '/app.js') {
    header('Content-Type: application/javascript');
    readfile(__DIR__ . '/app.js');
    exit;
}

// Serve HTML template (main page)
if ($requestUri === '/' || $requestUri === '/index.php') {
    // Send HTML immediately without any blocking
    header('Content-Type: text/html; charset=utf-8');
    
    // Disable output buffering for minimal TTFB
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Read and output template immediately
    $templatePath = __DIR__ . '/template.html';
    if (file_exists($templatePath)) {
        readfile($templatePath);
    } else {
        http_response_code(404);
        echo '<!DOCTYPE html><html><head><title>Template Not Found</title></head><body><h1>Template file not found</h1></body></html>';
    }
    exit;
}

// 404 for other routes
http_response_code(404);
echo '<!DOCTYPE html><html><head><title>Not Found</title></head><body><h1>404 Not Found</h1></body></html>';

