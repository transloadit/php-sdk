<?php

// Only for the web server that the tests start, in case this folder is public somewhere.
if (PHP_SAPI !== 'cli-server' || !getenv('RATE_LIMIT_TEST_LOG')) {
  exit;
}

// Logs each request to a file and sends the next of the `answers`, for tests with PHP's built-in web server.
$files = array_map(function ($file) {
  return file_get_contents($file['tmp_name']);
}, $_FILES);
$log = getenv('RATE_LIMIT_TEST_LOG');
file_put_contents($log, json_encode(['fields' => $_POST, 'files' => $files]) . "\n", FILE_APPEND);
$answers = json_decode($_GET['answers'], true);
[$status, $body] = $answers[count(file($log)) - 1] ?? end($answers);
http_response_code($status);
header('Content-Type: text/plain');
echo is_string($body) ? $body : json_encode($body);
