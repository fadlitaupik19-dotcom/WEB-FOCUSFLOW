// sidebar.js - Logika sidebar geser (dipakai semua halaman)
(function () {
    var toggle = document.getElementById("sidebarToggle");
    var overlay = document.getElementById("sidebarOverlay");
    if (!toggle) return;

    try {
        var savedMotivation = JSON.parse(localStorage.getItem("focusflowMotivation"));
        if (savedMotivation) {
            var tipTitle = document.getElementById("tipTitle");
            var tipText = document.getElementById("tipText");
            if (tipTitle && savedMotivation.title) tipTitle.textContent = savedMotivation.title;
            if (tipText && savedMotivation.text) tipText.textContent = savedMotivation.text;
        }
    } catch (e) { /* abaikan */ }

    var mobileQuery = window.matchMedia("(max-width: 850px)");

    function syncAria() {
        var expanded = mobileQuery.matches
            ? document.body.classList.contains("sidebar-open")
            : !document.body.classList.contains("sidebar-closed");
        toggle.setAttribute("aria-expanded", String(expanded));
    }

    // Klik tombol Menu: di HP membuka/menutup drawer, di desktop melipat sidebar.
    toggle.addEventListener("click", function () {
        if (mobileQuery.matches) {
            document.body.classList.toggle("sidebar-open");
        } else {
            document.body.classList.toggle("sidebar-closed");
        }
        syncAria();
    });

    if (overlay) {
        overlay.addEventListener("click", function () {
            document.body.classList.remove("sidebar-open");
            syncAria();
        });
    }

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && mobileQuery.matches) {
            document.body.classList.remove("sidebar-open");
            syncAria();
        }
    });

    document.querySelectorAll("#sidebar a").forEach(function (link) {
        link.addEventListener("click", function () {
            if (mobileQuery.matches) {
                document.body.classList.remove("sidebar-open");
                syncAria();
            }
        });
    });

    // Tombol Keluar: panggil endpoint logout lewat fetch (tanpa pindah
    // folder), lalu kembali ke halaman login di dalam folder frontend.
    document.querySelectorAll("a[data-logout]").forEach(function (link) {
        link.addEventListener("click", function (event) {
            event.preventDefault();
            var inPages = window.location.pathname.indexOf("/pages/") !== -1;
            var logoutUrl = inPages ? "../../backend/auth/logout.php" : "../backend/auth/logout.php";
            var loginUrl = inPages ? "../login.html" : "login.html";
            fetch(logoutUrl, { headers: { "Accept": "application/json" } })
                .catch(function () { /* Tetap ke login meski server tidak menjawab. */ })
                .then(function () { window.location.href = loginUrl; });
        });
    });

    if (mobileQuery.addEventListener) {
        mobileQuery.addEventListener("change", function () {
            document.body.classList.remove("sidebar-open", "sidebar-closed");
            syncAria();
        });
    }

    syncAria();
})();
