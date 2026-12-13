// profile.js - Logika halaman Profil
// Menampilkan info akun dari backend/api/profile.php, lalu menangani
// ubah nama/email (PUT), ganti kata sandi (POST ?action=password),
// dan unggah/hapus foto profil (POST multipart ?action=photo).
const PROFILE_API = "../../backend/api/profile.php";
let currentProfile = null; // Data profil terakhir yang dimuat dari server.

let infoName = document.getElementById("infoName");
let infoEmail = document.getElementById("infoEmail");
let infoCategory = document.getElementById("infoCategory");
let infoCreated = document.getElementById("infoCreated");
let profilePhotoImg = document.getElementById("profilePhotoImg");
let profileInitials = document.getElementById("profileInitials");
let inputName = document.getElementById("inputName");
let inputEmail = document.getElementById("inputEmail");
let removePhotoBtn = document.getElementById("removePhotoBtn");

// Menampilkan pesan berhasil/gagal pada elemen pesan yang dipilih.
function showMessage(elementId, text, isError) {
    let element = document.getElementById(elementId);
    element.textContent = text;
    element.className = "message " + (isError ? "error" : "success");
}

// Bila server menjawab 401, sesi login habis: kembali ke halaman login.
function redirectIfUnauthorized(response) {
    if (response && response.status === 401) { window.location.href = "../login.html"; return true; }
    return false;
}

// Membuat teks dari jawaban server (JSON error atau pesan bawaan).
async function responseMessage(response, fallback) {
    let payload = await response.json().catch(function () { return null; });
    return { payload: payload, message: (payload && (payload.error || payload.message)) || fallback };
}

// Dua huruf awal nama sebagai cadangan bila belum ada foto.
function initialsOf(name) {
    return String(name || "?").trim().split(/\s+/).slice(0, 2).map(function (word) { return word.charAt(0).toUpperCase(); }).join("") || "?";
}

// Menampilkan data profil ke header halaman dan formulir.
function renderProfile(profile) {
    currentProfile = profile;
    infoName.textContent = profile.name || "-";
    infoEmail.textContent = profile.email || "-";
    infoCategory.textContent = profile.category || "-";
    if (profile.created_at) {
        infoCreated.textContent = new Date(String(profile.created_at).replace(" ", "T")).toLocaleDateString("id-ID", { day: "numeric", month: "long", year: "numeric" });
    }
    inputName.value = profile.name || "";
    inputEmail.value = profile.email || "";
    profileInitials.textContent = initialsOf(profile.name);
    if (profile.photo_path) {
        profilePhotoImg.src = "../uploads/profiles/" + profile.photo_path;
        profilePhotoImg.hidden = false;
        profileInitials.hidden = true;
        removePhotoBtn.hidden = false;
    } else {
        profilePhotoImg.hidden = true;
        profilePhotoImg.removeAttribute("src");
        profileInitials.hidden = false;
        removePhotoBtn.hidden = true;
    }
}

// Memuat profil dari server.
async function loadProfile() {
    try {
        const response = await fetch(PROFILE_API);
        if (redirectIfUnauthorized(response)) return;
        let result = await responseMessage(response, "Profil gagal dimuat.");
        if (!response.ok || !result.payload || !result.payload.data) throw new Error(result.message);
        renderProfile(result.payload.data);
    } catch (error) {
        showMessage("profileMessage", "Profil belum bisa dimuat. Pastikan server PHP dan database aktif.", true);
    }
}

// Formulir nama & email.
document.getElementById("profileForm").addEventListener("submit", async function (event) {
    event.preventDefault();
    try {
        const response = await fetch(PROFILE_API, {
            method: "PUT",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ name: inputName.value.trim(), email: inputEmail.value.trim() })
        });
        if (redirectIfUnauthorized(response)) return;
        let result = await responseMessage(response, "Profil gagal disimpan.");
        if (!response.ok || !result.payload || !result.payload.success) throw new Error(result.message);
        renderProfile(result.payload.data);
        showMessage("profileMessage", "Profil berhasil diperbarui.", false);
    } catch (error) {
        showMessage("profileMessage", error.message || "Profil gagal disimpan.", true);
    }
});

// Pratinjau foto langsung saat berkas dipilih.
document.getElementById("photoInput").addEventListener("change", function () {
    let preview = document.getElementById("photoPreview");
    if (this.files && this.files[0]) {
        preview.src = URL.createObjectURL(this.files[0]);
        preview.hidden = false;
    } else {
        preview.hidden = true;
    }
});

// Formulir unggah foto (FormData, tanpa header Content-Type manual).
document.getElementById("photoForm").addEventListener("submit", async function (event) {
    event.preventDefault();
    let input = document.getElementById("photoInput");
    if (!input.files || !input.files[0]) { showMessage("photoMessage", "Pilih foto terlebih dahulu.", true); return; }
    let formData = new FormData();
    formData.append("photo", input.files[0]);
    try {
        const response = await fetch(PROFILE_API + "?action=photo", { method: "POST", body: formData });
        if (redirectIfUnauthorized(response)) return;
        let result = await responseMessage(response, "Foto gagal diunggah.");
        if (!response.ok || !result.payload || !result.payload.success) throw new Error(result.message);
        renderProfile(result.payload.data);
        document.getElementById("photoPreview").hidden = true;
        this.reset();
        showMessage("photoMessage", "Foto profil berhasil diperbarui.", false);
    } catch (error) {
        showMessage("photoMessage", error.message || "Foto gagal diunggah.", true);
    }
});

// Tombol hapus foto.
removePhotoBtn.onclick = async function () {
    if (!confirm("Hapus foto profil?")) return;
    try {
        const response = await fetch(PROFILE_API + "?action=remove_photo", { method: "POST", headers: { "Content-Type": "application/json" }, body: "{}" });
        if (redirectIfUnauthorized(response)) return;
        let result = await responseMessage(response, "Foto gagal dihapus.");
        if (!response.ok || !result.payload || !result.payload.success) throw new Error(result.message);
        renderProfile(result.payload.data);
        showMessage("photoMessage", "Foto profil berhasil dihapus.", false);
    } catch (error) {
        showMessage("photoMessage", error.message || "Foto gagal dihapus.", true);
    }
};

// Formulir ganti kata sandi.
document.getElementById("passwordForm").addEventListener("submit", async function (event) {
    event.preventDefault();
    let oldPassword = document.getElementById("oldPassword").value;
    let newPassword = document.getElementById("newPassword").value;
    let confirmPassword = document.getElementById("confirmPassword").value;
    if (newPassword.length < 6) { showMessage("passwordMessage", "Kata sandi baru minimal 6 karakter.", true); return; }
    if (newPassword !== confirmPassword) { showMessage("passwordMessage", "Konfirmasi kata sandi baru tidak sama.", true); return; }
    try {
        const response = await fetch(PROFILE_API + "?action=password", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ old_password: oldPassword, new_password: newPassword, confirm_password: confirmPassword })
        });
        if (redirectIfUnauthorized(response)) return;
        let result = await responseMessage(response, "Kata sandi gagal diubah.");
        if (!response.ok || !result.payload || !result.payload.success) throw new Error(result.message);
        this.reset();
        showMessage("passwordMessage", "Kata sandi berhasil diubah.", false);
    } catch (error) {
        showMessage("passwordMessage", error.message || "Kata sandi gagal diubah.", true);
    }
});

loadProfile();
