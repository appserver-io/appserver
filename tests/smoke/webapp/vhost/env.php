<?php
echo json_encode(['env' => $_SERVER['SMOKE_VARIABLE'] ?? null, 'sapi' => PHP_SAPI, 'post' => $_POST, 'files' => array_map(fn ($f) => [$f['name'], $f['size']], $_FILES), 'get' => $_GET, 'method' => $_SERVER['REQUEST_METHOD']]);
