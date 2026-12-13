// streak.js - Fitur streak login harian
// Streak naik bila login di hari berikutnya, dan api berevolusi
// dari stage 0 (belum menyala) sampai stage 5 (legendaris, 30+ hari).
(function () {
    var KEY = "focusflowStreak";

    function pad(n) { return String(n).padStart(2, "0"); }
    function dayKey(date) {
        return date.getFullYear() + "-" + pad(date.getMonth() + 1) + "-" + pad(date.getDate());
    }
    function load() {
        try {
            return JSON.parse(localStorage.getItem(KEY)) || { count: 0, lastDate: null, best: 0 };
        } catch (e) {
            return { count: 0, lastDate: null, best: 0 };
        }
    }
    function save(state) {
        try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* abaikan */ }
    }

    // Menentukan tahap evolusi api dari jumlah hari streak.
    function stageFor(count) {
        if (count >= 30) return { stage: 5, name: "Api Legendaris", message: "30+ hari berturut-turut. Kamu tak terhentikan!" };
        if (count >= 14) return { stage: 4, name: "Api Inferno", message: "Dua minggu berturut-turut. Luar biasa!" };
        if (count >= 7) return { stage: 3, name: "Api Membara", message: "Sudah seminggu lebih. Hebat sekali!" };
        if (count >= 3) return { stage: 2, name: "Api Berkobar", message: "Makin panas! Pertahankan streak-mu." };
        if (count >= 1) return { stage: 1, name: "Api Kecil", message: "Baru mulai — login lagi besok ya!" };
        return { stage: 0, name: "Belum menyala", message: "Login hari ini untuk memulai streak." };
    }

    // Mencatat aktivitas login hari ini (hanya naik sekali per hari).
    function record() {
        var state = load();
        var today = dayKey(new Date());
        if (state.lastDate === today) return state;

        var yesterday = new Date();
        yesterday.setDate(yesterday.getDate() - 1);

        state.count = state.lastDate === dayKey(yesterday) ? (state.count || 0) + 1 : 1;
        state.lastDate = today;
        state.best = Math.max(state.best || 0, state.count);
        save(state);
        return state;
    }

    function updateUI() {
        var state = load();
        var info = stageFor(state.count || 0);
        document.querySelectorAll("[data-streak]").forEach(function (widget) {
            widget.classList.remove("stage-0", "stage-1", "stage-2", "stage-3", "stage-4", "stage-5");
            widget.classList.add("stage-" + info.stage);

            var countEl = widget.querySelector("[data-streak-count]");
            if (countEl) countEl.textContent = state.count || 0;
            var stageEl = widget.querySelector("[data-streak-stage]");
            if (stageEl) stageEl.textContent = info.name;
            var messageEl = widget.querySelector("[data-streak-message]");
            if (messageEl) messageEl.textContent = info.message;
            var bestEl = widget.querySelector("[data-streak-best]");
            if (bestEl) bestEl.textContent = "Terbaik: " + (state.best || 0) + " hari";
        });
        return state;
    }

    window.FocusFlowStreak = { record: record, update: updateUI, get: load, stageFor: stageFor };

    if (document.querySelector("[data-streak]")) {
        record();
        updateUI();
    }
})();
