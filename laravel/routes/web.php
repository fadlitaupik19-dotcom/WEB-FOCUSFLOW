<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\FocusController;
use App\Http\Controllers\Api\FocusStatsController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Akar situs langsung membuka aplikasi frontend (auth-guard akan
// mengarahkan ke halaman login bila belum masuk).
Route::redirect('/', '/frontend/index.html');

// ---------------------------------------------------------------------------
// Route API FocusFlow.
//
// Alamat dipertahankan persis sama dengan versi PHP native
// (backend/auth/*.php dan backend/api/*.php) supaya halaman frontend
// yang sudah ada bisa langsung dipakai tanpa diubah alamatnya.
// Route ini memakai middleware "web" agar login tersimpan di session Laravel.
// ---------------------------------------------------------------------------

// Autentikasi
Route::match(['GET', 'POST'], 'backend/auth/login.php', [AuthController::class, 'login']);
Route::match(['GET', 'POST'], 'backend/auth/register.php', [AuthController::class, 'register']);
Route::match(['GET', 'POST'], 'backend/auth/logout.php', [AuthController::class, 'logout']);
Route::get('backend/auth/check.php', [AuthController::class, 'check']);

// Data pengguna (method dibedakan di dalam masing-masing controller)
Route::match(['GET', 'POST', 'PUT', 'DELETE'], 'backend/api/tasks.php', [TaskController::class, 'handle']);
Route::match(['GET', 'POST', 'PUT', 'DELETE'], 'backend/api/schedules.php', [ScheduleController::class, 'handle']);
Route::match(['GET', 'POST', 'PUT', 'DELETE'], 'backend/api/notes.php', [NoteController::class, 'handle']);
Route::match(['GET', 'POST'], 'backend/api/focus.php', [FocusController::class, 'handle']);
Route::match(['GET', 'POST'], 'backend/api/focus_stats.php', [FocusStatsController::class, 'handle']);
Route::get('backend/api/report.php', [ReportController::class, 'handle']);
Route::match(['GET', 'POST', 'PUT', 'DELETE'], 'backend/api/notifications.php', [NotificationController::class, 'handle']);
Route::match(['GET', 'POST', 'PUT'], 'backend/api/profile.php', [ProfileController::class, 'handle']);
Route::get('backend/api/export.php', [ExportController::class, 'handle']);
Route::match(['GET', 'POST'], 'backend/api/backup.php', [BackupController::class, 'handle']);
