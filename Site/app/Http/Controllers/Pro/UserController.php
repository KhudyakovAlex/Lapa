<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        $users = User::query()
            ->where('status', '!=', 'disabled')
            ->with('roles')
            ->orderBy('id')
            ->get();

        return view('pro.users.index', compact('users'));
    }

    public function create()
    {
        $roles = Role::orderBy('title')->get();

        return view('pro.users.form', ['user' => new User, 'roles' => $roles]);
    }

    public function store(Request $request)
    {
        $data = $this->validateUser($request, null);

        $user = User::create([
            'login' => $data['login'],
            'name' => $data['login'],
            'password' => $data['password'],
            'status' => 'active',
        ]);
        $user->roles()->sync($data['roles'] ?? []);

        return redirect()->route('pro.users.index')->with('status', 'Пользователь создан.');
    }

    public function edit(User $user)
    {
        $roles = Role::orderBy('title')->get();
        $user->load('roles');

        return view('pro.users.form', compact('user', 'roles'));
    }

    public function update(Request $request, User $user)
    {
        if ($user->isAdmin()) {
            $data = $request->validate(['password' => ['nullable', 'string', 'min:6']]);
            if (! empty($data['password'])) {
                $user->update(['password' => $data['password']]);
            }

            return redirect()->route('pro.users.index')->with('status', 'Пароль обновлён.');
        }

        $data = $this->validateUser($request, $user);

        $user->update([
            'login' => $data['login'],
            'status' => $data['status'] ?? $user->status,
            ...(! empty($data['password']) ? ['password' => $data['password'], 'must_change_password' => true] : []),
        ]);
        $user->roles()->sync($data['roles'] ?? []);

        return redirect()->route('pro.users.index')->with('status', 'Пользователь обновлён.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->isAdmin() || $user->id === $request->user()->id) {
            abort(403);
        }

        $user->update(['status' => 'disabled', 'disabled_at' => now()]);

        return redirect()->route('pro.users.index')->with('status', 'Пользователь отключён.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUser(Request $request, ?User $user): array
    {
        $request->merge(['login' => mb_strtolower(trim((string) $request->input('login')))]);

        return $request->validate([
            'login' => [
                'required', 'string', 'regex:/^[a-z0-9._]{3,32}$/',
                Rule::unique('users', 'login')->ignore($user?->id),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value === 'admin') {
                        $fail('Логин admin зарезервирован.');
                    }
                },
            ],
            'password' => $user ? ['nullable', 'string', 'min:6'] : ['required', 'string', 'min:6'],
            'status' => ['nullable', Rule::in(['invited', 'active', 'blocked'])],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ]);
    }
}
