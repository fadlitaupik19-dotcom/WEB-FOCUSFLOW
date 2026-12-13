// theme.js - Pengaturan tampilan yang tersimpan
// Membaca warna tema, foto latar, dan ukuran teks dari localStorage,
// lalu menerapkannya ke variabel CSS (:root) di semua halaman.
(function () {
    var KEY = "focusflowAppearance";
    var DEFAULTS = { color: "#2563eb", wallpaper: null, fontSize: "15px" };

    function getPrefs() {
        try {
            var stored = JSON.parse(localStorage.getItem(KEY));
            return Object.assign({}, DEFAULTS, stored || {});
        } catch (e) {
            return Object.assign({}, DEFAULTS);
        }
    }

    function hexToRgb(hex) {
        var h = String(hex).replace("#", "");
        if (h.length === 3) h = h.split("").map(function (c) { return c + c; }).join("");
        var n = parseInt(h, 16);
        return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
    }

    function rgbToHex(r, g, b) {
        return "#" + [r, g, b].map(function (v) {
            return Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, "0");
        }).join("");
    }

    function mix(hex, target, amount) {
        var a = hexToRgb(hex), b = hexToRgb(target);
        return rgbToHex(
            a[0] + (b[0] - a[0]) * amount,
            a[1] + (b[1] - a[1]) * amount,
            a[2] + (b[2] - a[2]) * amount
        );
    }

    function shades(color) {
        var accent1 = hexToRgb(mix(color, "#38bdf8", 0.35));
        var accent2 = hexToRgb(mix(color, "#818cf8", 0.35));
        return {
            primary: color,
            primaryDark: mix(color, "#000000", 0.16),
            primarySoft: mix(color, "#ffffff", 0.90),
            navy: mix(color, "#081a33", 0.60),
            navy2: mix(color, "#0f2748", 0.32),
            accent1: "rgba(" + accent1[0] + "," + accent1[1] + "," + accent1[2] + ",.32)",
            accent2: "rgba(" + accent2[0] + "," + accent2[1] + "," + accent2[2] + ",.28)"
        };
    }

    // Menerapkan pengaturan ke variabel CSS agar semua halaman ikut berubah.
    function apply(prefs) {
        var root = document.documentElement;
        var s = shades(prefs.color || DEFAULTS.color);
        root.style.setProperty("--primary", s.primary);
        root.style.setProperty("--primary-dark", s.primaryDark);
        root.style.setProperty("--primary-soft", s.primarySoft);
        root.style.setProperty("--navy", s.navy);
        root.style.setProperty("--navy-2", s.navy2);
        root.style.setProperty("--accent-1", s.accent1);
        root.style.setProperty("--accent-2", s.accent2);
        root.style.setProperty("--base-font", prefs.fontSize || DEFAULTS.fontSize);

        if (prefs.wallpaper && prefs.wallpaper.value) {
            var layer = prefs.wallpaper.type === "image"
                ? 'url("' + prefs.wallpaper.value + '")'
                : prefs.wallpaper.value;
            root.style.setProperty("--welcome-bg",
                "linear-gradient(rgba(255,255,255,.90), rgba(255,255,255,.80)), " + layer);
        } else {
            root.style.removeProperty("--welcome-bg");
        }
    }

    function save(prefs) {
        try {
            localStorage.setItem(KEY, JSON.stringify(prefs));
            apply(prefs);
            return true;
        } catch (e) {
            return false;
        }
    }

    function reset() {
        try { localStorage.removeItem(KEY); } catch (e) { /* abaikan */ }
        apply(Object.assign({}, DEFAULTS));
    }

    window.FocusFlowTheme = {
        get: getPrefs,
        apply: apply,
        save: save,
        reset: reset,
        defaults: DEFAULTS,
        shades: shades
    };

    apply(getPrefs());
})();
