<?php

// Answers with the raw request, for tests with PHP's built-in web server.
$uri = strtok($_SERVER['REQUEST_URI'], '?');
header('Content-Type: application/json');
if ($uri === '/rate-limit/assemblies') {
  http_response_code(413);
  echo json_encode(['error' => 'RATE_LIMIT_REACHED', 'message' => 'Request limit reached']);
  return;
}
if ($uri === '/no-url/assemblies') {
  echo json_encode(['ok' => 'OK']);
  return;
}
echo json_encode([
  'ok' => 'OK',
  'request' => $_SERVER['REQUEST_METHOD'] . ' ' . $uri,
  'query' => $_SERVER['QUERY_STRING'] ?? '',
  'body' => file_get_contents('php://input'),
  'assembly_url' => 'http://' . $_SERVER['HTTP_HOST'] . $uri,
]);
