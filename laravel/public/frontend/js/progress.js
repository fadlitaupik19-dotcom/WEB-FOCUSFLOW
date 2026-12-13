// progress.js - Logika halaman Progres
// Menghitung total tugas, tugas selesai, dan persentase progres.
let tasks = JSON.parse(localStorage.getItem("focusflowTasks")) || [];
let total = tasks.length;
let done = tasks.filter(task => task.done).length;
// Persentase tugas selesai dari total tugas.
let percent = total == 0 ? 0 : Math.round(done / total * 100);
document.getElementById("totalTasks").textContent = total;
document.getElementById("completedTasks").textContent = done;
document.getElementById("percent").textContent = percent + "%";
document.getElementById("progressBar").style.width = percent + "%";
document.getElementById("progressText").textContent = total == 0 ? "Belum ada tugas." : done + " dari " + total + " tugas selesai.";
