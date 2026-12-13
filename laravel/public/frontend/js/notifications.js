// notifications.js - Logika halaman Notification Center
// Daftar notifikasi diambil dari backend/api/notifications.php (disimpan di
// database dan disinkronkan dari tugas & jadwal oleh server). Pengguna bisa
// menandai dibaca/belum dibaca, menandai semua, dan menghapus notifikasi.
const NOTIFICATION_API = "../../backend/api/notifications.php";
let notificationList = document.getElementById("notificationList");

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

// Tanggal format YYYY-MM-DD dari objek Date lokal.
function dateTextOf(date) {
    let month = String(date.getMonth() + 1).padStart(2, "0");
    let day = String(date.getDate()).padStart(2, "0");
    return date.getFullYear() + "-" + month + "-" + day;
}

// Menentukan kelompok waktu satu notifikasi: hari ini, kemarin, 7 hari
// terakhir, atau lebih lama (berdasarkan scheduled_for).
function groupOf(notification) {
    let dateText = String(notification.scheduled_for).slice(0, 10);
    let today = dateTextOf(new Date());
    let yesterday = dateTextOf(new Date(Date.now() - 86400000));
    let weekAgo = dateTextOf(new Date(Date.now() - 6 * 86400000));
    if (dateText >= today) return "today";
    if (dateText === yesterday) return "yesterday";
    if (dateText >= weekAgo) return "week";
    return "older";
}

// Ikon sesuai jenis notifikasi.
function typeIcon(type) {
    return { deadline: "⏰", schedule: "📅", overdue: "⚠️" }[type] || "🔔";
}

// Format tanggal & jam notifikasi yang mudah dibaca.
function formatWhen(value) {
    let date = new Date(String(value).replace(" ", "T"));
    if (isNaN(date.getTime())) return String(value || "");
    return date.toLocaleString("id-ID", { weekday: "short", day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }).replace(/\./g, ":");
}

// Satu baris notifikasi dengan tombol tandai & hapus.
function notificationHtml(notification) {
    let unreadLabel = notification.is_read ? "" : '<span class="notif-unread-label">Belum dibaca</span>';
    let toggleText = notification.is_read ? "Tandai belum dibaca" : "Tandai dibaca";
    return '<div class="reminder-item notif-item' + (notification.is_read ? "" : " unread") + '">'
        + '<span class="reminder-icon" aria-hidden="true">' + typeIcon(notification.type) + "</span>"
        + '<div class="item-text"><strong>' + escapeHtml(notification.title) + "</strong>" + unreadLabel
        + "<small>" + escapeHtml(notification.message) + "</small>"
        + "<small>" + escapeHtml(formatWhen(notification.scheduled_for)) + "</small></div>"
        + '<button class="button button-light small-btn" onclick="toggleNotification(' + notification.id + ", " + (notification.is_read ? "true" : "false") + ')">' + toggleText + "</button>"
        + '<button class="delete-button" onclick="deleteNotification(' + notification.id + ')" title="Hapus notifikasi" aria-label="Hapus notifikasi">×</button>'
        + "</div>";
}

// Menampilkan daftar, dikelompokkan berdasarkan waktu.
function renderNotifications(notifications, unread) {
    document.getElementById("unreadCount").textContent = unread;
    document.getElementById("markAllReadBtn").disabled = unread === 0;
    if (notifications.length === 0) {
        notificationList.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-bell"/></svg></span><strong>Belum ada notifikasi</strong><p>Pengingat tugas dan jadwalmu akan muncul di sini.</p></div>';
        return;
    }
    let groups = [
        { key: "today", label: "Hari ini" },
        { key: "yesterday", label: "Kemarin" },
        { key: "week", label: "7 hari terakhir" },
        { key: "older", label: "Lebih lama" }
    ];
    let html = "";
    groups.forEach(function (group) {
        let items = notifications.filter(function (n) { return groupOf(n) === group.key; });
        if (items.length === 0) return;
        html += '<h3 class="notif-group-title">' + group.label + "</h3>";
        items.forEach(function (n) { html += notificationHtml(n); });
    });
    notificationList.innerHTML = html;
}

// Memuat notifikasi: sinkronkan dulu ke server, lalu ambil daftar terbaru.
async function loadNotifications() {
    try {
        await fetch(NOTIFICATION_API + "?action=sync", { method: "POST" });
        const response = await fetch(NOTIFICATION_API);
        if (redirectIfUnauthorized(response)) return;
        if (!response.ok) throw new Error("gagal");
        const payload = await response.json();
        renderNotifications(payload.data || [], typeof payload.unread === "number" ? payload.unread : 0);
    } catch (error) {
        notificationList.innerHTML = '<p class="muted-text">Notifikasi belum bisa dimuat. Pastikan server PHP dan database aktif, lalu tekan Muat ulang.</p>';
    }
}

// Menandai satu notifikasi dibaca / belum dibaca.
async function toggleNotification(id, currentlyRead) {
    try {
        const response = await fetch(NOTIFICATION_API, {
            method: "PUT",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ id: id, is_read: !currentlyRead })
        });
        if (redirectIfUnauthorized(response)) return;
        if (response.ok) {
            if (window.FocusFlowReminder) window.FocusFlowReminder.refresh();
            loadNotifications();
        }
    } catch (error) { /* Abaikan: daftar tetap seperti semula. */ }
}

// Menghapus satu notifikasi (di server ditandai terhapus agar tidak muncul lagi).
async function deleteNotification(id) {
    if (!confirm("Hapus notifikasi ini?")) return;
    try {
        const response = await fetch(NOTIFICATION_API + "?id=" + id, { method: "DELETE" });
        if (redirectIfUnauthorized(response)) return;
        if (response.ok) {
            if (window.FocusFlowReminder) window.FocusFlowReminder.refresh();
            loadNotifications();
        }
    } catch (error) { /* Abaikan: daftar tetap seperti semula. */ }
}

// Tombol tandai semua sebagai sudah dibaca.
document.getElementById("markAllReadBtn").onclick = async function () {
    try {
        const response = await fetch(NOTIFICATION_API + "?action=read_all", { method: "POST" });
        if (redirectIfUnauthorized(response)) return;
        if (response.ok) {
            if (window.FocusFlowReminder) window.FocusFlowReminder.refresh();
            loadNotifications();
        }
    } catch (error) { /* Abaikan: daftar tetap seperti semula. */ }
};
document.getElementById("reloadNotificationsBtn").onclick = loadNotifications;

loadNotifications();
