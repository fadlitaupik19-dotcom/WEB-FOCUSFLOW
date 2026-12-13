// reminder.js - Smart Reminder (pengingat cerdas) FocusFlow
// Pertama menyinkronkan notifikasi ke Notification Center di server
// (backend/api/notifications.php) supaya tidak ada pengingat ganda, lalu
// membaca tugas & jadwal milik pengguna yang login dari API PHP untuk:
//   1. Menampilkan panel "Pengingat" di dasbor (7 hari ke depan + yang terlambat).
//   2. Memunculkan toast dari notifikasi server yang belum dibaca.
//   3. Mengirim notifikasi browser bila pengguna mengizinkannya.
//   4. Memperbarui lencana jumlah notifikasi belum dibaca di sidebar.
// Waktu pengingat = waktu mulai/deadline dikurangi reminder_minutes.
// Untuk tugas (tanpa jam), deadline dianggap pukul 09:00.
// Bila API tidak tersedia, data cadangan dibaca dari localStorage.
(function () {
    "use strict";

    // Alamat dasar API dihitung dari lokasi file ini (frontend/js/reminder.js),
    // supaya script yang sama aman dipakai di dasbor maupun halaman pages/.
    function apiBaseUrl() {
        if (document.currentScript && document.currentScript.src) {
            return new URL("../../backend/api/", document.currentScript.src).href;
        }
        let inPages = window.location.pathname.replace(/\\/g, "/").indexOf("/pages/") !== -1;
        return inPages ? "../../backend/api/" : "../backend/api/";
    }
    const API_BASE = apiBaseUrl();

    let reminderItems = []; // Pengingat yang sedang diingat (dipakai untuk toast).

    // Mengamankan teks pengguna sebelum ditampilkan sebagai HTML.
    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
        });
    }

    // Mengubah "YYYY-MM-DD" + "HH:MM" menjadi objek Date lokal (null bila kosong).
    function parseDateTime(dateValue, timeValue) {
        if (!dateValue) return null;
        let time = (timeValue || "09:00").slice(0, 5);
        let date = new Date(dateValue + "T" + time + ":00");
        return isNaN(date.getTime()) ? null : date;
    }

    // Tanggal hari ini dalam format YYYY-MM-DD (waktu lokal browser).
    function todayText() {
        let now = new Date();
        let month = String(now.getMonth() + 1).padStart(2, "0");
        let day = String(now.getDate()).padStart(2, "0");
        return now.getFullYear() + "-" + month + "-" + day;
    }

    // Label pilihan pengingat dalam Bahasa Indonesia.
    function reminderLabel(minutes) {
        return { 0: "Saat mulai/deadline", 15: "15 menit sebelumnya", 30: "30 menit sebelumnya", 60: "1 jam sebelumnya", 1440: "1 hari sebelumnya" }[minutes] || "Tanpa pengingat";
    }

    // Keterangan relatif sederhana: "dalam 2 jam", "kemarin", dan sejenisnya.
    function relativeLabel(when) {
        let diffMs = when - new Date();
        let absMs = Math.abs(diffMs);
        let minutes = Math.round(absMs / 60000);
        let hours = Math.round(absMs / 3600000);
        let days = Math.round(absMs / 86400000);
        let amount = minutes < 90 ? minutes + " menit" : (hours < 36 ? hours + " jam" : days + " hari");
        return diffMs >= 0 ? "dalam " + amount + " lagi" : amount + " yang lalu";
    }

    // Format tanggal & jam yang mudah dibaca, misalnya "Sen, 14 Des 2026 pukul 08.30".
    function formatWhen(when) {
        return when.toLocaleString("id-ID", { weekday: "short", day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }).replace(/\./g, ":");
    }

    // Menyusun daftar pengingat dari data tugas (termasuk yang terlambat).
    function buildTaskReminders(tasks) {
        let items = [];
        (tasks || []).forEach(function (task) {
            let status = task.status || (task.done ? "Completed" : "Pending");
            if (status === "Completed") return; // Tugas selesai tidak perlu diingatkan.
            let deadlineText = task.due_date || task.date || "";
            let deadline = parseDateTime(deadlineText, null);
            if (!deadline) return;
            let minutes = task.reminder_minutes;
            if (minutes === null || minutes === undefined || minutes === "") {
                // Tanpa pengingat khusus: hanya tampil bila sudah terlambat.
                if (deadlineText < todayText()) {
                    items.push({ key: "task-" + task.id + "-overdue", type: "Tugas", title: task.name || "Tugas", category: task.category || "", when: deadline, targetText: "Deadline " + deadlineText, overdue: true });
                }
                return;
            }
            let when = new Date(deadline.getTime() - Number(minutes) * 60000);
            items.push({ key: "task-" + task.id + "-" + deadlineText, type: "Tugas", title: task.name || "Tugas", category: task.category || "", when: when, targetText: "Deadline " + deadlineText + " (" + reminderLabel(Number(minutes)) + ")", overdue: deadlineText < todayText() });
        });
        return items;
    }

    // Menyusun daftar pengingat dari data jadwal.
    function buildScheduleReminders(schedules) {
        let items = [];
        (schedules || []).forEach(function (item) {
            let minutes = item.reminder_minutes;
            if (minutes === null || minutes === undefined || minutes === "") return; // Tanpa pengingat: lewati.
            let dateText = item.schedule_date || item.date || "";
            let timeText = item.schedule_time || item.time || "";
            let start = parseDateTime(dateText, timeText);
            if (!start) return;
            let when = new Date(start.getTime() - Number(minutes) * 60000);
            items.push({ key: "schedule-" + item.id + "-" + dateText, type: "Jadwal", title: item.title || "Jadwal", category: item.category || "", when: when, targetText: dateText + (timeText ? " pukul " + String(timeText).slice(0, 5) : "") + " (" + reminderLabel(Number(minutes)) + ")", overdue: false });
        });
        return items;
    }

    // Data cadangan dari localStorage bila API PHP tidak bisa dihubungi.
    function localTasks() { try { return JSON.parse(localStorage.getItem("focusflowTasks")) || []; } catch (e) { return []; } }
    function localSchedules() { try { return JSON.parse(localStorage.getItem("focusflowSchedules")) || []; } catch (e) { return []; } }

    // Mengambil data dari API; bila gagal, memakai cache localStorage.
    async function fetchItems() {
        try {
            let results = await Promise.all([
                fetch(API_BASE + "tasks.php").then(function (r) { return r.ok ? r.json() : null; }),
                fetch(API_BASE + "schedules.php").then(function (r) { return r.ok ? r.json() : null; })
            ]);
            let tasks = results[0] && Array.isArray(results[0].data) ? results[0].data : null;
            let schedules = results[1] && Array.isArray(results[1].data) ? results[1].data : null;
            return { tasks: tasks || localTasks(), schedules: schedules || localSchedules() };
        } catch (error) {
            return { tasks: localTasks(), schedules: localSchedules() };
        }
    }

    // Pengingat yang masuk daftar panel: terlambat, atau tiba dalam 7 hari ke depan.
    function visibleReminders(items) {
        let now = new Date();
        let limit = new Date(now.getTime() + 7 * 86400000);
        return items
            .filter(function (item) { return item.overdue || (item.when >= now && item.when <= limit); })
            .sort(function (a, b) { return a.when - b.when; })
            .slice(0, 10);
    }

    // Menulis daftar pengingat ke panel dasbor (bila panel ada di halaman ini).
    function renderReminderPanel(items) {
        let list = document.getElementById("reminderList");
        if (!list) return;
        if (items.length === 0) {
            list.innerHTML = '<p class="muted-text">Tidak ada pengingat dalam 7 hari ke depan. Tugas atau jadwalmu aman untuk saat ini.</p>';
            return;
        }
        let html = "";
        items.forEach(function (item) {
            let badge = item.overdue ? '<span class="status Pending">Terlambat</span>' : "";
            html += '<div class="reminder-item' + (item.overdue ? " reminder-overdue" : "") + '">'
                + '<span class="reminder-icon" aria-hidden="true">🔔</span>'
                + '<div class="item-text"><strong>' + escapeHtml(item.title) + '</strong>'
                + '<small>' + escapeHtml(item.type) + (item.category ? " • " + escapeHtml(item.category) : "") + " • " + escapeHtml(item.targetText) + "</small>"
                + '<small>' + escapeHtml(formatWhen(item.when)) + " (" + escapeHtml(relativeLabel(item.when)) + ")</small></div>"
                + badge + "</div>";
        });
        list.innerHTML = html;
    }

    // Membuat kontainer toast hanya bila belum ada.
    function toastContainer() {
        let box = document.getElementById("reminderToasts");
        if (!box) {
            box = document.createElement("div");
            box.id = "reminderToasts";
            box.className = "reminder-toasts";
            box.setAttribute("aria-live", "polite");
            document.body.appendChild(box);
        }
        return box;
    }

    // Menampilkan toast pengingat di pojok layar selama beberapa detik.
    function showToast(item) {
        let toast = document.createElement("div");
        toast.className = "reminder-toast" + (item.overdue ? " reminder-overdue" : "");
        toast.innerHTML = "<strong>🔔 " + escapeHtml(item.type) + ": " + escapeHtml(item.title) + "</strong>"
            + "<span>" + escapeHtml(item.targetText) + " • " + escapeHtml(relativeLabel(item.when)) + "</span>"
            + '<button type="button" aria-label="Tutup pengingat">×</button>';
        toast.querySelector("button").onclick = function () { toast.remove(); };
        toastContainer().appendChild(toast);
        setTimeout(function () { toast.remove(); }, 9000);
    }

    // Riwayat pengingat yang sudah ditampilkan hari ini (disimpan per tanggal,
    // supaya pengingat yang sama tidak muncul berulang kali setiap menit).
    function notifiedToday() {
        try {
            let saved = JSON.parse(localStorage.getItem("focusflowNotifiedReminders")) || {};
            return saved.date === todayText() && saved.keys ? saved.keys : [];
        } catch (e) { return []; }
    }
    function markNotified(key) {
        let keys = notifiedToday();
        if (keys.indexOf(key) === -1) keys.push(key);
        localStorage.setItem("focusflowNotifiedReminders", JSON.stringify({ date: todayText(), keys: keys }));
    }

    // Memeriksa pengingat yang sudah jatuh tempo dalam 24 jam terakhir:
    // tampilkan toast sekali, dan notifikasi browser bila sudah diizinkan.
    function checkDueReminders(items) {
        let now = new Date();
        let earliest = new Date(now.getTime() - 86400000);
        items.forEach(function (item) {
            if (item.when > now || item.when < earliest) return;
            if (notifiedToday().indexOf(item.key) !== -1) return;
            markNotified(item.key);
            showToast(item);
            if ("Notification" in window && Notification.permission === "granted") {
                try { new Notification("FocusFlow: " + item.type + " - " + item.title, { body: item.targetText }); } catch (e) { /* Browser lama: abaikan. */ }
            }
        });
    }

    // Memperbarui lencana "belum dibaca" di menu sidebar (bila ada di halaman ini).
    function updateUnreadBadge(count) {
        document.querySelectorAll("[data-notif-badge]").forEach(function (badge) {
            badge.textContent = count;
            badge.hidden = Number(count) === 0;
        });
    }

    // Menampilkan toast untuk notifikasi dari server yang sudah jatuh tempo,
    // belum dibaca, dan belum pernah ditampilkan hari ini (tanpa duplikasi).
    function checkDueNotifications(notifications) {
        let now = new Date();
        let earliest = new Date(now.getTime() - 86400000);
        let typeLabels = { deadline: "Tugas", schedule: "Jadwal", overdue: "Terlambat" };
        notifications.forEach(function (notification) {
            if (notification.is_read) return;
            let when = new Date(String(notification.scheduled_for).replace(" ", "T"));
            if (isNaN(when.getTime()) || when > now || when < earliest) return;
            let key = "notif-" + notification.id;
            if (notifiedToday().indexOf(key) !== -1) return;
            markNotified(key);
            showToast({ type: typeLabels[notification.type] || "Info", title: notification.title, targetText: notification.message, when: when, overdue: notification.type === "overdue" });
            if ("Notification" in window && Notification.permission === "granted") {
                try { new Notification("FocusFlow: " + notification.title, { body: notification.message }); } catch (e) { /* Browser lama: abaikan. */ }
            }
        });
    }

    // Sinkronisasi Notification Center di server, lalu ambil daftarnya.
    // Mengembalikan daftar notifikasi, atau null bila server tidak tersedia.
    async function syncServerNotifications() {
        try {
            await fetch(API_BASE + "notifications.php?action=sync", { method: "POST" });
            let response = await fetch(API_BASE + "notifications.php");
            if (!response.ok) return null;
            let payload = await response.json();
            if (!payload || !Array.isArray(payload.data)) return null;
            let unread = typeof payload.unread === "number" ? payload.unread : payload.data.filter(function (n) { return !n.is_read; }).length;
            updateUnreadBadge(unread);
            return payload.data;
        } catch (error) { return null; }
    }

    // Memuat ulang pengingat dari server/cache lalu memperbarui panel & toast.
    async function loadReminders() {
        let serverNotifications = await syncServerNotifications();
        let data = await fetchItems();
        reminderItems = buildTaskReminders(data.tasks).concat(buildScheduleReminders(data.schedules));
        renderReminderPanel(visibleReminders(reminderItems));
        // Toast memakai notifikasi server (sumber tunggal); cara lama hanya
        // dipakai sebagai cadangan bila server tidak bisa dihubungi.
        if (serverNotifications) checkDueNotifications(serverNotifications);
        else checkDueReminders(reminderItems);
    }
    window.FocusFlowReminder = { refresh: loadReminders };

    // Tombol izin notifikasi browser hanya ada di panel dasbor.
    let enableButton = document.getElementById("enableNotifications");
    if (enableButton && "Notification" in window && Notification.permission === "default") {
        enableButton.hidden = false;
        enableButton.onclick = async function () {
            let permission = await Notification.requestPermission();
            enableButton.hidden = true;
            if (permission === "granted") showToast({ type: "Info", title: "Notifikasi browser aktif", targetText: "Pengingat FocusFlow akan muncul di browser.", when: new Date(), overdue: false });
        };
    }

    loadReminders();
    setInterval(loadReminders, 60000); // Periksa lagi setiap menit selama halaman terbuka.
})();
