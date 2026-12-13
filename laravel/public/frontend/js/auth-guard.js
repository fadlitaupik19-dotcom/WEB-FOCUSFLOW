// auth-guard.js - Melindungi halaman utama: wajib sudah login (PHP Session)
//
// Script ini mengecek status login ke backend/auth/check.php.
// Bila server menjawab 401 (belum login / sesi habis), pengunjung diarahkan
// ke halaman login. Bila server PHP tidak aktif, halaman tetap berjalan
// seperti sebelumnya (data dari localStorage) agar mode offline tidak rusak.
// Perlindungan data yang sesungguhnya tetap di server: setiap endpoint API
// memeriksa session dan hanya mengembalikan data milik pengguna tersebut.
(function () {
    var inPagesFolder = window.location.pathname.replace(/\\/g, "/").indexOf("/pages/") !== -1;
    var checkUrl = inPagesFolder ? "../../backend/auth/check.php" : "../backend/auth/check.php";
    var loginUrl = inPagesFolder ? "../login.html" : "login.html";

    fetch(checkUrl, { headers: { "Accept": "application/json" } })
        .then(function (response) {
            if (response.status === 401) {
                window.location.href = loginUrl;
            }
        })
        .catch(function () { /* Server PHP tidak aktif: abaikan. */ });
})();
