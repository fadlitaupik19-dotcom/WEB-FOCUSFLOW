// script.js - Logika halaman Dasbor
// Menampilkan tanggal, sapaan nama, ringkasan tugas/jadwal, dan catatan cepat.
let today = new Date();
document.getElementById("today").textContent = today.toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric" });

// Sapaan memakai nama yang diisi di halaman login.
let userName = (localStorage.getItem("focusflowUser") || "").trim();
if (userName) {
    document.getElementById("greeting").textContent = "Halo, " + userName + "! ✨";
}

// Memeriksa status login dari PHP Session bila server PHP sedang aktif.
// Belum login (401) berarti kembali ke halaman login; bila server PHP mati,
// halaman tetap berjalan memakai data localStorage seperti sebelumnya.
fetch("../backend/auth/check.php")
    .then(function (response) {
        if (response.status === 401) return null; // Pengalihan ke login dilakukan auth-guard.js.
        return response.ok ? response.json() : null;
    })
    .then(function (data) {
        if (data && data.loggedIn && data.user) {
            localStorage.setItem("focusflowUser", data.user.name || "");
            localStorage.setItem("focusflowCategory", data.user.category || "");
            document.getElementById("greeting").textContent = "Halo, " + data.user.name + "! ✨";
            loadDashboardFromApi(); // Perbarui pratinjau dengan data dari API.
        }
    })
    .catch(function () { /* Server PHP tidak aktif: abaikan. */ });

let tasks = JSON.parse(localStorage.getItem("focusflowTasks")) || [];
let schedules = JSON.parse(localStorage.getItem("focusflowSchedules")) || [];
let notes = JSON.parse(localStorage.getItem("focusflowNotes")) || [];

// Nama prioritas dalam Bahasa Indonesia (data lama berbahasa Inggris ikut dipetakan).
function priorityLabel(priority) {
    return { Santai: "Santai", Sedang: "Sedang", Penting: "Penting", Low: "Santai", Medium: "Sedang", High: "Penting" }[priority] || priority;
}

// Menampilkan angka statistik dan pratinjau tugas/jadwal di dasbor.
function renderDashboard(dashboardTasks, dashboardSchedules) {
    document.getElementById("taskCount").textContent = dashboardTasks.length;
    document.getElementById("doneCount").textContent = dashboardTasks.filter(task => task.done || task.status === "Completed").length;
    document.getElementById("scheduleCount").textContent = dashboardSchedules.length;

    let taskPreview = document.getElementById("taskPreview");
    taskPreview.innerHTML = "";
    if (dashboardTasks.length == 0) {
        // Tampilan kosong yang informatif bila belum ada tugas.
        taskPreview.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-tasks"/></svg></span><strong>Belum ada tugas hari ini</strong><p>Tambahkan satu tugas kecil untuk memulai harimu.</p><a class="button" href="pages/tasks.html">+ Tambah tugas</a></div>';
    } else {
        dashboardTasks.slice(0, 4).forEach(task => {
            let done = task.done || task.status === "Completed";
            taskPreview.innerHTML += `<div class="preview-item"><span>${done ? '<svg class="icon" aria-hidden="true"><use href="#i-check"/></svg>' : '<svg class="icon" aria-hidden="true"><use href="#i-clock"/></svg>'}</span><div class="item-text ${done ? "completed" : ""}">${task.name}<small>${task.date || "Tanpa deadline"} • ${priorityLabel(task.priority)}</small></div></div>`;
        });
    }

    let schedulePreview = document.getElementById("schedulePreview");
    schedulePreview.innerHTML = "";
    if (dashboardSchedules.length == 0) {
        // Tampilan kosong yang informatif bila belum ada jadwal.
        schedulePreview.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-calendar"/></svg></span><strong>Belum ada jadwal</strong><p>Jadwalkan kegiatan atau pelajaran terdekatmu di sini.</p><a class="button" href="pages/schedule.html">Atur jadwal</a></div>';
    } else {
        dashboardSchedules.slice(0, 4).forEach(item => {
            schedulePreview.innerHTML += `<div class="preview-item"><span><svg class="icon" aria-hidden="true"><use href="#i-calendar"/></svg></span><div class="item-text">${item.title}<small>${item.date} • ${item.time}</small></div></div>`;
        });
    }
}
renderDashboard(tasks, schedules);

// Memuat tugas dan jadwal dari API PHP (data milik pengguna yang login),
// lalu memperbarui tampilan dan cache localStorage. Gagal/gagal login diabaikan
// karena tampilan awal dari localStorage sudah ditampilkan.
function loadDashboardFromApi() {
    Promise.all([
        fetch("../backend/api/tasks.php").then(response => response.ok ? response.json() : null).catch(() => null),
        fetch("../backend/api/schedules.php").then(response => response.ok ? response.json() : null).catch(() => null)
    ]).then(function (results) {
        let serverTasks = results[0] && results[0].data;
        let serverSchedules = results[1] && results[1].data;
        if (Array.isArray(serverTasks)) {
            tasks = serverTasks;
            localStorage.setItem("focusflowTasks", JSON.stringify(tasks));
        }
        if (Array.isArray(serverSchedules)) {
            schedules = serverSchedules;
            localStorage.setItem("focusflowSchedules", JSON.stringify(schedules));
        }
        if (Array.isArray(serverTasks) || Array.isArray(serverSchedules)) {
            renderDashboard(tasks, schedules);
        }
    });
}

let quickNote = document.getElementById("quickNote");
document.getElementById("saveQuickNote").addEventListener("click", function () {
    if (quickNote.value.trim() == "") {
        document.getElementById("noteMessage").textContent = "Tuliskan catatan terlebih dahulu.";
        return;
    }
    notes.push({ title: "Catatan cepat", content: quickNote.value, date: today.toLocaleDateString("id-ID") });
    localStorage.setItem("focusflowNotes", JSON.stringify(notes));
    // Catatan cepat tersimpan di browser ini; halaman Catatan akan
    // memigrasikannya ke database (backend/api/notes.php) saat dibuka.
    quickNote.value = "";
    document.getElementById("noteMessage").textContent = "Catatan berhasil disimpan!";
});
