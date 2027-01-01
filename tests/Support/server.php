<?php

// Stands in for Malipopay in the tests: writes down every request, and answers
// with the status in the "answer" file.
$dir = getenv('STUB_DIR');
file_put_contents("$dir/seen", json_encode([
    'call' => $_SERVER['REQUEST_METHOD'].' '.$_SERVER['REQUEST_URI'],
    'body' => json_decode(file_get_contents('php://input'), true),
])."\n", FILE_APPEND);
http_response_code((int) (@file_get_contents("$dir/answer") ?: 200));
header('Content-Type: application/json');
echo json_encode(['success' => true, 'message' => 'stub', 'data' => [
    'reference' => 'ML00001', 'status' => 'PENDING', 'amount' => 45000, 'link' => 'https://example.test/abc',
]]);
