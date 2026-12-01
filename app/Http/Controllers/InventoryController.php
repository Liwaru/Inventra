<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\EquipmentType;
use App\Models\EquipmentUnit;
use App\Models\InboxNotification;
use App\Support\Photos;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $catalog = $request->routeIs('catalog.*');
        $statuses = $catalog ? array_diff_key(EquipmentUnit::STATUSES, ['inactive' => true]) : EquipmentUnit::STATUSES;
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'condition' => ['nullable', Rule::in(array_keys(EquipmentUnit::CONDITIONS))],
            'status' => ['nullable', Rule::in(array_keys($statuses))],
        ]);

        $query = EquipmentUnit::query()->with('type.category');
        if ($catalog) {
            $query->where('status', '!=', 'inactive');
        }
        if (isset($filters['q'])) {
            $search = $filters['q'];
            $query->where(fn ($row) => $row->where('code', 'like', "%{$search}%")
                ->orWhereHas('type', fn ($type) => $type->where('name', 'like', "%{$search}%")->orWhere('brand', 'like', "%{$search}%")));
        }
        if ($category = $filters['category'] ?? null) {
            $query->whereHas('type', fn ($type) => $type->where('category_id', $category));
        }
        foreach (['condition', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return view('inventory.index', [
            'catalog' => $catalog, 'statuses' => $statuses,
            'units' => $query->orderBy('code')->paginate(12)->withQueryString(),
            'categories' => Category::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, EquipmentUnit $unit): View
    {
        $catalog = $request->routeIs('catalog.*');
        $this->checkVisibility($request, $unit);

        return view('inventory.show', [
            'unit' => $unit->load('type.category'), 'catalog' => $catalog,
            'history' => $catalog ? collect() : ActivityLog::where('subject', 'EquipmentUnit')
                ->where('subject_id', $unit->id)->with('actor')->latest('id')->limit(30)->get(),
            'loans' => $catalog ? collect() : $unit->borrowings()->with(['borrower', 'items'])->latest('borrowings.id')->limit(20)->get(),
            'damageHistory' => $catalog ? collect() : $unit->damageReports()->latest('id')->limit(20)->get(),
            'canDeactivate' => $request->user()->can('manage-inventory') && $request->user()->can('edit-inventory') && $unit->canDeactivate(),
        ]);
    }

    public function photo(Request $request, EquipmentUnit $unit): StreamedResponse
    {
        Gate::authorize($request->user()->role === UserRole::Peminjam ? 'use-catalog' : 'view-inventory');
        $this->checkVisibility($request, $unit);

        return Photos::response($unit->photo_path);
    }

    public function create(): View
    {
        return $this->form(new EquipmentUnit(['condition' => 'good', 'recorded_on' => today('Asia/Jakarta')]));
    }

    public function edit(EquipmentUnit $unit): View
    {
        return $this->form($unit);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        return $this->save($request, new EquipmentUnit);
    }

    public function update(Request $request, EquipmentUnit $unit): RedirectResponse|JsonResponse
    {
        return $this->save($request, $unit);
    }

    public function deactivate(Request $request, EquipmentUnit $unit): RedirectResponse
    {
        DB::transaction(function () use ($request, $unit) {
            $unit = EquipmentUnit::query()->lockForUpdate()->findOrFail($unit->id);
            if (! $unit->canDeactivate()) {
                throw ValidationException::withMessages(['unit' => 'Unit hanya dapat dinonaktifkan setelah peminjaman dan pemeriksaan aktif selesai.']);
            }

            $previous = $unit->status;
            $unit->update(['status' => 'inactive']);
            $event = ActivityLog::record($request->user(), $unit, 'Alat dinonaktifkan', $previous, 'inactive');
            $this->notifyAdmins($event, $unit);
        });

        return to_route('inventory.show', $unit)->with('status', 'Peralatan dinonaktifkan.');
    }

    private function checkVisibility(Request $request, EquipmentUnit $unit): void
    {
        abort_if($request->user()->role === UserRole::Peminjam && $unit->status === 'inactive', 404);
    }

    private function form(EquipmentUnit $unit): View
    {
        return view('inventory.form', [
            'unit' => $unit,
            'types' => EquipmentType::with('category')->orderBy('name')->get()
                ->mapWithKeys(fn (EquipmentType $type) => [$type->id => $type->displayName().' / '.$type->category->name]),
        ]);
    }

    private function save(Request $request, EquipmentUnit $unit): RedirectResponse|JsonResponse
    {
        $rules = Rule::unique('equipment_units', 'code');
        if ($unit->exists) {
            $rules->ignore($unit);
        }
        $data = $request->validate([
            'equipment_type_id' => ['required', 'integer', Rule::exists('equipment_types', 'id')->whereNull('deleted_at')],
            'code' => ['required', 'string', 'max:40', $rules],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2500'],
            'location' => ['required', 'string', 'max:120'],
            'condition' => ['required', Rule::in(array_keys(EquipmentUnit::CONDITIONS))],
            'recorded_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2500'],
            'photo' => Photos::RULES,
        ]);
        unset($data['photo']);
        $photo = Photos::store($request->file('photo'));
        $oldPhoto = null;

        try {
            $unit = DB::transaction(function () use ($request, $unit, $data, $photo, &$oldPhoto) {
                if (! EquipmentType::lockForUpdate()->find($data['equipment_type_id'])) {
                    throw ValidationException::withMessages(['equipment_type_id' => 'Jenis peralatan sudah tidak aktif.']);
                }
                $existing = $unit->exists;
                $unit = $existing ? EquipmentUnit::query()->lockForUpdate()->findOrFail($unit->id) : $unit;
                $previous = $unit->status;

                if (in_array($previous, ['borrowed', 'repair'], true) && $data['condition'] !== $unit->condition) {
                    throw ValidationException::withMessages(['condition' => 'Gunakan pemeriksaan pengembalian atau perbaikan untuk mengubah kondisi alat ini.']);
                }
                if ($existing && $data['equipment_type_id'] != $unit->equipment_type_id
                    && ($previous === 'borrowed' || $unit->hasCurrentApproval())) {
                    throw ValidationException::withMessages(['equipment_type_id' => 'Jenis unit tidak dapat diganti selama ada peminjaman aktif atau disetujui.']);
                }

                $unit->fill($data);
                if (! $existing || $previous === 'available') {
                    $unit->status = $unit->condition === 'good' ? 'available' : 'repair';
                }
                if ($photo !== null) {
                    $oldPhoto = $unit->photo_path;
                    $unit->photo_path = $photo;
                }
                $unit->save();

                $event = ActivityLog::record($request->user(), $unit, $existing ? 'Inventaris diperbarui' : 'Unit inventaris ditambahkan', $previous, $unit->status);
                if (! $existing || $previous !== $unit->status) {
                    $this->notifyAdmins($event, $unit);
                }

                return $unit;
            }, 3);
        } catch (Throwable $exception) {
            if ($photo !== null) {
                Storage::disk('local')->delete($photo);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['code' => 'Kode inventaris sudah digunakan.']);
            }
            throw $exception;
        }

        if ($oldPhoto !== null) {
            Storage::disk('local')->delete($oldPhoto);
        }

        return $this->saved($request, 'inventory.show', 'Peralatan berhasil disimpan.', $unit);
    }

    private function notifyAdmins(ActivityLog $event, EquipmentUnit $unit): void
    {
        InboxNotification::sendToRoles([UserRole::Admin], "inventory:{$event->id}", $event->event,
            "Unit {$unit->code} · ".EquipmentUnit::STATUSES[$unit->status], route('inventory.show', $unit, false));
    }
}
