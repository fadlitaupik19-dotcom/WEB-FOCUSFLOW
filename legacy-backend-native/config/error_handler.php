<?php
// error_handler.php - Penanganan error terpusat untuk endpoint PHP
//
// Prinsipnya:
//   1. Detail error asli (pesan SQL, nama file, baris kode) hanya ditulis
//      ke log server lewat error_log() untuk keperluan debugging.
//   2. Pengguna hanya menerima pesan umum yang mudah dipahami dan tidak
//      membocorkan informasi sensitif database.
//
// Cara pakai di awal file endpoint:
//   require_once __DIR__ . '/../config/error_handler.php';
//   registerErrorHandling('API Tugas');

// Menentukan apakah pemanggil mengharapkan jawaban JSON.
function wantsJsonResponse()
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    return strpos($accept, 'application/json') !== false
        || strpos($script, '/api/') !== false;
}

// Mencatat error ke log server (tidak pernah ditampilkan ke pengguna).
function logError($context, $e)
{
    error_log('[' . $context . '] ' . $e->getMessage()
        . ' di file ' . $e->getFile() . ' baris ' . $e->getLine());
}

// Jawaban 500 generik yang aman: JSON untuk API, teks biasa untuk halaman form.
function respondServerError()
{
    if (!headers_sent()) {
        http_response_code(500);
    }

    if (wantsJsonResponse()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'error' => 'Server bermasalah. Silakan coba lagi nanti.']);
    } else {
        echo 'Maaf, server sedang bermasalah. Silakan coba lagi nanti.';
    }
}

// Memasang handler untuk exception yang tidak tertangkap dan fatal error,
// supaya pengguna tidak pernah melihat stack trace / detail database.
function registerErrorHandling($context)
{
    set_exception_handler(function ($e) use ($context) {
        logError($context, $e);
        respondServerError();
    });

    register_shutdown_function(function () use ($context) {
        $error = error_get_last();
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
        if ($error && in_array($error['type'], $fatalTypes, true)) {
            error_log('[' . $context . '] ' . $error['message']
                . ' di file ' . $error['file'] . ' baris ' . $error['line']);
            if (!headers_sent()) {
                respondServerError();
            }
        }
    });
}
