// report.js - Halaman Laporan Mingguan FocusFlow
// Mengambil ringkasan dari backend/api/report.php:
// tugas selesai minggu ini, yang jatuh tempo, yang terlambat,
// persentase penyelesaian, jadwal, sesi fokus, dan grafik batang
// CSS berisi jumlah tugas selesai per hari (Senin-Minggu).
// Minggu selalu dimulai hari Senin (diatur di server).
let reportDateText = dateTextOf(new Date()); // Hari apa pun dalam minggu yang ditampilkan.

const REPORT_API = "../../backend/api/report.php";

// Format YYYY-MM-DD dari tanggal lokal (tanpa geser zona waktu).
function dateTextOf(date) {
    let month = String(date.getMonth() + 1).padStart(2, "0");
    let day = String(date.getDate()).padStart(2, "0");
    return date.getFullYear() + "-" + month + "-" + day;
}

// "2026-12-08" menjadi tanggal lokal yang aman.
function parseDateText(dateText) { return new Date(dateText + "T00:00:00"); }

// Tanggal panjang Bahasa Indonesia, misalnya "Senin, 8 Desember 2026".
function longText(dateText) {
    return parseDateText(dateText).toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
}

// Durasi menit menjadi teks ramah: "45 menit" atau "1 jam 30 menit".
function minutesText(minutes) {
    minutes = Number(minutes) || 0;
    if (minutes < 60) return minutes + " menit";
    let hours = Math.floor(minutes / 60);
    let rest = minutes % 60;
    return rest ? hours + " jam " + rest + " menit" : hours + " jam";
}

// Tanda naik/turun dari selisih angka dibanding minggu sebelumnya.
function deltaText(current, previous) {
    let diff = Number(current) - Number(previous);
    if (diff > 0) return "▲ naik " + diff;
    if (diff < 0) return "▼ turun " + Math.abs(diff);
    return "— sama";
}

// Menggambar grafik batang CSS tugas selesai per hari.
function renderChart(dailyCompleted) {
    let chart = document.getElementById("reportChart");
    let max = Math.max(1, ...dailyCompleted.map(function (day) { return Number(day.count) || 0; }));
    chart.innerHTML = dailyCompleted.map(function (day) {
        let count = Number(day.count) || 0;
        let height = count === 0 ? 4 : Math.max(8, Math.round(count * 100 / max));
        return '<div class="report-bar-column"><span class="report-bar-value">' + count + '</span>'
            + '<div class="report-bar" style="height:' + height + '%" title="' + day.label + ": " + count + ' tugas selesai"></div>'
            + '<span class="report-bar-label">' + day.label + "</span></div>";
    }).join("");
}

// Menampilkan semua angka laporan ke kartu statistik.
function renderReport(data) {
    document.getElementById("reportWeekLabel").textContent = longText(data.week_start) + " – " + longText(data.week_end);
    document.getElementById("reportCompleted").textContent = data.tasks.completed_this_week;
    document.getElementById("reportDue").textContent = data.tasks.due_this_week;
    document.getElementById("reportPending").textContent = Number(data.tasks.pending_due) + Number(data.tasks.in_progress_due);
    document.getElementById("reportOverdue").textContent = data.tasks.overdue;
    document.getElementById("reportSchedules").textContent = data.schedules_this_week;
    document.getElementById("reportFocusMinutes").textContent = minutesText(data.focus.minutes);
    document.getElementById("reportFocusSessions").textContent = data.focus.sessions;
    document.getElementById("reportPercent").textContent = data.tasks.completion_percent + "%";
    document.getElementById("reportPercentBar").style.width = data.tasks.completion_percent + "%";
    renderChart(data.daily_completed || []);
    let previous = data.previous || {};
    document.getElementById("reportCompare").textContent =
        "Selesai minggu ini " + data.tasks.completed_this_week + " (" + deltaText(data.tasks.completed_this_week, previous.completed || 0) + " dari " + (previous.completed || 0) + " minggu lalu) • "
        + "Jatuh tempo " + data.tasks.due_this_week + " (" + deltaText(data.tasks.due_this_week, previous.due || 0) + ") • "
        + "Persentase " + data.tasks.completion_percent + "% (" + deltaText(data.tasks.completion_percent, previous.percent || 0) + " poin) • "
        + "Jadwal " + data.schedules_this_week + " (" + deltaText(data.schedules_this_week, previous.schedules || 0) + ") • "
        + "Fokus " + minutesText(data.focus.minutes) + " (" + deltaText(data.focus.minutes, previous.focus_minutes || 0) + " menit).";
    document.getElementById("reportMessage").textContent = "";
}

// Memuat laporan minggu terpilih; pesan error ditampilkan tanpa merusak kartu.
async function loadReport() {
    let message = document.getElementById("reportMessage");
    message.textContent = "Memuat laporan...";
    try {
        let response = await fetch(REPORT_API + "?week=" + reportDateText);
        if (response.status === 401) { window.location.href = "../login.html"; return; }
        let payload = await response.json().catch(function () { return null; });
        if (!response.ok || !payload || !payload.data) {
            throw new Error((payload && payload.error) || "Laporan gagal dimuat.");
        }
        renderReport(payload.data);
    } catch (error) {
        message.textContent = "Laporan belum bisa dimuat. Pastikan server PHP dan database aktif, lalu coba lagi.";
    }
}

// Geser satu minggu ke belakang / ke depan, atau kembali ke minggu ini.
document.getElementById("prevWeek").onclick = function () {
    let date = parseDateText(reportDateText); date.setDate(date.getDate() - 7);
    reportDateText = dateTextOf(date); loadReport();
};
document.getElementById("nextWeek").onclick = function () {
    let date = parseDateText(reportDateText); date.setDate(date.getDate() + 7);
    reportDateText = dateTextOf(date); loadReport();
};
document.getElementById("currentWeekBtn").onclick = function () {
    reportDateText = dateTextOf(new Date()); loadReport();
};
loadReport();
