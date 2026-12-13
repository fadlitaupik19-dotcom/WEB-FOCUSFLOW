// data.js - Logika halaman Data & Backup
// Bagian Export: menyusun alamat backend/api/export.php dari pilihan
// jenis data dan rentang tanggal, lalu memicu unduhan berkas.
// Bagian Backup & Restore: unduh berkas JSON dari backend/api/backup.php,
// lalu unggah berkas itu kembali (dengan konfirmasi) untuk restore.
const EXPORT_API = "../../backend/api/export.php";
const BACKUP_API = "../../backend/api/backup.php";

// Tanggal format YYYY-MM-DD dari objek Date lokal.
function dataDateText(date) {
    let month = String(date.getMonth() + 1).padStart(2, "0");
    let day = String(date.getDate()).padStart(2, "0");
    return date.getFullYear() + "-" + month + "-" + day;
}

// Bawaan formulir: 30 hari terakhir sampai hari ini.
function setDefaultExportDates() {
    let end = new Date();
    let start = new Date(Date.now() - 29 * 86400000);
    document.getElementById("exportStart").value = dataDateText(start);
    document.getElementById("exportEnd").value = dataDateText(end);
}

// Menampilkan pesan pada formulir ekspor.
function showExportMessage(text, isError) {
    let message = document.getElementById("exportMessage");
    message.textContent = text;
    message.className = "message " + (isError ? "error" : "success");
}

// Kirim formulir ekspor: periksa tanggal di browser, lalu unduh dari server.
document.getElementById("exportForm").addEventListener("submit", function (event) {
    event.preventDefault();
    let type = document.getElementById("exportType").value;
    let start = document.getElementById("exportStart").value;
    let end = document.getElementById("exportEnd").value;
    if (start && end && start > end) {
        showExportMessage("Tanggal mulai harus sebelum tanggal akhir.", true);
        return;
    }
    let params = new URLSearchParams({ type: type });
    if (start) params.set("start", start);
    if (end) params.set("end", end);
    let link = document.createElement("a");
    link.href = EXPORT_API + "?" + params.toString();
    document.body.appendChild(link);
    link.click();
    link.remove();
    showExportMessage("Berkas mulai diunduh. Bila tidak muncul, periksa folder unduhan browsermu.", false);
});

setDefaultExportDates();

// ---------------- Backup & Restore ----------------

// Menampilkan pesan pada bagian backup/restore.
function showBackupMessage(text, isError) {
    let message = document.getElementById("backupMessage");
    message.textContent = text;
    message.className = "message " + (isError ? "error" : "success");
}

// Tombol unduh backup: memicu unduhan JSON dari server.
document.getElementById("downloadBackupBtn").onclick = function () {
    let link = document.createElement("a");
    link.href = BACKUP_API + "?action=download";
    document.body.appendChild(link);
    link.click();
    link.remove();
    showBackupMessage("Berkas backup mulai diunduh. Simpan baik-baik — berkas ini bisa dipakai untuk restore nanti.", false);
};

// Formulir restore: wajib berkas dipilih dan dikonfirmasi dulu,
// karena data saat ini akan digantikan oleh isi berkas.
document.getElementById("restoreForm").addEventListener("submit", async function (event) {
    event.preventDefault();
    let input = document.getElementById("restoreFileInput");
    if (!input.files || !input.files[0]) {
        showBackupMessage("Pilih berkas backup (.json) terlebih dahulu.", true);
        return;
    }
    if (input.files[0].size > 5242880) {
        showBackupMessage("Ukuran berkas maksimal 5 MB.", true);
        return;
    }
    let confirmed = confirm("Restore akan MENGGANTIKAN seluruh tugas, jadwal, catatan, dan riwayat fokusmu saat ini dengan isi berkas ini. Lanjutkan?");
    if (!confirmed) return;

    let formData = new FormData();
    formData.append("backup_file", input.files[0]);
    try {
        const response = await fetch(BACKUP_API + "?action=restore", { method: "POST", body: formData });
        if (response.status === 401) { window.location.href = "../login.html"; return; }
        let payload = await response.json().catch(function () { return null; });
        if (!response.ok || !payload || !payload.success) {
            throw new Error((payload && payload.error) || "Restore gagal.");
        }
        let counts = payload.data || {};
        showBackupMessage("Restore berhasil: " + (counts.tasks || 0) + " tugas, " + (counts.schedules || 0) + " jadwal, " + (counts.notes || 0) + " catatan, " + (counts.focus_sessions || 0) + " sesi fokus. Muat ulang halaman lain untuk melihat data terbaru.", false);
        this.reset();
        // Cache lama di browser tidak boleh dipakai lagi setelah restore.
        localStorage.removeItem("focusflowTasks");
        localStorage.removeItem("focusflowSchedules");
        localStorage.removeItem("focusflowNotes");
        if (window.FocusFlowReminder) window.FocusFlowReminder.refresh();
    } catch (error) {
        showBackupMessage(error.message || "Restore gagal. Data lamamu tidak berubah.", true);
    }
});
