<?php

use App\Enums\UserRole;
use App\Http\Controllers\AccessController;
use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\BorrowingController;
use App\Http\Controllers\DamageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\RepairController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SchoolSessionController;
use App\Http\Controllers\TaxonomyController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'redirect'])->name('dashboard');

    foreach (UserRole::cases() as $role) {
        Route::get('/dashboard/'.$role->value, [DashboardController::class, 'show'])
            ->can('view-role-dashboard', "'{$role->value}'")
            ->name($role->dashboardRoute());
    }

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/hak-akses', [AccessController::class, 'index'])->can('manage-access')->name('access.index');
    Route::put('/hak-akses', [AccessController::class, 'update'])->can('manage-access')->name('access.update');
    Route::get('/jadwal-sesi', [SchoolSessionController::class, 'edit'])->can('manage-school-sessions')->name('school-sessions.edit');
    Route::put('/jadwal-sesi', [SchoolSessionController::class, 'update'])->can('manage-school-sessions')->name('school-sessions.update');
    Route::get('/pulihkan-data', [RecoveryController::class, 'index'])->can('restore-data')->name('recovery.index');
    Route::get('/pulihkan-data/{kind}/{id}', [RecoveryController::class, 'detail'])->whereNumber('id')->can('restore-data')->name('recovery.detail');
    Route::post('/pulihkan-data/{kind}/{id}', [RecoveryController::class, 'restore'])->whereNumber('id')->can('restore-data')->name('recovery.restore');
    Route::get('/arsipkan/{kind}/{id}', [RecoveryController::class, 'confirm'])->whereNumber('id')->name('archive.confirm');
    Route::delete('/arsipkan/{kind}/{id}', [RecoveryController::class, 'destroy'])->whereNumber('id')->name('archive.destroy');

    Route::middleware('can:manage-inventory')->group(function () {
        Route::get('/inventaris/tambah', [InventoryController::class, 'create'])->can('add-inventory')->name('inventory.create');
        Route::post('/inventaris', [InventoryController::class, 'store'])->can('add-inventory')->name('inventory.store');
        Route::get('/inventaris/{unit}/edit', [InventoryController::class, 'edit'])->can('edit-inventory')->name('inventory.edit');
        Route::put('/inventaris/{unit}', [InventoryController::class, 'update'])->can('edit-inventory')->name('inventory.update');
        Route::post('/inventaris/{unit}/nonaktifkan', [InventoryController::class, 'deactivate'])->can('edit-inventory')->name('inventory.deactivate');
        Route::get('/kategori', [TaxonomyController::class, 'index'])->name('taxonomy.index');
        Route::post('/kategori', [TaxonomyController::class, 'category'])->can('add-taxonomy')->name('taxonomy.category.store');
        Route::put('/kategori/{category}', [TaxonomyController::class, 'category'])->can('edit-taxonomy')->name('taxonomy.category.update');
        Route::post('/jenis-alat', [TaxonomyController::class, 'type'])->can('add-taxonomy')->name('taxonomy.type.store');
        Route::put('/jenis-alat/{type}', [TaxonomyController::class, 'type'])->can('edit-taxonomy')->name('taxonomy.type.update');
    });
    Route::middleware('can:view-inventory')->group(function () {
        Route::get('/inventaris', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/inventaris/{unit}', [InventoryController::class, 'show'])->name('inventory.show');
    });
    Route::middleware('can:use-catalog')->group(function () {
        Route::get('/peminjaman/daftar', [BorrowingController::class, 'cart'])->name('borrowings.cart');
        Route::post('/peminjaman/daftar', [BorrowingController::class, 'submitCart'])->block()->name('borrowings.cart.submit');
        Route::post('/peminjaman/daftar/{unit}', [BorrowingController::class, 'add'])->block()->name('borrowings.cart.add');
        Route::delete('/peminjaman/daftar/{unit}', [BorrowingController::class, 'remove'])->whereNumber('unit')->block()->name('borrowings.cart.remove');
        Route::get('/katalog', [InventoryController::class, 'index'])->name('catalog.index');
        Route::get('/katalog/{unit}', [InventoryController::class, 'show'])->name('catalog.show');
    });
    Route::get('/foto/peralatan/{unit}', [InventoryController::class, 'photo'])->can('use-workspace')->name('inventory.photo');

    Route::middleware('can:use-catalog')->group(function () {
        Route::get('/peminjaman/ajukan/{unit}', [BorrowingController::class, 'create'])->name('borrowings.create');
        Route::post('/peminjaman/ajukan/{unit}', [BorrowingController::class, 'store'])->name('borrowings.store');
        Route::post('/peminjaman/{borrowing}/batal', [BorrowingController::class, 'cancel'])->name('borrowings.cancel');
    });
    Route::middleware('can:use-workspace')->group(function () {
        Route::get('/peminjaman', [BorrowingController::class, 'index'])->name('borrowings.index');
        Route::get('/peminjaman/{borrowing}', [BorrowingController::class, 'show'])->name('borrowings.show');
    });
    Route::post('/peminjaman/{borrowing}/proses/{action}', [BorrowingController::class, 'transition'])
        ->whereIn('action', ['approve', 'reject', 'handover', 'return', 'release'])
        ->can('manage-borrowings')->name('borrowings.transition');

    Route::middleware('can:file-damage')->group(function () {
        Route::get('/kerusakan/lapor', [DamageController::class, 'create'])->name('damage.create');
        Route::post('/kerusakan', [DamageController::class, 'store'])->name('damage.store');
    });
    Route::middleware('can:use-workspace')->group(function () {
        Route::get('/kerusakan', [DamageController::class, 'index'])->name('damage.index');
        Route::get('/kerusakan/{damage}', [DamageController::class, 'show'])->name('damage.show');
        Route::get('/kerusakan/{damage}/foto', [DamageController::class, 'photo'])->name('damage.photo');
        Route::get('/notifikasi', [InboxController::class, 'index'])->name('inbox.index');
        Route::post('/notifikasi/baca-semua', [InboxController::class, 'readAll'])->name('inbox.read-all');
        Route::post('/notifikasi/{notification}/baca', [InboxController::class, 'read'])->name('inbox.read');
    });
    Route::post('/kerusakan/{damage}/periksa/{action}', [DamageController::class, 'inspect'])
        ->whereIn('action', ['start', 'confirm', 'reject'])->can('inspect-equipment')->name('damage.inspect');

    Route::middleware('can:view-inventory')->group(function () {
        Route::get('/perbaikan', [RepairController::class, 'index'])->name('repairs.index');
        Route::get('/perbaikan/{repair}', [RepairController::class, 'show'])->name('repairs.show');
    });
    Route::middleware('can:manage-repairs')->group(function () {
        Route::post('/kerusakan/{damage}/perbaikan', [RepairController::class, 'store'])->name('repairs.store');
        Route::post('/perbaikan/{repair}/proses/{action}', [RepairController::class, 'advance'])
            ->whereIn('action', ['assign', 'start', 'submit', 'pass', 'fail', 'irreparable'])->name('repairs.advance');
    });
    Route::get('/laporan', [ReportController::class, 'index'])->can('view-reports')->name('reports.index');
    Route::resource('/pengguna', UserController::class)->parameters(['pengguna' => 'user'])
        ->names('users')->only(['index', 'create', 'store', 'show', 'edit', 'update'])->middleware('can:manage-users');
});
