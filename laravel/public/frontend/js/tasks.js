// tasks.js - Logika halaman Tugas Saya
// Mengelola tugas: tambah, edit, hapus, ubah status, dan filter.
// Data utama disimpan di database lewat API PHP (backend/api/tasks.php)
// memakai session login, jadi tugas hanya terlihat oleh pemiliknya.
// Bila server PHP tidak aktif, data tetap disimpan di localStorage browser.
let taskData = (JSON.parse(localStorage.getItem("focusflowTasks")) || []).map(normalizeTask);
let currentFilter = "all";
let editingIndex = null; // null = mode tambah, angka = index tugas yang sedang diedit
let apiAvailable = false; // true bila API PHP berhasil dihubungi saat halaman dimuat
const API_URL = "../../backend/api/tasks.php";

let taskList = document.getElementById("taskList");
let taskForm = document.getElementById("taskForm");
let taskSubmit = document.getElementById("taskSubmit");
let cancelTaskEdit = document.getElementById("cancelTaskEdit");
let taskRecurrenceInput = document.getElementById("taskRecurrence");
let taskRecurrenceIntervalInput = document.getElementById("taskRecurrenceInterval");
let taskRecurrenceEndInput = document.getElementById("taskRecurrenceEnd");
let taskSearchInput = document.getElementById("taskSearch");
let taskFilterPriorityInput = document.getElementById("taskFilterPriority");
let taskFilterCategoryInput = document.getElementById("taskFilterCategory");
let taskFilterDateInput = document.getElementById("taskFilterDate");

// Nama prioritas dalam Bahasa Indonesia (data lama berbahasa Inggris ikut dipetakan).
function priorityLabel(priority) {
    return { Santai: "Santai", Sedang: "Sedang", Penting: "Penting", Low: "Santai", Medium: "Sedang", High: "Penting" }[priority] || priority;
}

// Label waktu pengingat dalam Bahasa Indonesia.
function reminderLabel(minutes) {
    return { 0: "Saat deadline", 15: "15 menit sebelum deadline", 30: "30 menit sebelum deadline", 60: "1 jam sebelum deadline", 1440: "1 hari sebelum deadline" }[minutes] || "";
}

// Label pengulangan tugas, kosong bila tugas tidak berulang.
function recurrenceLabel(task) {
    let type = task.recurrence_type || "none";
    if (type === "none") return "";
    let label = { daily: "Setiap hari", weekly: "Setiap minggu", monthly: "Setiap bulan", custom: "Setiap " + (task.recurrence_interval || "?") + " hari" }[type] || "";
    return task.recurrence_end_date ? label + " s/d " + task.recurrence_end_date : label;
}

// Menyegarkan panel pengingat (reminder.js) setelah data tugas berubah.
function refreshReminders() {
    if (window.FocusFlowReminder) window.FocusFlowReminder.refresh();
}

// Menampilkan/menyembunyikan kolom interval & tanggal akhir pengulangan.
function updateRecurrenceInputs() {
    let type = taskRecurrenceInput.value;
    taskRecurrenceIntervalInput.hidden = type !== "custom";
    taskRecurrenceEndInput.hidden = type === "none";
}

// Menyamakan bentuk data dari server/penyimpanan lama dengan yang dipakai halaman ini.
function normalizeTask(task) {
    let status = task.status || (task.done ? "Completed" : "Pending");
    return {
        id: task.id,
        name: task.name || "",
        category: task.category || "Pelajaran",
        description: task.description || "",
        priority: priorityLabel(task.priority || "Sedang"),
        date: task.date || task.due_date || "",
        status: status,
        done: status === "Completed",
        reminder_minutes: (task.reminder_minutes === null || task.reminder_minutes === undefined || task.reminder_minutes === "") ? null : Number(task.reminder_minutes),
        recurrence_type: task.recurrence_type || "none",
        recurrence_interval: (task.recurrence_interval === null || task.recurrence_interval === undefined || task.recurrence_interval === "") ? null : Number(task.recurrence_interval),
        recurrence_end_date: task.recurrence_end_date || "",
        series_id: (task.series_id === null || task.series_id === undefined || task.series_id === "") ? null : Number(task.series_id)
    };
}

// Mengamankan teks pengguna sebelum ditampilkan sebagai HTML.
function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
        return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
}

// Nama kelas CSS untuk lencana status ("In Progress" menjadi "InProgress").
function statusClass(status) {
    return String(status).replace(/[^a-zA-Z]/g, "");
}

// Menyimpan tugas ke localStorage (cadangan bila server PHP mati).
function saveTasksToLocal() { localStorage.setItem("focusflowTasks", JSON.stringify(taskData)); }

// Bila server menjawab 401, berarti sesi login habis: kembali ke halaman login.
function redirectIfUnauthorized(response) {
    if (response && response.status === 401) { window.location.href = "../login.html"; return true; }
    return false;
}

// Bentuk data yang dikirim ke API PHP saat tambah/ubah tugas.
function taskPayload(task) {
    return {
        id: task.id, name: task.name, category: task.category, description: task.description,
        priority: task.priority, date: task.date, status: task.status,
        reminder_minutes: task.reminder_minutes,
        recurrence_type: task.recurrence_type || "none",
        recurrence_interval: task.recurrence_interval,
        recurrence_end_date: task.recurrence_end_date || ""
    };
}

// Pesan error dari server (null bila jawaban bukan JSON yang dikenal).
async function readErrorMessage(response) {
    try { let payload = await response.json(); return payload && payload.error ? payload.error : null; } catch (error) { return null; }
}

// Memuat ulang semua tugas dari server (dipakai setelah tugas berulang dibuat
// atau diubah, karena satu aksi bisa memengaruhi beberapa kemunculan).
// Mengembalikan null sebagai penanda bahwa daftar sudah dimuat ulang.
async function refreshTasksFromServer() {
    try {
        const response = await fetch(API_URL);
        if (redirectIfUnauthorized(response)) return null;
        if (!response.ok) return null;
        const payload = await response.json();
        if (Array.isArray(payload.data)) {
            taskData = payload.data.map(normalizeTask);
            saveTasksToLocal(); showTasks(); refreshReminders();
            return null;
        }
    } catch (error) { /* Server mati: daftar lokal tetap dipakai. */ }
    return null;
}

// Menambah tugas baru ke database; mengembalikan data dari server bila berhasil.
// Bila tugas berulang dibuat di server, daftar dimuat ulang dan hasilnya null.
async function createTaskOnServer(task) {
    if (!apiAvailable) return task;
    try {
        const response = await fetch(API_URL, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(taskPayload(task)) });
        if (redirectIfUnauthorized(response)) return task;
        const payload = await response.json().catch(function () { return null; });
        if (!response.ok) {
            alert("Gagal menyimpan tugas: " + ((payload && payload.error) || "silakan periksa kembali isian formulir."));
            return refreshTasksFromServer(); // Kembalikan tampilan ke data server.
        }
        if (payload && Number(payload.generated) > 1) return refreshTasksFromServer();
        return normalizeTask((payload && payload.data) || task);
    } catch (error) { apiAvailable = false; return task; } // Server mati di tengah jalan: tetap tersimpan lokal.
}

// Mengubah tugas di database. Perubahan pola pengulangan juga berlaku untuk
// kemunculan berikutnya, jadi sesudah berhasil daftar dimuat ulang dari server.
async function updateTaskOnServer(task) {
    if (!apiAvailable || typeof task.id !== "number") return task;
    try {
        const response = await fetch(API_URL, { method: "PUT", headers: { "Content-Type": "application/json" }, body: JSON.stringify(taskPayload(task)) });
        if (redirectIfUnauthorized(response)) return task;
        const payload = await response.json().catch(function () { return null; });
        if (!response.ok) {
            alert("Gagal mengubah tugas: " + ((payload && payload.error) || "silakan coba lagi."));
            return refreshTasksFromServer();
        }
        let refreshed = await refreshTasksFromServer();
        return refreshed === null ? null : normalizeTask((payload && payload.data) || task);
    } catch (error) { apiAvailable = false; return task; }
}

// Menghapus tugas di database (dipanggil setelah data lokal dihapus).
function deleteTaskOnServer(id) {
    if (!apiAvailable || typeof id !== "number") return;
    fetch(API_URL + "?id=" + id, { method: "DELETE" })
        .then(function (response) { redirectIfUnauthorized(response); })
        .catch(function () { apiAvailable = false; });
}

function showTasks() {
    taskList.innerHTML = "";
    let keyword = taskSearchInput.value.trim().toLowerCase();
    let priorityFilter = taskFilterPriorityInput.value;
    let categoryFilter = taskFilterCategoryInput.value;
    let dateFilter = taskFilterDateInput.value;
    let filtered = taskData.filter(function (task) {
        if (currentFilter == "pending" && task.status === "Completed") return false;
        if (currentFilter == "progress" && task.status !== "In Progress") return false;
        if (currentFilter == "done" && task.status !== "Completed") return false;
        if (keyword) {
            let haystack = (task.name + " " + task.description + " " + task.category).toLowerCase();
            if (haystack.indexOf(keyword) === -1) return false;
        }
        if (priorityFilter && priorityLabel(task.priority) !== priorityFilter) return false;
        if (categoryFilter && task.category !== categoryFilter) return false;
        if (dateFilter && task.date !== dateFilter) return false;
        return true;
    });
    if (taskData.length == 0) { taskList.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-tasks"/></svg></span><strong>Belum ada tugas</strong><p>Gunakan formulir di atas untuk menambahkan tugas.</p></div>'; return; }
    if (filtered.length == 0) { taskList.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-tasks"/></svg></span><strong>Tidak ada tugas yang cocok</strong><p>Ubah kata kunci, prioritas, kategori, atau tanggal — atau tekan Reset filter.</p></div>'; return; }
    filtered.forEach((task) => {
        let realIndex = taskData.indexOf(task);
        let label = priorityLabel(task.priority);
        let deadlineText = task.date ? "Deadline: " + task.date : "Tanpa deadline";
        let categoryText = task.category ? " • " + escapeHtml(task.category) : "";
        let reminderText = task.reminder_minutes !== null && task.reminder_minutes !== undefined ? " • 🔔 " + reminderLabel(task.reminder_minutes) : "";
        let recurrenceTextLabel = recurrenceLabel(task);
        let recurrenceText = recurrenceTextLabel ? " • 🔁 " + escapeHtml(recurrenceTextLabel) : "";
        let descriptionText = task.description ? " • " + escapeHtml(task.description) : "";
        taskList.innerHTML += `<div class="task-item"><input type="checkbox" ${task.done ? "checked" : ""} onchange="toggleTask(${realIndex})" title="Selesai / belum selesai"><div class="item-text ${task.done ? "completed" : ""}">${escapeHtml(task.name)}<small>${deadlineText}${categoryText}${reminderText}${recurrenceText}${descriptionText}</small></div><span class="priority ${label}">${label}</span><span class="status ${statusClass(task.status)}">${task.status}</span><button class="edit-button" onclick="editTask(${realIndex})" title="Edit tugas">✎</button><button class="delete-button" onclick="deleteTask(${realIndex})" title="Hapus tugas">×</button></div>`;
    });
}

// Checkbox: Completed <-> Pending, lalu disimpan ke database.
async function toggleTask(index) {
    let task = taskData[index];
    task.status = task.status === "Completed" ? "Pending" : "Completed";
    task.done = task.status === "Completed";
    saveTasksToLocal(); showTasks();
    let updated = await updateTaskOnServer(task);
    if (updated !== null && taskData[index]) taskData[index] = updated;
    saveTasksToLocal(); showTasks(); refreshReminders();
}

// Memuat satu tugas ke formulir untuk diedit.
function editTask(index) {
    let task = taskData[index];
    editingIndex = index;
    document.getElementById("taskName").value = task.name;
    document.getElementById("taskDate").value = task.date || "";
    document.getElementById("taskPriority").value = priorityLabel(task.priority);
    document.getElementById("taskStatus").value = task.status;
    document.getElementById("taskCategory").value = task.category || "Pelajaran";
    document.getElementById("taskReminder").value = (task.reminder_minutes === null || task.reminder_minutes === undefined) ? "" : String(task.reminder_minutes);
    taskRecurrenceInput.value = task.recurrence_type || "none";
    taskRecurrenceIntervalInput.value = task.recurrence_interval || "";
    taskRecurrenceEndInput.value = task.recurrence_end_date || "";
    updateRecurrenceInputs();
    document.getElementById("taskDescription").value = task.description || "";
    taskSubmit.textContent = "Simpan perubahan";
    cancelTaskEdit.hidden = false;
    document.getElementById("taskName").focus();
}

// Keluar dari mode edit dan mengembalikan formulir seperti semula.
function resetTaskForm() {
    editingIndex = null;
    taskForm.reset();
    updateRecurrenceInputs();
    taskSubmit.textContent = "Tambah";
    cancelTaskEdit.hidden = true;
}
cancelTaskEdit.onclick = resetTaskForm;
taskRecurrenceInput.onchange = updateRecurrenceInputs;

function deleteTask(index) {
    let deleted = taskData[index];
    taskData.splice(index, 1);
    if (editingIndex === index) resetTaskForm();
    saveTasksToLocal(); showTasks(); refreshReminders();
    deleteTaskOnServer(deleted.id);
}

// Kirim formulir: tambah tugas baru, atau simpan perubahan bila sedang mengedit.
taskForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    let reminderValue = document.getElementById("taskReminder").value;
    let recurrenceType = taskRecurrenceInput.value;
    let intervalValue = parseInt(taskRecurrenceIntervalInput.value, 10);
    let values = {
        name: document.getElementById("taskName").value.trim(),
        date: document.getElementById("taskDate").value,
        priority: document.getElementById("taskPriority").value,
        status: document.getElementById("taskStatus").value,
        category: document.getElementById("taskCategory").value,
        reminder_minutes: reminderValue === "" ? null : Number(reminderValue),
        recurrence_type: recurrenceType,
        recurrence_interval: recurrenceType === "custom" ? (isNaN(intervalValue) ? null : intervalValue) : null,
        recurrence_end_date: recurrenceType === "none" ? "" : taskRecurrenceEndInput.value,
        description: document.getElementById("taskDescription").value.trim()
    };

    // Validasi pengulangan di browser dulu (server tetap memeriksa ulang).
    if (recurrenceType !== "none") {
        if (!values.date) { alert("Tanggal mulai tugas berulang wajib diisi."); return; }
        if (!values.recurrence_end_date) { alert("Tanggal berakhir pengulangan wajib diisi."); return; }
        if (values.recurrence_end_date < values.date) { alert("Tanggal berakhir harus setelah tanggal mulai."); return; }
        if (recurrenceType === "custom" && (!values.recurrence_interval || values.recurrence_interval < 1 || values.recurrence_interval > 365)) { alert("Interval pengulangan kustom harus 1-365 hari."); return; }
    }

    if (editingIndex !== null) {
        let task = Object.assign({}, taskData[editingIndex], values);
        let originalIndex = editingIndex;
        task.done = task.status === "Completed";
        taskData[editingIndex] = task;
        resetTaskForm();
        saveTasksToLocal(); showTasks();
        let updated = await updateTaskOnServer(task);
        if (updated !== null && taskData[originalIndex]) taskData[originalIndex] = updated;
    } else {
        let task = Object.assign({}, values, { id: apiAvailable ? null : "local-" + Date.now(), done: values.status === "Completed" });
        taskData.push(task);
        let newIndex = taskData.indexOf(task);
        resetTaskForm();
        saveTasksToLocal(); showTasks();
        let created = await createTaskOnServer(task);
        if (created !== null && newIndex >= 0 && taskData[newIndex]) taskData[newIndex] = created;
    }
    saveTasksToLocal(); showTasks(); refreshReminders();
});

document.getElementById("showAll").onclick = function () { currentFilter = "all"; showTasks(); };
document.getElementById("showPending").onclick = function () { currentFilter = "pending"; showTasks(); };
document.getElementById("showProgress").onclick = function () { currentFilter = "progress"; showTasks(); };
document.getElementById("showDone").onclick = function () { currentFilter = "done"; showTasks(); };

// Pencarian dan filter langsung menerapkan perubahan tanpa tombol khusus.
taskSearchInput.addEventListener("input", showTasks);
taskFilterPriorityInput.onchange = showTasks;
taskFilterCategoryInput.onchange = showTasks;
taskFilterDateInput.onchange = showTasks;
document.getElementById("resetTaskFilter").onclick = function () {
    taskSearchInput.value = "";
    taskFilterPriorityInput.value = "";
    taskFilterCategoryInput.value = "";
    taskFilterDateInput.value = "";
    showTasks();
};

// Memuat tugas dari API PHP (data milik pengguna yang login).
// Bila API tidak bisa dihubungi, daftar dari localStorage tetap dipakai.
async function loadTasks() {
    try {
        const response = await fetch(API_URL);
        if (redirectIfUnauthorized(response)) return;
        if (!response.ok) return;
        const payload = await response.json();
        const serverTasks = payload.data;
        if (Array.isArray(serverTasks)) {
            apiAvailable = true;
            taskData = serverTasks.map(normalizeTask);
            saveTasksToLocal();
            showTasks();
        }
    } catch (error) { /* Server PHP tidak aktif: pakai localStorage. */ }
}
showTasks();
loadTasks();
