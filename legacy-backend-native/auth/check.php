<?php
// check.php - Mengecek status login dari PHP Session (dipakai JavaScript dasbor)
//
// Jawaban JSON (format sama dengan endpoint API lain):
//   sudah login : 200 {"success":true,  "loggedIn":true,  "user":{...}}
//   belum login : 401 {"success":false, "loggedIn":false, "error":"..."}

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('Cek Sesi');

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();

if ($user === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'loggedIn' => false, 'error' => 'Anda belum login.']);
    exit;
}

echo json_encode(['success' => true, 'loggedIn' => true, 'user' => $user]);
