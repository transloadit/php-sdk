<?php

// Answers with the raw request line, for tests with PHP's built-in web server.
$uri = strtok($_SERVER['REQUEST_URI'], '?');
header('Content-Type: application/json');
echo json_encode([
  'ok' => 'OK',
  'request' => $_SERVER['REQUEST_METHOD'] . ' ' . $uri,
  'assembly_url' => 'http://' . $_SERVER['HTTP_HOST'] . $uri,
]);
