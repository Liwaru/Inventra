<?php

namespace App\Http\Controllers;

use App\Models\InboxNotification;
use App\Services\BorrowingReminders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InboxController extends Controller
{
    public function index(Request $request, BorrowingReminders $reminders): View
    {
        $reminders->forUser($request->user());
        $query = InboxNotification::where('user_id', $request->user()->id);
        $unread = (clone $query)->whereNull('read_at')->count();
        $notifications = $query->when($request->boolean('unread'), fn ($rows) => $rows->whereNull('read_at'))
            ->latest('id')->paginate(20)->withQueryString();

        return view('inbox.index', compact('notifications', 'unread'));
    }

    public function read(Request $request, InboxNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->newQuery()->whereKey($notification->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        InboxNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
