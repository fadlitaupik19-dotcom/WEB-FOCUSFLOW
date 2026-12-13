// focus.js - Logika halaman Mode Fokus (Pomodoro)
// Timer fokus: mulai, jeda, reset, preset, serta pengaturan durasi
// fokus dan istirahat (tersimpan di localStorage).
// Hanya sesi fokus yang mencapai nol yang dicatat ke database lewat
// backend/api/focus.php; sesi yang dijeda/reset tidak pernah dihitung.
// Setelah sesi fokus selesai, pengguna bisa menjalankan timer istirahat
// (tidak dicatat sebagai sesi fokus).
let pomodoroSettings = { focusMinutes: 25, breakMinutes: 5 };
try {
    let savedSettings = JSON.parse(localStorage.getItem("focusflowPomodoroSettings")) || {};
    if (Number(savedSettings.focusMinutes) >= 1 && Number(savedSettings.focusMinutes) <= 180) pomodoroSettings.focusMinutes = Number(savedSettings.focusMinutes);
    if (Number(savedSettings.breakMinutes) >= 1 && Number(savedSettings.breakMinutes) <= 60) pomodoroSettings.breakMinutes = Number(savedSettings.breakMinutes);
} catch (error) { /* Pakai bawaan 25 fokus / 5 istirahat. */ }

let seconds = pomodoroSettings.focusMinutes * 60;
let plannedMinutes = pomodoroSettings.focusMinutes; // Durasi sesi fokus yang dipilih (menit).
let sessionRecorded = false; // Penanda agar satu sesi hanya dicatat sekali.
let breakPending = false; // True bila sesi fokus baru selesai dan istirahat belum dimulai.
let breakRunning = false; // True selama timer istirahat berjalan (tidak dicatat).
let timerInterval = null;
let timerDisplay = document.getElementById("timer");

function updateTimer() { let minutes = Math.floor(seconds / 60); let remaining = seconds % 60; timerDisplay.textContent = String(minutes).padStart(2, "0") + ":" + String(remaining).padStart(2, "0"); }
function setMessage(text) { document.getElementById("timerMessage").textContent = text; }

// Tanggal hari ini format YYYY-MM-DD (waktu lokal browser).
function todayText() {
    let now = new Date();
    let month = String(now.getMonth() + 1).padStart(2, "0");
    let day = String(now.getDate()).padStart(2, "0");
    return now.getFullYear() + "-" + month + "-" + day;
}

// Mencatat satu sesi fokus selesai ke database dan localStorage,
// lalu menyegarkan panel statistik bila focus-stats.js sudah dimuat.
function recordFocusSession(minutes) {
    let session = { minutes: minutes, date: todayText() };
    let saved = [];
    try { saved = JSON.parse(localStorage.getItem("focusflowFocusSessions")) || []; } catch (error) { saved = []; }
    saved.push(session);
    localStorage.setItem("focusflowFocusSessions", JSON.stringify(saved));

    fetch("../../backend/api/focus.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(session)
    })
        .then(function (response) {
            if (response.status === 401) { window.location.href = "../login.html"; return; }
            if (typeof loadFocusStats === "function") loadFocusStats(); // Perbarui statistik.
        })
        .catch(function () { /* Server PHP tidak aktif: cadangan localStorage sudah disimpan. */ });
}

// Selesai mencapai nol: fokus dicatat sekali, lalu tawarkan timer istirahat.
function finishTimer() {
    clearInterval(timerInterval); timerInterval = null; seconds = 0; updateTimer();
    if (breakRunning) {
        breakRunning = false;
        seconds = plannedMinutes * 60; updateTimer();
        setMessage("Istirahat selesai. Siap fokus lagi? Tekan Mulai bila siap.");
        return;
    }
    setMessage("Sesi fokus selesai dan sudah dicatat. Istirahat " + pomodoroSettings.breakMinutes + " menit — tekan Mulai untuk timer istirahat.");
    breakPending = true;
    if (!sessionRecorded) { sessionRecorded = true; recordFocusSession(plannedMinutes); }
}

// Memulai timer; setiap detik mengurangi sisa waktu.
function startTimer() {
    if (timerInterval != null) return;
    if (breakPending) { // Mulai sesi istirahat (tidak dicatat sebagai fokus).
        breakPending = false; breakRunning = true;
        seconds = pomodoroSettings.breakMinutes * 60;
        setMessage("Timer istirahat berjalan. Lepaskan layar sejenak.");
    } else if (seconds <= 0) {
        seconds = plannedMinutes * 60; sessionRecorded = false;
        setMessage("Sesi fokus sedang berjalan.");
    } else {
        setMessage(breakRunning ? "Timer istirahat berjalan." : "Sesi fokus sedang berjalan.");
    }
    updateTimer();
    timerInterval = setInterval(function () { seconds--; updateTimer(); if (seconds <= 0) finishTimer(); }, 1000);
}
function pauseTimer() { clearInterval(timerInterval); timerInterval = null; setMessage("Timer dijeda."); }
function resetTimer() {
    pauseTimer();
    breakPending = false; breakRunning = false;
    seconds = plannedMinutes * 60; sessionRecorded = false; updateTimer();
    setMessage("Timer direset.");
}
document.getElementById("startTimer").onclick = startTimer;
document.getElementById("pauseTimer").onclick = pauseTimer;
document.getElementById("resetTimer").onclick = resetTimer;

// Preset durasi (5/15/25 menit) langsung mengubah durasi fokus.
document.querySelectorAll("[data-minutes]").forEach(button => {
    button.onclick = function () {
        pauseTimer();
        plannedMinutes = parseInt(this.dataset.minutes, 10);
        pomodoroSettings.focusMinutes = plannedMinutes;
        document.getElementById("focusMinutesInput").value = plannedMinutes;
        savePomodoroSettings();
        breakPending = false; breakRunning = false;
        seconds = plannedMinutes * 60; sessionRecorded = false; updateTimer();
        setMessage("Durasi diubah.");
    };
});

// Menyimpan pengaturan fokus & istirahat ke localStorage.
function savePomodoroSettings() {
    localStorage.setItem("focusflowPomodoroSettings", JSON.stringify(pomodoroSettings));
}

// Tombol Terapkan pada pengaturan durasi fokus & istirahat.
document.getElementById("applyPomodoroSettings").onclick = function () {
    let focusValue = parseInt(document.getElementById("focusMinutesInput").value, 10);
    let breakValue = parseInt(document.getElementById("breakMinutesInput").value, 10);
    if (!(focusValue >= 1 && focusValue <= 180)) { setMessage("Durasi fokus harus 1-180 menit."); return; }
    if (!(breakValue >= 1 && breakValue <= 60)) { setMessage("Durasi istirahat harus 1-60 menit."); return; }
    pauseTimer();
    pomodoroSettings = { focusMinutes: focusValue, breakMinutes: breakValue };
    plannedMinutes = focusValue;
    breakPending = false; breakRunning = false;
    seconds = plannedMinutes * 60; sessionRecorded = false;
    savePomodoroSettings(); updateTimer();
    setMessage("Pengaturan diterapkan: fokus " + focusValue + " menit, istirahat " + breakValue + " menit.");
};

// Isi kolom pengaturan dari simpanan terakhir saat halaman dibuka.
document.getElementById("focusMinutesInput").value = plannedMinutes;
document.getElementById("breakMinutesInput").value = pomodoroSettings.breakMinutes;
updateTimer();
