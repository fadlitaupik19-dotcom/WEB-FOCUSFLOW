<?php
// notes.php - API catatan milik pengguna yang sedang login
//
// Alamat: backend/api/notes.php
//   GET          -> semua catatan pengguna ini (terbaru dulu)
//   POST (JSON)  -> membuat catatan baru {title, content}
//   PUT  (JSON)  -> mengubah catatan {id, title, content}
//   DELETE ?id=  -> menghapus satu catatan
//
// Sebelumnya catatan hanya disimpan di localStorage browser. Sekarang
// catatan disimpan di database per pengguna supaya ikut tercatat dalam
// backup FocusFlow dan bisa dibuka dari perangkat/browser mana pun.
// Semua query dibatasi user_id dari session.

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/validation.php';
require_once __DIR__ . '/../config/error_handler.php';
registerErrorHandling('API Catatan');

header('Content-Type: application/json; charset=utf-8');

// Mengirim jawaban JSON dengan kode status tertentu.
function sendJson($status, $data)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Membaca body request sebagai JSON (dipakai POST dan PUT).
function readJsonBody()
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

// Mengubah baris catatan menjadi format yang dipakai JavaScript frontend.
function noteToArray($row)
{
    return [
        'id' => (int) $row['id'],
        'title' => $row['title'] ?? '',
        'content' => $row['content'] ?? '',
        'created_at' => $row['created_at'] ?? '',
        'updated_at' => $row['updated_at'] ?? '',
    ];
}

// Mengambil satu catatan milik pengguna ini; null bila tidak ada / bukan miliknya.
function findNote($pdo, $userId, $noteId)
{
    $stmt = $pdo->prepare('SELECT * FROM notes WHERE id = :id AND user_id = :user_id');
    $stmt->execute(['id' => $noteId, 'user_id' => $userId]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

// Memvalidasi title & content dari body JSON.
// Mengembalikan [title, content]; gagal validasi langsung menjawab error.
function validateNoteInput($data)
{
    $title = cleanTextValue($data, 'title', 255);
    $content = cleanTextValue($data, 'content', 10000);
    if ($title === null || $content === null) {
        sendJson(400, ['success' => false, 'error' => 'Judul maksimal 255 karakter dan isi maksimal 10000 karakter.']);
    }
    if ($content === '') {
        sendJson(400, ['success' => false, 'error' => 'Isi catatan wajib diisi.']);
    }
    return [$title, $content];
}

// Harus login dulu (status login ada di PHP Session).
$user = currentUser();
if ($user === null) {
    sendJson(401, ['success' => false, 'error' => 'Anda harus login terlebih dahulu.']);
}

$method = $_SERVER['REQUEST_METHOD'];
$pdo = getConnection();

try {
    if ($method === 'GET') {
        $stmt = $pdo->prepare('SELECT * FROM notes WHERE user_id = :user_id ORDER BY created_at DESC, id DESC');
        $stmt->execute(['user_id' => $user['id']]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) $result[] = noteToArray($row);
        sendJson(200, ['success' => true, 'data' => $result]);

    } elseif ($method === 'POST') {
        list($title, $content) = validateNoteInput(readJsonBody());
        $stmt = $pdo->prepare('INSERT INTO notes (user_id, title, content) VALUES (:user_id, :title, :content)');
        $stmt->execute(['user_id' => $user['id'], 'title' => $title, 'content' => $content]);
        $note = findNote($pdo, $user['id'], (int) $pdo->lastInsertId());
        sendJson(201, ['success' => true, 'message' => 'Catatan berhasil disimpan.', 'data' => noteToArray($note)]);

    } elseif ($method === 'PUT') {
        $data = readJsonBody();
        list($title, $content) = validateNoteInput($data);
        $note = findNote($pdo, $user['id'], requestId($data));
        if ($note === null) sendJson(404, ['success' => false, 'error' => 'Catatan tidak ditemukan.']);
        $stmt = $pdo->prepare('UPDATE notes SET title = :title, content = :content WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['title' => $title, 'content' => $content, 'id' => $note['id'], 'user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Catatan berhasil diubah.', 'data' => noteToArray(findNote($pdo, $user['id'], $note['id']))]);

    } elseif ($method === 'DELETE') {
        $note = findNote($pdo, $user['id'], (int) ($_GET['id'] ?? 0));
        if ($note === null) sendJson(404, ['success' => false, 'error' => 'Catatan tidak ditemukan.']);
        $stmt = $pdo->prepare('DELETE FROM notes WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $note['id'], 'user_id' => $user['id']]);
        sendJson(200, ['success' => true, 'message' => 'Catatan berhasil dihapus.']);

    } else {
        sendJson(405, ['success' => false, 'error' => 'Metode tidak digunakan.']);
    }
} catch (PDOException $e) {
    logError('API Catatan', $e);
    sendJson(500, ['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
}
