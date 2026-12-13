// appearance.js - Logika halaman Tampilan
// Mengatur warna tema, foto latar, ukuran teks, dan kata motivasi.
// Penyimpanan dilakukan lewat FocusFlowTheme (theme.js).
var WALLPAPER_PRESETS = [
    "linear-gradient(135deg,#2563eb,#0ea5e9)",
    "linear-gradient(135deg,#7c3aed,#db2777)",
    "linear-gradient(135deg,#059669,#84cc16)",
    "linear-gradient(135deg,#ea580c,#f59e0b)"
];

var appearanceMessage = document.getElementById("appearanceMessage");
var uploadInput = document.getElementById("wallpaperUpload");
var removeButton = document.getElementById("removeWallpaper");
var preview = document.getElementById("wallpaperPreview");
var motivationTitleInput = document.getElementById("motivationTitle");
var motivationTextInput = document.getElementById("motivationText");
var MOTIVATION_KEY = "focusflowMotivation";
var DEFAULT_MOTIVATION = { title: "Pelan-pelan saja 🌱", text: "Tak harus menyelesaikan semuanya sekaligus." };

function applyMotivation(motivation) {
    var tipTitle = document.getElementById("tipTitle");
    var tipText = document.getElementById("tipText");
    if (tipTitle) tipTitle.textContent = motivation.title;
    if (tipText) tipText.textContent = motivation.text;
}

function loadMotivationInputs() {
    try {
        var saved = JSON.parse(localStorage.getItem(MOTIVATION_KEY));
        if (saved) {
            motivationTitleInput.value = saved.title || "";
            motivationTextInput.value = saved.text || "";
        }
    } catch (e) { /* abaikan */ }
}

function showMessage(text) {
    if (appearanceMessage) appearanceMessage.textContent = text;
}

function syncAppearanceUI(prefs) {
    document.querySelectorAll(".swatch").forEach(function (btn) {
        var active = btn.dataset.color.toLowerCase() === String(prefs.color).toLowerCase();
        btn.classList.toggle("active", active);
        btn.setAttribute("aria-pressed", String(active));
    });

    document.querySelectorAll(".wallpaper-option").forEach(function (btn) {
        var index = parseInt(btn.dataset.wallpaperIndex, 10);
        var active = false;
        if (index === -1) active = !prefs.wallpaper;
        else if (prefs.wallpaper && prefs.wallpaper.type === "gradient") {
            active = prefs.wallpaper.value === WALLPAPER_PRESETS[index];
        }
        btn.classList.toggle("active", active);
        btn.setAttribute("aria-pressed", String(active));
    });

    var isPhoto = !!(prefs.wallpaper && prefs.wallpaper.type === "image");
    removeButton.hidden = !isPhoto;
    preview.hidden = !isPhoto;
    if (isPhoto) {
        preview.style.backgroundImage = 'url("' + prefs.wallpaper.value + '")';
    } else {
        preview.style.backgroundImage = "";
    }

    document.querySelectorAll(".font-option").forEach(function (btn) {
        var active = btn.dataset.fontSize === prefs.fontSize;
        btn.classList.toggle("active", active);
        btn.setAttribute("aria-pressed", String(active));
    });
}

function updateAppearance(mutator, successText) {
    var prefs = window.FocusFlowTheme.get();
    mutator(prefs);
    if (window.FocusFlowTheme.save(prefs)) {
        syncAppearanceUI(prefs);
        showMessage(successText);
    } else {
        showMessage("Penyimpanan penuh. Coba foto yang lebih kecil atau hapus foto lain.");
    }
}

document.querySelectorAll(".swatch").forEach(function (btn) {
    btn.addEventListener("click", function () {
        updateAppearance(function (prefs) { prefs.color = btn.dataset.color; }, "Warna tema diterapkan.");
    });
});

document.querySelectorAll(".wallpaper-option").forEach(function (btn) {
    btn.addEventListener("click", function () {
        var index = parseInt(btn.dataset.wallpaperIndex, 10);
        updateAppearance(function (prefs) {
            prefs.wallpaper = index === -1 ? null : { type: "gradient", value: WALLPAPER_PRESETS[index] };
        }, index === -1 ? "Foto latar dihapus." : "Foto latar galeri diterapkan.");
    });
});

// Memperkecil foto dari galeri sebelum disimpan agar muat di localStorage.
function compressPhoto(file) {
    return new Promise(function (resolve, reject) {
        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
            var max = 1600;
            var scale = Math.min(1, max / Math.max(img.width, img.height));
            var canvas = document.createElement("canvas");
            canvas.width = Math.max(1, Math.round(img.width * scale));
            canvas.height = Math.max(1, Math.round(img.height * scale));
            canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
            URL.revokeObjectURL(url);
            resolve(canvas.toDataURL("image/jpeg", 0.82));
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            reject(new Error("read"));
        };
        img.src = url;
    });
}

uploadInput.addEventListener("change", function () {
    var file = uploadInput.files && uploadInput.files[0];
    if (!file) return;
    compressPhoto(file).then(function (dataUrl) {
        updateAppearance(function (prefs) {
            prefs.wallpaper = { type: "image", value: dataUrl };
        }, "Foto dari galeri diterapkan sebagai latar sambutan.");
    }).catch(function () {
        showMessage("Foto tidak dapat dibaca. Coba file gambar lain.");
    }).finally(function () {
        uploadInput.value = "";
    });
});

removeButton.addEventListener("click", function () {
    updateAppearance(function (prefs) { prefs.wallpaper = null; }, "Foto latar dihapus.");
});

document.querySelectorAll(".font-option").forEach(function (btn) {
    btn.addEventListener("click", function () {
        updateAppearance(function (prefs) { prefs.fontSize = btn.dataset.fontSize; }, "Ukuran teks diterapkan.");
    });
});

document.getElementById("saveMotivation").addEventListener("click", function () {
    var title = motivationTitleInput.value.trim();
    var text = motivationTextInput.value.trim();
    if (!title && !text) {
        try { localStorage.removeItem(MOTIVATION_KEY); } catch (e) { /* abaikan */ }
        applyMotivation(DEFAULT_MOTIVATION);
        showMessage("Kata motivasi dikembalikan ke default.");
        return;
    }
    var motivation = {
        title: title || DEFAULT_MOTIVATION.title,
        text: text || DEFAULT_MOTIVATION.text
    };
    try {
        localStorage.setItem(MOTIVATION_KEY, JSON.stringify(motivation));
    } catch (e) {
        showMessage("Penyimpanan penuh, kata motivasi tidak tersimpan.");
        return;
    }
    applyMotivation(motivation);
    showMessage("Kata motivasi disimpan dan tampil di sidebar semua halaman.");
});

document.getElementById("resetAppearance").addEventListener("click", function () {
    window.FocusFlowTheme.reset();
    try { localStorage.removeItem(MOTIVATION_KEY); } catch (e) { /* abaikan */ }
    motivationTitleInput.value = "";
    motivationTextInput.value = "";
    applyMotivation(DEFAULT_MOTIVATION);
    syncAppearanceUI(window.FocusFlowTheme.get());
    showMessage("Tampilan diatur ulang ke default.");
});

syncAppearanceUI(window.FocusFlowTheme.get());
loadMotivationInputs();
