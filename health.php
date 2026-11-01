<?php
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'status' => 'ok',
    'service' => 'fixmycity',
    'time' => gmdate('c'),
], JSON_UNESCAPED_SLASHES);
