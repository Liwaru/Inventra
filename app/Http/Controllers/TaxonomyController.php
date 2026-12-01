<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\EquipmentType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TaxonomyController extends Controller
{
    public function index(Request $request): View
    {
        $panel = $request->validate(['panel' => ['nullable', Rule::in(['category', 'type'])]])['panel'] ?? null;
        $category = $request->filled('category') ? Category::findOrFail($request->integer('category')) : new Category;
        $type = $request->filled('type') ? EquipmentType::findOrFail($request->integer('type')) : new EquipmentType;
        $panel ??= $category->exists ? 'category' : ($type->exists ? 'type' : null);
        if ($panel !== null) {
            $record = $panel === 'category' ? $category : $type;
            Gate::authorize($record->exists ? 'edit-taxonomy' : 'add-taxonomy');

            return view('inventory.taxonomy-form', [
                'panel' => $panel, 'record' => $record, 'categories' => Category::orderBy('name')->pluck('name', 'id'),
            ]);
        }

        return view('inventory.taxonomy', [
            'categories' => Category::withCount('types')->orderBy('name')->get(),
            'types' => EquipmentType::with('category')->withCount('units')->orderBy('name')->get(),
        ]);
    }

    public function category(Request $request, ?Category $category = null): RedirectResponse|JsonResponse
    {
        $category ??= new Category;
        $unique = Rule::unique('categories', 'name');
        if ($category->exists) {
            $unique->ignore($category);
        }
        $data = $request->validateWithBag('category', ['name' => ['required', 'string', 'max:100', $unique]]);
        try {
            DB::transaction(function () use ($request, $category, $data) {
                $category = $category->exists ? Category::lockForUpdate()->findOrFail($category->id) : $category;
                $category->fill($data)->save();
                ActivityLog::record($request->user(), $category, 'Kategori disimpan');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Kategori ini sudah tersedia.'])->errorBag('category');
        }

        return $this->saved($request, 'taxonomy.index', 'Kategori disimpan.');
    }

    public function type(Request $request, ?EquipmentType $type = null): RedirectResponse|JsonResponse
    {
        $type ??= new EquipmentType;
        $data = $request->validateWithBag('type', [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
        ]);

        $data['brand'] ??= '';
        $data['model'] ??= '';

        try {
            DB::transaction(function () use ($request, $type, $data) {
                if (! Category::lockForUpdate()->find($data['category_id'])) {
                    throw ValidationException::withMessages(['category_id' => 'Kategori sudah tidak aktif.'])->errorBag('type');
                }
                $type = $type->exists ? EquipmentType::lockForUpdate()->findOrFail($type->id) : $type;
                $type->fill($data)->save();
                ActivityLog::record($request->user(), $type, 'Jenis peralatan disimpan');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Jenis peralatan ini sudah tersedia.'])->errorBag('type');
        }

        return $this->saved($request, 'taxonomy.index', 'Jenis peralatan disimpan.');
    }
}
