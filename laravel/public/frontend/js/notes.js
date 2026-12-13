// notes.js - Logika halaman Catatan & Brain Dump
// Catatan disimpan di database lewat backend/api/notes.php (per pengguna),
// dengan localStorage sebagai cadangan/cache. Catatan lama yang hanya ada
// di browser ini dimigrasikan sekali ke database saat pertama dimuat.
// Menangani: tampilkan daftar, tambah catatan, dan hapus catatan.
const NOTES_API = "../../backend/api/notes.php";
let noteData = JSON.parse(localStorage.getItem("focusflowNotes")) || [];
let notesList = document.getElementById("notesList");
let apiAvailable = true; // Berubah jadi false bila server PHP mati di tengah jalan.

// Mengamankan teks pengguna sebelum ditampilkan sebagai HTML.
function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
        return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
}

// Bila server menjawab 401, sesi login habis: kembali ke halaman login.
function redirectIfUnauthorized(response) {
    if (response && response.status === 401) { window.location.href = "../login.html"; return true; }
    return false;
}

// Menyimpan catatan ke localStorage sebagai cadangan tampilan.
function saveNotesToLocal() { localStorage.setItem("focusflowNotes", JSON.stringify(noteData)); }

// Menyamakan bentuk data dari server/penyimpanan lama.
function normalizeNote(note) {
    return {
        id: note.id,
        title: note.title || "",
        content: note.content || "",
        created_at: note.created_at || "",
        date: note.date || ""
    };
}

// Tanggal catatan dalam Bahasa Indonesia.
function noteDateText(note) {
    if (note.date && !note.created_at) return note.date; // Data lama localStorage.
    if (!note.created_at) return "";
    let date = new Date(String(note.created_at).replace(" ", "T"));
    return isNaN(date.getTime()) ? String(note.created_at) : date.toLocaleDateString("id-ID", { day: "numeric", month: "long", year: "numeric" });
}

// Menampilkan semua catatan (catatan terbaru disimpan di urutan pertama).
function showNotes() {
    notesList.innerHTML = "";
    if (noteData.length == 0) { notesList.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-notes"/></svg></span><strong>Belum ada catatan</strong><p>Tuliskan ide pertamamu di formulir atas.</p></div>'; return; }
    noteData.forEach((note, index) => {
        notesList.innerHTML += `<div class="note-card"><h3>${escapeHtml(note.title || "Catatan")}</h3><small>${escapeHtml(noteDateText(note))}</small><p>${escapeHtml(note.content)}</p><button class="button button-light" onclick="deleteNote(${index})">Hapus</button></div>`;
    });
}

// Menambah catatan ke database; mengembalikan data dari server bila berhasil.
async function createNoteOnServer(note) {
    if (!apiAvailable) return note;
    try {
        const response = await fetch(NOTES_API, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ title: note.title, content: note.content }) });
        if (redirectIfUnauthorized(response)) return note;
        const payload = await response.json().catch(function () { return null; });
        if (!response.ok) {
            alert("Gagal menyimpan catatan: " + ((payload && payload.error) || "silakan coba lagi."));
            return null; // Pemanggil memuat ulang daftar dari server.
        }
        return normalizeNote((payload && payload.data) || note);
    } catch (error) { apiAvailable = false; return note; } // Server mati: tetap tersimpan lokal.
}

// Menghapus catatan di database.
async function deleteNoteOnServer(id) {
    if (!apiAvailable || typeof id !== "number") return;
    try {
        const response = await fetch(NOTES_API + "?id=" + id, { method: "DELETE" });
        redirectIfUnauthorized(response);
    } catch (error) { apiAvailable = false; }
}

function deleteNote(index) {
    let deleted = noteData[index];
    noteData.splice(index, 1);
    saveNotesToLocal(); showNotes();
    deleteNoteOnServer(deleted.id);
}

// Kirim formulir: tambah catatan baru di urutan pertama.
document.getElementById("noteForm").addEventListener("submit", async function (event) {
    event.preventDefault();
    let note = { id: apiAvailable ? null : "local-" + Date.now(), title: document.getElementById("noteTitle").value.trim(), content: document.getElementById("noteContent").value.trim(), created_at: "" };
    noteData.unshift(note);
    let newIndex = noteData.indexOf(note);
    this.reset();
    saveNotesToLocal(); showNotes();
    let created = await createNoteOnServer(note);
    if (created === null) { loadNotes(); return; } // Server menolak: kembalikan tampilan ke data server.
    if (newIndex >= 0 && noteData[newIndex]) noteData[newIndex] = created;
    saveNotesToLocal(); showNotes();
});

// Memuat catatan dari API PHP. Catatan lama yang hanya ada di localStorage
// (dari versi sebelum database) dikirim sekali sebagai data awal.
async function loadNotes() {
    try {
        const response = await fetch(NOTES_API);
        if (redirectIfUnauthorized(response)) return;
        if (response.ok) {
            const payload = await response.json();
            let serverNotes = Array.isArray(payload.data) ? payload.data.map(normalizeNote) : [];
            let localOnly = noteData.filter(function (n) { return typeof n.id !== "number" && n.content; });
            if (localOnly.length > 0) {
                for (const oldNote of localOnly) { await createNoteOnServer(oldNote); }
                const retry = await fetch(NOTES_API).then(function (r) { return r.json(); }).catch(function () { return null; });
                if (retry && Array.isArray(retry.data)) serverNotes = retry.data.map(normalizeNote);
            }
            noteData = serverNotes;
            apiAvailable = true;
            saveNotesToLocal();
        }
    } catch (error) { apiAvailable = false; /* Server tidak aktif: pakai localStorage. */ }
    showNotes();
}
loadNotes();
