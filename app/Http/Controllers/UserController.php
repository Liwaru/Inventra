<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $users = User::query()->when(isset($data['q']), function ($query) use ($data) {
            $search = '%'.$data['q'].'%';
            $query->where(fn ($matches) => $matches->where('name', 'like', $search)->orWhere('username', 'like', $search));
        })->orderBy('name')->paginate(15)->withQueryString();

        return view('users.index', ['users' => $users]);
    }

    public function create(): View
    {
        return $this->form(new User);
    }

    public function edit(User $user): View
    {
        return $this->form($user);
    }

    public function show(User $user): View
    {
        return view('users.detail', compact('user'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        return $this->save($request, new User);
    }

    public function update(Request $request, User $user): RedirectResponse|JsonResponse
    {
        return $this->save($request, $user);
    }

    private function form(User $user): View
    {
        $roles = [];
        foreach (UserRole::cases() as $role) {
            $roles[$role->value] = $role->label();
        }

        return view('users.form', compact('user', 'roles'));
    }

    private function save(Request $request, User $user): RedirectResponse|JsonResponse
    {
        abort_if($user->isDemo(), 403, 'Akun demo dilindungi.');
        $username = Rule::unique('users', 'username');
        $email = Rule::unique('users', 'email');
        if ($user->exists) {
            $username->ignore($user);
            $email->ignore($user);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', $username, function ($attribute, $value, $fail) {
                if (is_string($value) && in_array(mb_strtolower($value), User::DEMO_USERNAMES, true)) {
                    $fail('Username ini dicadangkan untuk akun demo.');
                }
            }],
            'email' => ['required', 'email', 'max:255', $email],
            'role' => ['required', Rule::enum(UserRole::class)],
            'password' => [
                $user->exists ? 'nullable' : 'required', 'string', 'min:12', 'confirmed',
                function ($attribute, $value, $fail) {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('Kata sandi maksimal 72 byte.');
                    }
                },
            ],
        ]);
        $hash = isset($data['password']) ? Hash::make($data['password']) : null;
        try {
            DB::transaction(function () use ($request, $user, $data, $hash) {
                $admins = $user->exists ? User::where('role', UserRole::Admin->value)->orderBy('id')->lockForUpdate()->get() : collect();
                if ($user->exists) {
                    $user = User::query()->lockForUpdate()->findOrFail($user->id);
                    abort_if($user->isDemo(), 403, 'Akun demo dilindungi.');
                    if ($user->role === UserRole::Admin && $data['role'] !== UserRole::Admin->value
                        && ($admins->count() <= 1 || $user->is($request->user()))) {
                        throw ValidationException::withMessages(['role' => 'Role Admin terakhir atau akun yang sedang digunakan tidak dapat diturunkan.']);
                    }
                }
                $previous = $user->role?->value;
                $user->fill(Arr::except($data, ['role', 'password']));
                if ($hash !== null) {
                    $user->password = $hash;
                    $user->remember_token = null;
                    if ($user->exists && config('session.driver') === 'database') {
                        DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)
                            ->where('id', '!=', $request->session()->getId())->delete();
                    }
                }
                $user->role = UserRole::from($data['role']);
                $user->save();
                ActivityLog::record($request->user(), $user, 'Profil pengguna disimpan', $previous, $user->role->value,
                    $previous !== null && $hash !== null ? 'Kata sandi diperbarui.' : null);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'Username atau email sudah digunakan.']);
        }

        return $this->saved($request, 'users.index', 'Profil pengguna disimpan.');
    }
}
