<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Services\BorrowingReminders;
use App\Services\DashboardSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $role = $request->user()->role;
        abort_if($role === null, 403);

        return to_route($role->dashboardRoute());
    }

    public function show(Request $request, DashboardSummary $summary, BorrowingReminders $reminders): View
    {
        $user = $request->user();
        $role = $user->role;

        $intro = match ($role) {
            UserRole::Peminjam => 'Periksa katalog dan pantau permintaan peminjaman Anda.',
            UserRole::Petugas => 'Pantau permintaan masuk, pengembalian, dan pemeriksaan peralatan.',
            UserRole::Admin => 'Kelola unit fisik dan pantau aktivitas inventaris sekolah.',
            UserRole::KepalaSekolah => 'Pantau kondisi peralatan, tren peminjaman, dan tindak lanjut perbaikan.',
        };
        $reminders->forUser($user);

        return view('dashboard', compact('user', 'role', 'intro') + $summary->data($user));
    }
}
