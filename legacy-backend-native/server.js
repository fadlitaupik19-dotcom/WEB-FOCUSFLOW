// server.js - Backend FocusFlow (Node.js, tanpa library tambahan)
//
// Cara menjalankan:
//   node backend/server.js
// Lalu buka http://localhost:3000 di browser.
//
// Backend ini melayani dua hal:
//   1. File frontend (HTML, CSS, JavaScript) dari folder ../frontend
//   2. API JSON untuk menyimpan tugas, jadwal, catatan, dan pengguna.
// Data disimpan sederhana di file data.json (database ala pemula).

const http = require("http");
const fs = require("fs");
const path = require("path");

const PORT = process.env.PORT || 3000;
const FRONTEND_DIR = path.join(__dirname, "..", "frontend");
const DATA_FILE = path.join(__dirname, "data.json");

// Data awal bila file data.json belum ada.
const DEFAULT_DATA = { tasks: [], schedules: [], notes: [], user: null };

// Membaca seluruh data dari data.json.
function loadData() {
  try {
    return Object.assign({}, DEFAULT_DATA, JSON.parse(fs.readFileSync(DATA_FILE, "utf8")));
  } catch (e) {
    return Object.assign({}, DEFAULT_DATA);
  }
}

// Menyimpan seluruh data ke data.json.
function saveData() {
  fs.writeFileSync(DATA_FILE, JSON.stringify(data, null, 2));
}

// Membuat file data.json pertama kali bila belum ada.
if (!fs.existsSync(DATA_FILE)) {
  fs.writeFileSync(DATA_FILE, JSON.stringify(DEFAULT_DATA, null, 2));
}

let data = loadData();

// Memberi id unik pada item baru (tugas/jadwal/catatan tanpa id).
function withId(item) {
  if (!item.id) item.id = Date.now() + Math.floor(Math.random() * 1000);
  return item;
}

// Mengirim jawaban JSON ke browser.
function sendJson(res, status, body) {
  const text = JSON.stringify(body);
  res.writeHead(status, { "Content-Type": "application/json; charset=utf-8" });
  res.end(text);
}

// Membaca isi body request (JSON) lalu mengubahnya menjadi object.
function readBody(req, callback) {
  let chunks = "";
  req.on("data", chunk => { chunks += chunk; });
  req.on("end", () => {
    try {
      callback(chunks ? JSON.parse(chunks) : {});
    } catch (e) {
      callback(null); // JSON tidak valid
    }
  });
}

// Menangani satu koleksi data, misalnya "tasks", "schedules", atau "notes".
// GET  /api/tasks  -> mengambil semua item
// PUT  /api/tasks  -> mengganti semua item (dari frontend)
function handleCollection(req, res, name) {
  if (req.method === "GET") {
    sendJson(res, 200, data[name]);
  } else if (req.method === "PUT") {
    readBody(req, body => {
      if (!Array.isArray(body)) {
        sendJson(res, 400, { error: "Isi data harus berupa array" });
        return;
      }
      data[name] = body.map(withId);
      saveData();
      sendJson(res, 200, data[name]);
    });
  } else {
    sendJson(res, 405, { error: "Metode tidak digunakan" });
  }
}

// Menangani semua alamat yang diawali /api/.
function handleApi(req, res, pathname) {
  if (pathname === "/api/tasks") handleCollection(req, res, "tasks");
  else if (pathname === "/api/schedules") handleCollection(req, res, "schedules");
  else if (pathname === "/api/notes") handleCollection(req, res, "notes");
  else if (pathname === "/api/data") sendJson(res, 200, data);
  else if (pathname === "/api/user") sendJson(res, 200, data.user);
  else if (pathname === "/api/login" && req.method === "POST") {
    // Menyimpan pengguna yang baru login.
    readBody(req, body => {
      if (!body || !body.name) {
        sendJson(res, 400, { error: "Nama wajib diisi" });
        return;
      }
      data.user = {
        name: String(body.name).trim(),
        category: body.category || "",
        loginAt: new Date().toISOString()
      };
      saveData();
      sendJson(res, 200, data.user);
    });
  } else {
    sendJson(res, 404, { error: "Alamat API tidak ditemukan" });
  }
}

// Tipe file sederhana untuk melayani file frontend.
const MIME_TYPES = {
  ".html": "text/html; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".js": "text/javascript; charset=utf-8",
  ".json": "application/json; charset=utf-8",
  ".svg": "image/svg+xml",
  ".png": "image/png",
  ".jpg": "image/jpeg",
  ".ico": "image/x-icon"
};

// Melayani file statis dari folder frontend.
function serveStatic(res, pathname) {
  const relativePath = pathname === "/" ? "index.html" : pathname.slice(1);
  const filePath = path.join(FRONTEND_DIR, relativePath);

  // Mencegah akses ke folder di luar frontend (misalnya ../backend).
  if (!filePath.startsWith(FRONTEND_DIR)) {
    res.writeHead(403, { "Content-Type": "text/plain; charset=utf-8" });
    res.end("Akses ditolak");
    return;
  }

  fs.readFile(filePath, (err, content) => {
    if (err) {
      res.writeHead(404, { "Content-Type": "text/plain; charset=utf-8" });
      res.end("Halaman tidak ditemukan");
      return;
    }
    const type = MIME_TYPES[path.extname(filePath)] || "application/octet-stream";
    res.writeHead(200, { "Content-Type": type });
    res.end(content);
  });
}

// Membuat server dan mengarahkan setiap request.
const server = http.createServer((req, res) => {
  // Izinkan frontend membaca API (termasuk saat dibuka dari file/CORS sederhana).
  res.setHeader("Access-Control-Allow-Origin", "*");
  res.setHeader("Access-Control-Allow-Methods", "GET, POST, PUT, OPTIONS");
  res.setHeader("Access-Control-Allow-Headers", "Content-Type");
  if (req.method === "OPTIONS") {
    res.writeHead(204);
    res.end();
    return;
  }

  const pathname = new URL(req.url, "http://localhost").pathname;
  if (pathname.startsWith("/api/")) {
    handleApi(req, res, pathname);
  } else {
    serveStatic(res, pathname);
  }
});

server.listen(PORT, () => {
  console.log("Server FocusFlow berjalan di http://localhost:" + PORT);
});
