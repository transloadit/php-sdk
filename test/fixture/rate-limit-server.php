<?php

// Logs each request to the file in `log` and sends the next of the `answers`, for tests with PHP's built-in web server.
$files = array_map(function ($file) {
  return file_get_contents($file['tmp_name']);
}, $_FILES);
file_put_contents($_GET['log'], json_encode(['fields' => $_POST, 'files' => $files]) . "\n", FILE_APPEND);
$answers = json_decode($_GET['answers'], true);
[$status, $body] = $answers[count(file($_GET['log'])) - 1] ?? end($answers);
http_response_code($status);
echo is_string($body) ? $body : json_encode($body);
