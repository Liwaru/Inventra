<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AccessMatrix;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccessController extends Controller
{
    public function index(AccessMatrix $matrix): View
    {
        return view('admin.access', ['matrix' => $matrix, 'rules' => AccessMatrix::RULES, 'roles' => UserRole::cases()]);
    }

    public function update(Request $request, AccessMatrix $matrix): RedirectResponse
    {
        $selected = $request->validate(['matrix' => ['accepted'], 'permissions' => ['sometimes', 'array'], 'permissions.*' => ['array'], 'permissions.*.*' => ['accepted']])['permissions'] ?? [];
        foreach ($selected as $role => $abilities) {
            foreach ($abilities as $ability => $checked) {
                if (! in_array($role, AccessMatrix::RULES[$ability][3] ?? [], true)) {
                    throw ValidationException::withMessages(['permissions' => 'Izin ini berada di luar kewenangan role.']);
                }
            }
        }

        DB::transaction(function () use ($request, $matrix, $selected) {
            $admins = User::where('role', UserRole::Admin->value)->orderBy('id')->lockForUpdate()->get();
            abort_unless($admins->contains('id', $request->user()->id), 403);
            $matrix->forget();
            foreach (AccessMatrix::RULES as $ability => [, , $defaults, $eligible]) {
                foreach ($eligible ?? [] as $role) {
                    $target = isset($selected[$role][$ability]);
                    $previous = $matrix->allowedFor($role, $ability);
                    if ($target === $previous) {
                        continue;
                    }
                    $key = ['role' => $role, 'ability' => $ability];
                    if ($target === in_array($role, $defaults, true)) {
                        DB::table('role_permissions')->where($key)->delete();
                    } else {
                        DB::table('role_permissions')->upsert([array_merge($key, ['allowed' => $target, 'created_at' => now(), 'updated_at' => now()])], ['role', 'ability'], ['allowed', 'updated_at']);
                    }
                    ActivityLog::record($request->user(), $request->user(), 'Hak akses diubah', $previous ? 'diizinkan' : 'ditolak', $target ? 'diizinkan' : 'ditolak', "{$role} / {$ability}");
                }
            }
            $matrix->forget();
        }, 3);

        return to_route('access.index')->with('status', 'Perubahan hak akses disimpan.');
    }
}
