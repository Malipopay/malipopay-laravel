<?php

// Stands in for Malipopay in the tests: writes down every request, and answers
// with the two words in the "answer" file: the HTTP status and the payment's status.
$dir = getenv('STUB_DIR');
file_put_contents("$dir/seen", json_encode([
    'call' => $_SERVER['REQUEST_METHOD'].' '.$_SERVER['REQUEST_URI'],
    'body' => json_decode(file_get_contents('php://input'), true),
])."\n", FILE_APPEND);
[$status, $payment] = explode(' ', @file_get_contents("$dir/answer") ?: '200 PENDING');
http_response_code((int) $status);
header('Content-Type: application/json');
echo json_encode(['success' => true, 'message' => 'stub', 'data' => [
    'reference' => 'ML00001', 'status' => $payment, 'amount' => 45000, 'link' => 'https://example.test/abc',
]]);
