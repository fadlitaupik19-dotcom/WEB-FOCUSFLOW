<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Note;
use App\Support\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * NoteController - API catatan milik pengguna yang sedang login.
 *
 * Alamat: backend/api/notes.php
 *   GET          -> semua catatan pengguna ini (terbaru dulu)
 *   POST (JSON)  -> membuat catatan baru {title, content}
 *   PUT  (JSON)  -> mengubah catatan {id, title, content}
 *   DELETE ?id=  -> menghapus satu catatan
 *
 * Semua query dibatasi user_id dari session.
 */
class NoteController extends Controller
{
    /** Semua aksi API catatan (dipanggil sesuai metode HTTP request). */
    public function handle(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Anda harus login terlebih dahulu.'], 401);
        }

        switch ($request->method()) {
            case 'GET':
                $notes = $user->notes()
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn (Note $note) => $this->noteToArray($note))
                    ->values();
                return response()->json(['success' => true, 'data' => $notes]);

            case 'POST':
                $input = $this->validateNoteInput($request->json()->all());
                if ($input instanceof \Illuminate\Http\JsonResponse) {
                    return $input;
                }
                [$title, $content] = $input;
                $note = $user->notes()->create(['title' => $title, 'content' => $content]);
                return response()->json([
                    'success' => true,
                    'message' => 'Catatan berhasil disimpan.',
                    'data' => $this->noteToArray($note->fresh()),
                ], 201);

            case 'PUT':
                $data = $request->json()->all();
                $input = $this->validateNoteInput($data);
                if ($input instanceof \Illuminate\Http\JsonResponse) {
                    return $input;
                }
                [$title, $content] = $input;
                $id = Validation::requestId($data);
                $note = $id > 0 ? $user->notes()->find($id) : null;
                if ($note === null) {
                    return response()->json(['success' => false, 'error' => 'Catatan tidak ditemukan.'], 404);
                }
                $note->update(['title' => $title, 'content' => $content]);
                return response()->json([
                    'success' => true,
                    'message' => 'Catatan berhasil diubah.',
                    'data' => $this->noteToArray($note->fresh()),
                ]);

            case 'DELETE':
                $id = (int) $request->query('id', 0);
                $note = $id > 0 ? $user->notes()->find($id) : null;
                if ($note === null) {
                    return response()->json(['success' => false, 'error' => 'Catatan tidak ditemukan.'], 404);
                }
                $note->delete();
                return response()->json(['success' => true, 'message' => 'Catatan berhasil dihapus.']);

            default:
                return response()->json(['success' => false, 'error' => 'Metode tidak digunakan.'], 405);
        }
    }

    /** Mengubah model catatan menjadi format yang dipakai JavaScript frontend. */
    private function noteToArray(Note $note): array
    {
        return [
            'id' => (int) $note->id,
            'title' => $note->title ?? '',
            'content' => $note->content ?? '',
            'created_at' => $note->created_at ? $note->created_at->format('Y-m-d H:i:s') : '',
            'updated_at' => $note->updated_at ? $note->updated_at->format('Y-m-d H:i:s') : '',
        ];
    }

    /**
     * Memvalidasi title & content dari body JSON.
     * Mengembalikan [title, content]; gagal validasi langsung menjawab error.
     */
    private function validateNoteInput(array $data)
    {
        $title = Validation::cleanText($data, 'title', 255);
        $content = Validation::cleanText($data, 'content', 10000);
        if ($title === null || $content === null) {
            return response()->json(['success' => false, 'error' => 'Judul maksimal 255 karakter dan isi maksimal 10000 karakter.'], 400);
        }
        if ($content === '') {
            return response()->json(['success' => false, 'error' => 'Isi catatan wajib diisi.'], 400);
        }
        return [$title, $content];
    }
}
