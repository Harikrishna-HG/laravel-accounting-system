<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        $users = User::with('role')->latest()->paginate(10);
        return view('dashboard.pages.users.index', compact('users'));
    }

    public function create()
    {
        $roles = $this->assignableRoles();
        return view('dashboard.pages.users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:8|confirmed',
            'role_id' => 'nullable|exists:roles,id',
        ]);

        $this->authorizeRole(Role::find($validated['role_id'] ?? null));

        $validated['password'] = Hash::make($validated['password']);

        User::create($validated);

        return redirect()->route('dashboard.users.index')
            ->with('success', 'प्रयोगकर्ता सफलतापूर्वक सिर्जना गरियो।');
    }

    public function edit(User $user)
    {
        $this->authorizeRole($user->role);

        $roles = $this->assignableRoles();
        return view('dashboard.pages.users.edit', compact('user', 'roles'));
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeRole($user->role);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|min:8|confirmed',
            'role_id' => 'nullable|exists:roles,id',
        ]);

        $this->authorizeRole(Role::find($validated['role_id'] ?? null));

        if ($request->filled('password')) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        return redirect()->route('dashboard.users.index')
            ->with('success', 'प्रयोगकर्ता सफलतापूर्वक अद्यावधिक गरियो।');
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('dashboard.users.index')
                ->with('error', 'तपाईं आफैलाई मेटाउन सक्नुहुन्न।');
        }

        $this->authorizeRole($user->role);

        $user->delete();

        return redirect()->route('dashboard.users.index')
            ->with('success', 'प्रयोगकर्ता सफलतापूर्वक मेटाइयो।');
    }

    /**
     * Roles the signed-in account may hand out.
     */
    private function assignableRoles()
    {
        return Role::with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $role) => auth()->user()->canManageAccountsWithRole($role))
            ->values();
    }

    private function authorizeRole(?Role $role): void
    {
        abort_unless(
            auth()->user()->canManageAccountsWithRole($role),
            403,
            'तपाईंसँग यो कार्य गर्न अनुमति छैन।'
        );
    }
}
