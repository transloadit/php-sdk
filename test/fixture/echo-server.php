<?php

// Answers with the raw request, for tests with PHP's built-in web server.
$uri = strtok($_SERVER['REQUEST_URI'], '?');
header('Content-Type: application/json');
echo json_encode([
  'ok' => 'OK',
  'request' => $_SERVER['REQUEST_METHOD'] . ' ' . $uri,
  'query' => $_SERVER['QUERY_STRING'] ?? '',
  'body' => file_get_contents('php://input'),
  'assembly_url' => 'http://' . $_SERVER['HTTP_HOST'] . $uri,
]);
