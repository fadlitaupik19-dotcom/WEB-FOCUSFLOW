// calendar.js - Halaman Kalender FocusFlow
// Menampilkan tugas (berdasarkan deadline) dan jadwal dalam tampilan
// bulanan atau mingguan. Warna chip mengikuti kategori item:
// Pelajaran biru, Kegiatan hijau, Tugas kuning, Pribadi ungu, Lainnya abu.
// Data utama dibaca dari API PHP; bila server mati dipakai localStorage.
let calendarTasks = [];
let calendarSchedules = [];
let displayedDate = new Date(); // Bulan/minggu yang sedang ditampilkan.
let selectedDateText = dateTextOf(new Date()); // Tanggal yang dipilih untuk detail.
let calendarView = "month"; // "month" atau "week"
const CALENDAR_API = "../../backend/api/";

// Mengamankan teks pengguna sebelum ditampilkan sebagai HTML.
function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
        return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
}

// Format YYYY-MM-DD dari tanggal lokal (tanpa geser zona waktu).
function dateTextOf(date) {
    let month = String(date.getMonth() + 1).padStart(2, "0");
    let day = String(date.getDate()).padStart(2, "0");
    return date.getFullYear() + "-" + month + "-" + day;
}

// Format YYYY-MM-DD menjadi tanggal panjang Bahasa Indonesia.
function longDateText(dateText) {
    let date = new Date(dateText + "T00:00:00");
    return date.toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
}

// Nama kelas warna kategori (tanpa spasi).
function categoryClass(category) {
    return "cat-" + String(category || "Lainnya").replace(/\s+/g, "");
}

// Semua tugas & jadwal digabung menjadi daftar kejadian per tanggal.
function allCalendarEvents() {
    let events = [];
    calendarTasks.forEach(function (task) {
        let dateText = task.due_date || task.date || "";
        if (!dateText) return;
        events.push({ type: "Tugas", title: task.name || "Tugas", date: dateText, time: "", category: task.category || "Lainnya", meta: (task.priority || "") + (task.status ? " • " + task.status : "") });
    });
    calendarSchedules.forEach(function (item) {
        let dateText = item.schedule_date || item.date || "";
        if (!dateText) return;
        let timeText = String(item.schedule_time || item.time || "").slice(0, 5);
        events.push({ type: "Jadwal", title: item.title || "Jadwal", date: dateText, time: timeText, category: item.category || "Lainnya", meta: item.description || "" });
    });
    // Urutkan berdasarkan jam; tugas tanpa jam tampil paling awal pada harinya.
    events.sort(function (a, b) { return (a.date + a.time).localeCompare(b.date + b.time); });
    return events;
}

// Kejadian pada satu tanggal setelah filter jenis & kategori diterapkan.
function eventsForDate(dateText) {
    let typeFilter = document.getElementById("calendarTypeFilter").value;
    let categoryFilter = document.getElementById("calendarCategoryFilter").value;
    return allCalendarEvents().filter(function (event) {
        if (event.date !== dateText) return false;
        if (typeFilter !== "all" && event.type !== typeFilter) return false;
        if (categoryFilter !== "all" && event.category !== categoryFilter) return false;
        return true;
    });
}

// Satu chip kecil di dalam sel kalender.
function eventChip(event) {
    let prefix = event.type === "Tugas" ? "Tugas: " : "";
    let timeText = event.time ? event.time + " " : "";
    return '<span class="calendar-chip ' + categoryClass(event.category) + '" title="' + escapeHtml(event.title) + '">' + escapeHtml(timeText + prefix + event.title) + "</span>";
}

// Detail tanggal terpilih di bawah kalender.
function renderDayDetail() {
    document.getElementById("selectedDateLabel").textContent = longDateText(selectedDateText);
    let list = document.getElementById("dayDetailList");
    let events = eventsForDate(selectedDateText);
    if (events.length === 0) {
        list.innerHTML = '<div class="empty-state"><span class="empty-icon"><svg class="icon" aria-hidden="true"><use href="#i-calendar"/></svg></span><strong>Tidak ada tugas atau jadwal</strong><p>Tanggal ini kosong. Istirahat juga bagian dari produktif.</p></div>';
        return;
    }
    let html = "";
    events.forEach(function (event) {
        html += '<div class="task-item"><span class="calendar-dot ' + categoryClass(event.category) + '" aria-hidden="true"></span>'
            + '<div class="item-text"><strong>' + escapeHtml(event.title) + "</strong>"
            + "<small>" + escapeHtml(event.type) + (event.time ? " • " + escapeHtml(event.time) : "") + " • " + escapeHtml(event.category) + (event.meta ? " • " + escapeHtml(event.meta) : "") + "</small></div></div>";
    });
    list.innerHTML = html;
}

// Senin pada minggu yang sama dengan tanggal yang diberikan.
function mondayOf(date) {
    let result = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    result.setDate(result.getDate() - ((result.getDay() + 6) % 7));
    return result;
}

// Tampilan bulanan: grid 7 kolom Senin-Minggu.
function renderMonth() {
    let grid = document.getElementById("calendarGrid");
    grid.className = "calendar-grid";
    document.getElementById("calendarTitle").textContent = displayedDate.toLocaleDateString("id-ID", { month: "long", year: "numeric" });
    let firstOfMonth = new Date(displayedDate.getFullYear(), displayedDate.getMonth(), 1);
    let leadingBlanks = (firstOfMonth.getDay() + 6) % 7; // Jarak dari Senin.
    let daysInMonth = new Date(displayedDate.getFullYear(), displayedDate.getMonth() + 1, 0).getDate();
    let html = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"].map(function (day) { return '<div class="calendar-weekday">' + day + "</div>"; }).join("");
    for (let i = 0; i < leadingBlanks; i++) html += '<div class="calendar-day calendar-empty" aria-hidden="true"></div>';
    let todayText = dateTextOf(new Date());
    for (let dayNumber = 1; dayNumber <= daysInMonth; dayNumber++) {
        let dateText = dateTextOf(new Date(displayedDate.getFullYear(), displayedDate.getMonth(), dayNumber));
        let events = eventsForDate(dateText);
        let chips = events.slice(0, 3).map(eventChip).join("");
        let more = events.length > 3 ? '<span class="calendar-more">+' + (events.length - 3) + " lainnya</span>" : "";
        let dayClass = "calendar-day" + (dateText === todayText ? " today" : "") + (dateText === selectedDateText ? " selected" : "");
        html += '<button type="button" class="' + dayClass + '" data-date="' + dateText + '" aria-label="' + escapeHtml(longDateText(dateText)) + '"><span class="calendar-day-number">' + dayNumber + "</span>" + chips + more + "</button>";
    }
    grid.innerHTML = html;
    grid.querySelectorAll("[data-date]").forEach(function (cell) {
        cell.onclick = function () { selectedDateText = cell.dataset.date; renderCalendar(); };
    });
}

// Tampilan mingguan: 7 kolom hari, masing-masing berisi daftar kejadian.
function renderWeek() {
    let grid = document.getElementById("calendarGrid");
    grid.className = "calendar-week";
    let monday = mondayOf(displayedDate);
    let sunday = new Date(monday); sunday.setDate(sunday.getDate() + 6);
    let rangeText = monday.toLocaleDateString("id-ID", { day: "numeric", month: "short" }) + " – " + sunday.toLocaleDateString("id-ID", { day: "numeric", month: "long", year: "numeric" });
    document.getElementById("calendarTitle").textContent = rangeText;
    let todayText = dateTextOf(new Date());
    let html = "";
    for (let i = 0; i < 7; i++) {
        let date = new Date(monday); date.setDate(date.getDate() + i);
        let dateText = dateTextOf(date);
        let events = eventsForDate(dateText);
        let dayName = date.toLocaleDateString("id-ID", { weekday: "short" }).replace(".", "");
        let items = events.length ? events.map(eventChip).join("") : '<span class="muted-text">Kosong</span>';
        let dayClass = "calendar-week-day" + (dateText === todayText ? " today" : "") + (dateText === selectedDateText ? " selected" : "");
        html += '<button type="button" class="' + dayClass + '" data-date="' + dateText + '" aria-label="' + escapeHtml(longDateText(dateText)) + '"><span class="calendar-week-day-name">' + escapeHtml(dayName) + ' <strong>' + date.getDate() + "</strong></span>" + items + "</button>";
    }
    grid.innerHTML = html;
    grid.querySelectorAll("[data-date]").forEach(function (cell) {
        cell.onclick = function () { selectedDateText = cell.dataset.date; renderCalendar(); };
    });
}

// Menggambar ulang kalender sesuai mode yang dipilih.
function renderCalendar() {
    if (calendarView === "week") renderWeek(); else renderMonth();
    renderDayDetail();
    document.getElementById("monthViewBtn").classList.toggle("active-view", calendarView === "month");
    document.getElementById("weekViewBtn").classList.toggle("active-view", calendarView === "week");
}

// Navigasi periode: tombol mundur/maju mengikuti mode tampilan.
document.getElementById("prevMonth").onclick = function () {
    if (calendarView === "week") displayedDate.setDate(displayedDate.getDate() - 7);
    else displayedDate.setMonth(displayedDate.getMonth() - 1);
    renderCalendar();
};
document.getElementById("nextMonth").onclick = function () {
    if (calendarView === "week") displayedDate.setDate(displayedDate.getDate() + 7);
    else displayedDate.setMonth(displayedDate.getMonth() + 1);
    renderCalendar();
};
document.getElementById("todayBtn").onclick = function () {
    displayedDate = new Date();
    selectedDateText = dateTextOf(new Date());
    renderCalendar();
};
document.getElementById("monthViewBtn").onclick = function () { calendarView = "month"; displayedDate = new Date(selectedDateText + "T00:00:00"); renderCalendar(); };
document.getElementById("weekViewBtn").onclick = function () { calendarView = "week"; displayedDate = new Date(selectedDateText + "T00:00:00"); renderCalendar(); };
document.getElementById("calendarTypeFilter").onchange = renderCalendar;
document.getElementById("calendarCategoryFilter").onchange = renderCalendar;

// Memuat data dari API PHP (cadangan: localStorage bila server mati).
async function loadCalendarData() {
    try {
        let results = await Promise.all([
            fetch(CALENDAR_API + "tasks.php").then(function (r) { return r.status === 401 ? "unauthorized" : (r.ok ? r.json() : null); }),
            fetch(CALENDAR_API + "schedules.php").then(function (r) { return r.ok ? r.json() : null; })
        ]);
        if (results[0] === "unauthorized") { window.location.href = "../login.html"; return; }
        if (results[0] && Array.isArray(results[0].data)) calendarTasks = results[0].data;
        if (results[1] && Array.isArray(results[1].data)) calendarSchedules = results[1].data;
        if (!results[0] && !results[1]) throw new Error("API tidak tersedia");
    } catch (error) {
        try { calendarTasks = JSON.parse(localStorage.getItem("focusflowTasks")) || []; } catch (e) { calendarTasks = []; }
        try { calendarSchedules = JSON.parse(localStorage.getItem("focusflowSchedules")) || []; } catch (e) { calendarSchedules = []; }
    }
    renderCalendar();
}
loadCalendarData();
