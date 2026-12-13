// focus-stats.js - Statistik sesi fokus Pomodoro (halaman Mode Fokus)
// Mengambil ringkasan dari backend/api/focus_stats.php: total sesi,
// total menit, rata-rata, grafik 7 hari, target harian, mingguan,
// dan riwayat sesi. Dipanggil sekali saat halaman dibuka dan setiap
// satu sesi baru selesai dicatat oleh focus.js.
const FOCUS_STATS_API = "../../backend/api/focus_stats.php";

// Mengamankan teks pengguna sebelum ditampilkan sebagai HTML.
function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
        return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
}

// Durasi menit menjadi teks ramah: "45 menit" atau "1 jam 30 menit".
function focusMinutesText(minutes) {
    minutes = Number(minutes) || 0;
    if (minutes < 60) return minutes + " menit";
    let hours = Math.floor(minutes / 60);
    let rest = minutes % 60;
    return rest ? hours + " jam " + rest + " menit" : hours + " jam";
}

// Menggambar grafik batang CSS menit fokus per hari (memakai gaya report-chart).
function renderFocusChart(daily) {
    let chart = document.getElementById("focusChart");
    let max = Math.max(1, ...daily.map(function (day) { return Number(day.minutes) || 0; }));
    chart.innerHTML = daily.map(function (day) {
        let minutes = Number(day.minutes) || 0;
        let height = minutes === 0 ? 4 : Math.max(8, Math.round(minutes * 100 / max));
        return '<div class="report-bar-column"><span class="report-bar-value">' + minutes + '</span>'
            + '<div class="report-bar" style="height:' + height + '%" title="' + day.label + ": " + minutes + ' menit fokus"></div>'
            + '<span class="report-bar-label">' + day.label + "</span></div>";
    }).join("");
}

// Tanggal YYYY-MM-DD menjadi tanggal panjang Bahasa Indonesia.
function focusLongDate(dateText) {
    let date = new Date(String(dateText) + "T00:00:00");
    return isNaN(date.getTime()) ? String(dateText || "") : date.toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
}

// Menampilkan semua angka statistik ke kartu dan daftar riwayat.
function renderFocusStats(data) {
    document.getElementById("focusTotalSessions").textContent = data.summary.total_sessions;
    document.getElementById("focusTotalMinutes").textContent = focusMinutesText(data.summary.total_minutes);
    document.getElementById("focusAverageMinutes").textContent = focusMinutesText(data.summary.average_minutes);
    document.getElementById("focusTodayMinutes").textContent = focusMinutesText(data.today.minutes);
    document.getElementById("focusTargetMinutes").textContent = focusMinutesText(data.today.target_minutes);
    document.getElementById("focusTargetPercent").textContent = data.today.percent + "%";
    document.getElementById("focusTargetBar").style.width = data.today.percent + "%";
    document.getElementById("targetMinutesInput").value = data.today.target_minutes;
    renderFocusChart(data.daily || []);
    let weekly = data.weekly || {};
    let thisWeek = weekly.this_week || { minutes: 0, sessions: 0 };
    let lastWeek = weekly.last_week || { minutes: 0, sessions: 0 };
    document.getElementById("focusWeekText").textContent =
        "Minggu ini (" + focusLongDate(weekly.week_start) + " – " + focusLongDate(weekly.week_end) + "): "
        + focusMinutesText(thisWeek.minutes) + " dari " + thisWeek.sessions + " sesi • Minggu lalu: "
        + focusMinutesText(lastWeek.minutes) + " dari " + lastWeek.sessions + " sesi.";

    let historyBox = document.getElementById("focusHistory");
    if (!data.history || data.history.length === 0) {
        historyBox.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-clock"/></svg></span><strong>Belum ada sesi selesai</strong><p>Selesaikan satu sesi fokus sampai timer habis, lalu sesi itu akan tercatat di sini.</p></div>';
        return;
    }
    historyBox.innerHTML = data.history.map(function (session) {
        return '<div class="task-item"><span aria-hidden="true">⏱️</span><div class="item-text"><strong>' + focusMinutesText(session.minutes) + '</strong><small>' + escapeHtml(focusLongDate(session.date)) + " • " + escapeHtml(session.date) + "</small></div></div>";
    }).join("");
}

// Memuat statistik dari server.
async function loadFocusStats() {
    try {
        const response = await fetch(FOCUS_STATS_API);
        if (response.status === 401) { window.location.href = "../login.html"; return; }
        if (!response.ok) throw new Error("gagal");
        const payload = await response.json();
        if (payload && payload.data) renderFocusStats(payload.data);
    } catch (error) {
        document.getElementById("focusWeekText").textContent = "Statistik belum bisa dimuat. Pastikan server PHP dan database aktif.";
    }
}
document.getElementById("refreshFocusStats").onclick = loadFocusStats;

// Formulir ubah target fokus harian.
document.getElementById("targetForm").addEventListener("submit", async function (event) {
    event.preventDefault();
    let message = document.getElementById("targetMessage");
    let target = parseInt(document.getElementById("targetMinutesInput").value, 10);
    if (!(target >= 5 && target <= 1440)) { message.textContent = "Target harus 5-1440 menit."; message.className = "message error"; return; }
    try {
        const response = await fetch(FOCUS_STATS_API + "?action=target", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ target_minutes: target })
        });
        let payload = await response.json().catch(function () { return null; });
        if (!response.ok || !payload || !payload.success) throw new Error((payload && payload.error) || "Target gagal disimpan.");
        message.textContent = "Target fokus harian berhasil diperbarui.";
        message.className = "message success";
        loadFocusStats();
    } catch (error) {
        message.textContent = error.message || "Target gagal disimpan.";
        message.className = "message error";
    }
});

loadFocusStats();
