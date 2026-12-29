<?php

// answers the requests, that are sent through the proxy module
header('X-Backend: smoke');
header('Content-Type: application/json');
echo json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'uri' => $_SERVER['REQUEST_URI'], 'body' => file_get_contents('php://input'), 'for' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null, 'padding' => str_repeat('x', 100000)]);
