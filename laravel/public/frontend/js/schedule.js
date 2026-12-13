// schedule.js - Logika halaman Jadwal
// Mengelola jadwal kegiatan: tambah, edit, hapus, kategori, dan deskripsi.
// Data utama disimpan di database lewat API PHP (backend/api/schedules.php)
// memakai session login, jadi jadwal hanya terlihat oleh pemiliknya.
// Bila server PHP tidak aktif, data tetap disimpan di localStorage browser.
let scheduleData = (JSON.parse(localStorage.getItem("focusflowSchedules")) || []).map(normalizeSchedule);
let editingIndex = null; // null = mode tambah, angka = index jadwal yang sedang diedit
let apiAvailable = false; // true bila API PHP berhasil dihubungi saat halaman dimuat
const API_URL = "../../backend/api/schedules.php";

let scheduleList = document.getElementById("scheduleList");
let scheduleForm = document.getElementById("scheduleForm");
let scheduleSubmit = document.getElementById("scheduleSubmit");
let cancelScheduleEdit = document.getElementById("cancelScheduleEdit");
let scheduleSearchInput = document.getElementById("scheduleSearch");
let scheduleFilterCategoryInput = document.getElementById("scheduleFilterCategory");

// Label waktu pengingat dalam Bahasa Indonesia.
function reminderLabel(minutes) {
    return { 0: "Saat mulai", 15: "15 menit sebelum mulai", 30: "30 menit sebelum mulai", 60: "1 jam sebelum mulai", 1440: "1 hari sebelum mulai" }[minutes] || "";
}

// Menyegarkan panel pengingat (reminder.js) setelah data jadwal berubah.
function refreshReminders() {
    if (window.FocusFlowReminder) window.FocusFlowReminder.refresh();
}

// Menyamakan bentuk data dari server/penyimpanan lama dengan yang dipakai halaman ini.
function normalizeSchedule(item) {
    return {
        id: item.id,
        title: item.title || "",
        category: item.category || "",
        description: item.description || "",
        date: item.date || item.schedule_date || "",
        time: item.time ? String(item.time).slice(0, 5) : (item.schedule_time ? String(item.schedule_time).slice(0, 5) : ""),
        reminder_minutes: (item.reminder_minutes === null || item.reminder_minutes === undefined || item.reminder_minutes === "") ? null : Number(item.reminder_minutes)
    };
}

// Mengamankan teks pengguna sebelum ditampilkan sebagai HTML.
function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
        return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
}

// Menyimpan jadwal ke localStorage (cadangan bila server PHP mati).
function saveSchedulesToLocal() { localStorage.setItem("focusflowSchedules", JSON.stringify(scheduleData)); }

// Bila server menjawab 401, berarti sesi login habis: kembali ke halaman login.
function redirectIfUnauthorized(response) {
    if (response && response.status === 401) { window.location.href = "../login.html"; return true; }
    return false;
}

// Bentuk data yang dikirim ke API PHP saat tambah/ubah jadwal.
function schedulePayload(item) {
    return { id: item.id, title: item.title, category: item.category, description: item.description, date: item.date, time: item.time, reminder_minutes: item.reminder_minutes };
}

// Memuat ulang semua jadwal dari server (dipakai untuk membatalkan tampilan
// optimistis bila server menolak perubahan). Hasilnya selalu null.
async function refreshSchedulesFromServer() {
    try {
        const response = await fetch(API_URL);
        if (redirectIfUnauthorized(response)) return null;
        if (!response.ok) return null;
        const payload = await response.json();
        if (Array.isArray(payload.data)) {
            scheduleData = payload.data.map(normalizeSchedule);
            saveSchedulesToLocal(); showSchedules(); refreshReminders();
        }
    } catch (error) { /* Server mati: daftar lokal tetap dipakai. */ }
    return null;
}

// Menambah jadwal baru ke database; mengembalikan data dari server bila berhasil.
async function createScheduleOnServer(item) {
    if (!apiAvailable) return item;
    try {
        const response = await fetch(API_URL, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(schedulePayload(item)) });
        if (redirectIfUnauthorized(response)) return item;
        const payload = await response.json().catch(function () { return null; });
        if (!response.ok) {
            alert("Gagal menyimpan jadwal: " + ((payload && payload.error) || "silakan periksa kembali isian formulir."));
            return refreshSchedulesFromServer();
        }
        return normalizeSchedule((payload && payload.data) || item);
    } catch (error) { apiAvailable = false; return item; } // Server mati di tengah jalan: tetap tersimpan lokal.
}

// Mengubah jadwal di database; mengembalikan data dari server bila berhasil.
async function updateScheduleOnServer(item) {
    if (!apiAvailable || typeof item.id !== "number") return item;
    try {
        const response = await fetch(API_URL, { method: "PUT", headers: { "Content-Type": "application/json" }, body: JSON.stringify(schedulePayload(item)) });
        if (redirectIfUnauthorized(response)) return item;
        const payload = await response.json().catch(function () { return null; });
        if (!response.ok) {
            alert("Gagal mengubah jadwal: " + ((payload && payload.error) || "silakan coba lagi."));
            return refreshSchedulesFromServer();
        }
        return normalizeSchedule((payload && payload.data) || item);
    } catch (error) { apiAvailable = false; return item; }
}

// Menghapus jadwal di database (dipanggil setelah data lokal dihapus).
function deleteScheduleOnServer(id) {
    if (!apiAvailable || typeof id !== "number") return;
    fetch(API_URL + "?id=" + id, { method: "DELETE" })
        .then(function (response) { redirectIfUnauthorized(response); })
        .catch(function () { apiAvailable = false; });
}

// Menampilkan daftar jadwal (sesuai pencarian/filter), urut tanggal terdekat.
function showSchedules() {
    scheduleList.innerHTML = "";
    let keyword = scheduleSearchInput.value.trim().toLowerCase();
    let categoryFilter = scheduleFilterCategoryInput.value;
    let filtered = scheduleData.filter(function (item) {
        if (keyword) {
            let haystack = (item.title + " " + item.description + " " + item.category).toLowerCase();
            if (haystack.indexOf(keyword) === -1) return false;
        }
        if (categoryFilter && item.category !== categoryFilter) return false;
        return true;
    });
    if (scheduleData.length == 0) { scheduleList.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-calendar"/></svg></span><strong>Belum ada jadwal</strong><p>Gunakan formulir di atas untuk menambahkan jadwal.</p></div>'; return; }
    if (filtered.length == 0) { scheduleList.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-calendar"/></svg></span><strong>Tidak ada jadwal yang cocok</strong><p>Ubah kata kunci atau kategori — atau tekan Reset filter.</p></div>'; return; }
    filtered.sort((a, b) => (a.date + a.time).localeCompare(b.date + b.time));
    filtered.forEach((item) => {
        let index = scheduleData.indexOf(item);
        let categoryText = item.category ? " • " + escapeHtml(item.category) : "";
        let reminderText = item.reminder_minutes !== null && item.reminder_minutes !== undefined ? " • 🔔 " + reminderLabel(item.reminder_minutes) : "";
        let descriptionText = item.description ? `<small>${escapeHtml(item.description)}</small>` : "";
        scheduleList.innerHTML += `<div class="task-item"><span><svg class="icon" aria-hidden="true"><use href="#i-calendar"/></svg></span><div class="item-text"><strong>${escapeHtml(item.title)}</strong><small>${item.date} • ${item.time}${categoryText}${reminderText}</small>${descriptionText}</div><button class="edit-button" onclick="editSchedule(${index})" title="Edit jadwal">✎</button><button class="delete-button" onclick="deleteSchedule(${index})" title="Hapus jadwal">×</button></div>`;
    });
}

// Memuat satu jadwal ke formulir untuk diedit.
function editSchedule(index) {
    let item = scheduleData[index];
    editingIndex = index;
    document.getElementById("scheduleTitle").value = item.title;
    document.getElementById("scheduleDate").value = item.date;
    document.getElementById("scheduleTime").value = item.time;
    document.getElementById("scheduleCategory").value = item.category || "Pelajaran";
    document.getElementById("scheduleReminder").value = (item.reminder_minutes === null || item.reminder_minutes === undefined) ? "" : String(item.reminder_minutes);
    document.getElementById("scheduleDescription").value = item.description || "";
    scheduleSubmit.textContent = "Simpan perubahan";
    cancelScheduleEdit.hidden = false;
    document.getElementById("scheduleTitle").focus();
}

// Keluar dari mode edit dan mengembalikan formulir seperti semula.
function resetScheduleForm() {
    editingIndex = null;
    scheduleForm.reset();
    scheduleSubmit.textContent = "Tambah jadwal";
    cancelScheduleEdit.hidden = true;
}
cancelScheduleEdit.onclick = resetScheduleForm;

function deleteSchedule(index) {
    let deleted = scheduleData[index];
    scheduleData.splice(index, 1);
    if (editingIndex === index) resetScheduleForm();
    saveSchedulesToLocal(); showSchedules(); refreshReminders();
    deleteScheduleOnServer(deleted.id);
}

// Kirim formulir: tambah jadwal baru, atau simpan perubahan bila sedang mengedit.
scheduleForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    let reminderValue = document.getElementById("scheduleReminder").value;
    let values = {
        title: document.getElementById("scheduleTitle").value.trim(),
        date: document.getElementById("scheduleDate").value,
        time: document.getElementById("scheduleTime").value,
        category: document.getElementById("scheduleCategory").value,
        reminder_minutes: reminderValue === "" ? null : Number(reminderValue),
        description: document.getElementById("scheduleDescription").value.trim()
    };

    if (editingIndex !== null) {
        let item = Object.assign({}, scheduleData[editingIndex], values);
        let originalIndex = editingIndex;
        scheduleData[editingIndex] = item;
        resetScheduleForm();
        saveSchedulesToLocal(); showSchedules();
        let updated = await updateScheduleOnServer(item);
        if (updated !== null && scheduleData[originalIndex]) scheduleData[originalIndex] = updated;
    } else {
        let item = Object.assign({}, values, { id: apiAvailable ? null : "local-" + Date.now() });
        scheduleData.push(item);
        let newIndex = scheduleData.indexOf(item);
        resetScheduleForm();
        saveSchedulesToLocal(); showSchedules();
        let created = await createScheduleOnServer(item);
        if (created !== null && newIndex >= 0 && scheduleData[newIndex]) scheduleData[newIndex] = created;
    }
    saveSchedulesToLocal(); showSchedules(); refreshReminders();
});

// Pencarian dan filter kategori langsung diterapkan saat diubah.
scheduleSearchInput.addEventListener("input", showSchedules);
scheduleFilterCategoryInput.onchange = showSchedules;
document.getElementById("resetScheduleFilter").onclick = function () {
    scheduleSearchInput.value = "";
    scheduleFilterCategoryInput.value = "";
    showSchedules();
};

// Memuat jadwal dari API PHP (data milik pengguna yang login).
// Bila API tidak bisa dihubungi, daftar dari localStorage tetap dipakai.
async function loadSchedules() {
    try {
        const response = await fetch(API_URL);
        if (redirectIfUnauthorized(response)) return;
        if (!response.ok) return;
        const payload = await response.json();
        const serverSchedules = payload.data;
        if (Array.isArray(serverSchedules)) {
            apiAvailable = true;
            scheduleData = serverSchedules.map(normalizeSchedule);
            saveSchedulesToLocal();
            showSchedules();
        }
    } catch (error) { /* Server PHP tidak aktif: pakai localStorage. */ }
}
showSchedules();
loadSchedules();
