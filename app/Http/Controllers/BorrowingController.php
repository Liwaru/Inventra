<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Borrowing;
use App\Models\EquipmentUnit;
use App\Services\BorrowingWorkflow;
use App\Support\SchoolSchedule;
use App\Support\SchoolTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BorrowingController extends Controller
{
    public const CART = 'borrowing.unit_ids';

    private const MAX_UNITS = 30;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Borrowing::DISPLAY_STATUSES))],
            'late' => ['nullable', 'boolean'],
            'scheduled_return' => ['nullable', 'boolean'],
            'school_date' => ['nullable', 'date_format:Y-m-d'],
            'session' => ['nullable', 'integer', 'between:1,5'],
            'end_session' => ['nullable', 'integer', 'between:1,5'],
        ]);
        $query = Borrowing::with(['items.unit.type', 'borrower']);
        if ($request->user()->role === UserRole::Peminjam) {
            $query->where('borrower_id', $request->user()->id);
        }
        if (isset($filters['status'])) {
            $query->withDisplayStatus($filters['status']);
        }
        if ($request->boolean('late')) {
            $query->late();
        }
        if ($request->boolean('scheduled_return')) {
            $query->whereHas('items', fn ($items) => $items->awaitingScheduledReturn());
        }
        if (isset($filters['school_date'])) {
            SchoolSchedule::dueDate($query, '=', $filters['school_date']);
        }
        if (isset($filters['session'])) {
            $query->where('start_session', '<=', $filters['session'])->where('end_session', '>=', $filters['session']);
        }
        if (isset($filters['end_session'])) {
            $query->where('end_session', $filters['end_session']);
        }

        return view('borrowings.index', ['loans' => $query->latest('id')->paginate(15)->withQueryString()]);
    }

    public function show(Request $request, Borrowing $borrowing): View
    {
        $this->checkVisibility($request, $borrowing);

        return view('borrowings.show', [
            'loan' => $borrowing->load(['items.unit.type', 'items.handoverOfficer', 'items.returnOfficer', 'borrower', 'decisionOfficer']),
            'history' => ActivityLog::where('subject', 'Borrowing')->where('subject_id', $borrowing->id)->with('actor')->latest('id')->get(),
        ]);
    }

    public function create(EquipmentUnit $unit): View
    {
        abort_unless($unit->isAvailable(), 404);

        return $this->form([$unit->id], $unit);
    }

    public function store(Request $request, EquipmentUnit $unit, BorrowingWorkflow $workflow): RedirectResponse
    {
        $loan = $workflow->submit($request->user(), [$unit->id], $request->validate($this->scheduleRules()));

        return to_route('borrowings.show', $loan)->with('status', 'Pengajuan peminjaman berhasil dikirim.');
    }

    public function cart(Request $request): View
    {
        return $this->form($request->session()->get(self::CART, []));
    }

    public function add(Request $request, EquipmentUnit $unit): RedirectResponse
    {
        $ids = $request->session()->get(self::CART, []);
        if (! $unit->isAvailable()) {
            throw ValidationException::withMessages(['unit' => "Unit {$unit->code} tidak tersedia."]);
        }
        if (! in_array($unit->id, $ids, true)) {
            if (count($ids) >= self::MAX_UNITS) {
                throw ValidationException::withMessages(['unit' => 'Satu pengajuan dapat memuat maksimal '.self::MAX_UNITS.' unit.']);
            }
            $ids[] = $unit->id;
            $request->session()->put(self::CART, $ids);
        }

        return back()->with('status', "Unit {$unit->code} ada di daftar peminjaman.");
    }

    public function remove(Request $request, int $unit): RedirectResponse
    {
        $ids = array_values(array_diff($request->session()->get(self::CART, []), [$unit]));
        $request->session()->put(self::CART, $ids);

        return to_route('borrowings.cart')->with('status', 'Unit dihapus dari daftar.');
    }

    public function submitCart(Request $request, BorrowingWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate($this->scheduleRules() + [
            'unit_ids' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_UNITS],
            'unit_ids.*' => ['required', 'integer', 'distinct', 'exists:equipment_units,id'],
        ]);
        $ids = array_map('intval', $data['unit_ids']);
        $selected = $request->session()->get(self::CART, []);
        sort($ids, SORT_NUMERIC);
        sort($selected, SORT_NUMERIC);
        if ($ids !== $selected) {
            throw ValidationException::withMessages(['unit' => 'Daftar pilihan berubah. Periksa kembali unit sebelum mengonfirmasi.']);
        }
        $loan = $workflow->submit($request->user(), $ids, $data);
        $request->session()->forget(self::CART);

        return to_route('borrowings.show', $loan)->with('status', 'Pengajuan peminjaman berhasil dikirim.');
    }

    private function form(array $ids, ?EquipmentUnit $single = null): View
    {
        $units = EquipmentUnit::with('type.category')->whereKey($ids)->orderBy('code')->get();

        return view('borrowings.form', [
            'units' => $units,
            'missing' => array_diff($ids, $units->modelKeys()),
            'single' => $single, 'today' => today(SchoolTime::ZONE)->toDateString(),
            'sessions' => SchoolSchedule::sessions(),
        ]);
    }

    private function scheduleRules(): array
    {
        return [
            'purpose' => ['required', 'string', 'max:2500'], 'notes' => ['nullable', 'string', 'max:2500'],
            'school_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today(SchoolTime::ZONE)->toDateString()],
            'start_session' => ['required', 'integer', 'between:1,5'],
            'end_session' => ['required', 'integer', 'between:1,5', 'gte:start_session'],
        ];
    }

    public function transition(Request $request, Borrowing $borrowing, string $action, BorrowingWorkflow $workflow): RedirectResponse
    {
        $workflow->transition($request->user(), $borrowing, $action, $request->validate(match ($action) {
            'reject' => ['reason' => ['required', 'string', 'max:2500']],
            'handover', 'return' => [
                'item_id' => ['nullable', 'integer'],
                'condition' => ['required', Rule::in(array_keys(EquipmentUnit::CONDITIONS))],
                'notes' => ['nullable', 'string', 'max:2500'],
            ],
            'release' => ['item_id' => ['required', 'integer']],
            'approve' => [],
        }));

        return to_route('borrowings.show', $borrowing)->with('status', 'Status peminjaman diperbarui.');
    }

    public function cancel(Request $request, Borrowing $borrowing, BorrowingWorkflow $workflow): RedirectResponse
    {
        $this->checkVisibility($request, $borrowing);
        $workflow->transition($request->user(), $borrowing, 'cancel', []);

        return to_route('borrowings.show', $borrowing)->with('status', 'Peminjaman dibatalkan.');
    }

    private function checkVisibility(Request $request, Borrowing $borrowing): void
    {
        abort_if($request->user()->role === UserRole::Peminjam && $borrowing->borrower_id !== $request->user()->id, 404);
    }
}
