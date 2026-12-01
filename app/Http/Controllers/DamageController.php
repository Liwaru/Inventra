<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Borrowing;
use App\Models\DamageReport;
use App\Models\EquipmentUnit;
use App\Models\User;
use App\Services\DamageWorkflow;
use App\Support\Photos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DamageController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(DamageReport::STATUSES))]]);
        $query = DamageReport::with(['unit.type', 'reporter']);
        if ($request->user()->role === UserRole::Peminjam) {
            $query->where('reporter_id', $request->user()->id);
        }
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        return view('damage.index', ['reports' => $query->latest('id')->paginate(15)->withQueryString()]);
    }

    public function create(Request $request): View
    {
        $borrower = $request->user()->role === UserRole::Peminjam;
        $loan = null;
        $units = collect();
        if ($borrower || $request->filled('borrowing')) {
            $loan = Borrowing::whereIn('status', ['borrowed', 'returned'])
                ->when($borrower, fn ($query) => $query->where('borrower_id', $request->user()->id))
                ->findOrFail($request->integer('borrowing'));
            $units = $loan->items()->with('unit.type')->whereIn('status', ['borrowed', 'returned'])
                ->whereHas('unit', fn ($query) => $query->whereNull('equipment_units.deleted_at'))->get()
                ->mapWithKeys(fn ($item) => [$item->unit->id => $item->unit->code.' · '.$item->unit->type->name]);
        } else {
            $units = EquipmentUnit::with('type')->orderBy('code')->get()
                ->mapWithKeys(fn ($unit) => [$unit->id => $unit->code.' · '.$unit->type->name]);
        }

        return view('damage.form', compact('loan', 'units'));
    }

    public function store(Request $request, DamageWorkflow $workflow): RedirectResponse
    {
        $borrower = $request->user()->role === UserRole::Peminjam;
        $data = $request->validate([
            'borrowing_id' => [$borrower ? 'required' : 'nullable', 'integer'],
            'equipment_unit_id' => ['required_without:borrowing_id', 'nullable', 'integer', Rule::exists('equipment_units', 'id')->whereNull('deleted_at')],
            'kind' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:3500'],
            'photo' => Photos::RULES,
        ]);
        $photo = Photos::store($request->file('photo'));
        try {
            $report = $workflow->report($request->user(), $data, $photo);
        } catch (Throwable $error) {
            if ($photo !== null) {
                Storage::disk('local')->delete($photo);
            }

            throw $error;
        }

        return to_route('damage.show', $report)->with('status', 'Laporan kerusakan diterima.');
    }

    public function show(Request $request, DamageReport $damage): View
    {
        $this->checkVisibility($request, $damage);

        return view('damage.show', [
            'report' => $damage->load(['unit.type', 'borrowing', 'reporter', 'inspector', 'repairs.assignee']),
            'history' => ActivityLog::where('subject', 'DamageReport')->where('subject_id', $damage->id)->with('actor')->latest('id')->get(),
            'assignees' => $request->user()->can('manage-repairs') ? User::whereIn('role', ['admin', 'petugas'])->orderBy('name')->pluck('name', 'id') : [],
        ]);
    }

    public function photo(Request $request, DamageReport $damage): StreamedResponse
    {
        $this->checkVisibility($request, $damage);

        return Photos::response($damage->photo_path);
    }

    public function inspect(Request $request, DamageReport $damage, string $action, DamageWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'notes' => [$action === 'start' ? 'nullable' : 'required', 'string', 'max:3500'],
            'condition' => [$action === 'confirm' ? 'required' : 'prohibited', Rule::in(['minor', 'major'])],
        ]);
        $workflow->inspect($request->user(), $damage, $action, $data);

        return to_route('damage.show', $damage)->with('status', 'Hasil pemeriksaan disimpan.');
    }

    private function checkVisibility(Request $request, DamageReport $damage): void
    {
        abort_if($request->user()->role === UserRole::Peminjam && $damage->reporter_id !== $request->user()->id, 404);
    }
}
