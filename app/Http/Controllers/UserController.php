<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesPlantOptions;
use App\Models\Department;
use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    use ResolvesPlantOptions;

    public function __construct()
    {
        $this->middleware('role:superadmin')->except(['editPassword', 'updatePassword']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $users = User::with(['role', 'department', 'plant'])->paginate(10);
        return view('users.index', compact('users'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $roles = Role::whereIn('name', ['monitoring_viewer', 'viewer', 'editor', 'admin'])->orderBy('name')->get();
        $departments = Department::where('name', '!=', 'System')->orderBy('name')->get();
        $plants = $this->userSelectablePlants();
        $defaultPlantId = $this->defaultUserPlantId();

        return view('users.create', compact('roles', 'departments', 'plants', 'defaultPlantId'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'role_id' => 'required|exists:roles,id',
            'department_id' => 'required|exists:departments,id',
            'plant_id' => ['required', $this->userPlantValidationRule()],
            'password' => 'required|string|min:8|confirmed',
        ]);

        User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role_id' => $request->role_id,
            'department_id' => $request->department_id,
            'plant_id' => $request->plant_id,
            'status' => true,
        ]);

        return redirect()->route('users.index')->with('success', 'User created. Share the login details with the user privately.');
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        $user->load(['role', 'department', 'plant']);
        return view('users.show', compact('user'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        $roleNames = $user->isSuperAdmin()
            ? ['monitoring_viewer', 'viewer', 'editor', 'admin', 'superadmin']
            : ['monitoring_viewer', 'viewer', 'editor', 'admin'];
        $roles = Role::whereIn('name', $roleNames)->orderBy('name')->get();
        $departments = Department::orderBy('name')->get();
        $plants = $this->userSelectablePlants();
        $defaultPlantId = $this->defaultUserPlantId($user->plant_id);

        return view('users.edit', compact('user', 'roles', 'departments', 'plants', 'defaultPlantId'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'role_id' => 'required|exists:roles,id',
            'department_id' => 'required|exists:departments,id',
            'plant_id' => ['required', $this->userPlantValidationRule()],
            'status' => 'required|boolean',
        ]);

        $user->update([
                'name' => $request->name,
                'email' => $request->email,
                'role_id' => $request->role_id,
                'department_id' => $request->department_id,
                'plant_id' => $request->plant_id,
                'status' => $request->boolean('status'),
        ]);

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    public function resetPassword(Request $request, User $user)
    {
        $request->validate(['password' => 'required|string|min:8|confirmed']);
        DB::transaction(function () use ($request, $user) {
            $user->forceFill(['password' => Hash::make($request->password), 'remember_token' => Str::random(60)])->save();
            Password::broker()->deleteToken($user);
        });

        return redirect()->route('users.edit', $user)->with('success', 'Password updated. Share it with the user privately.');
    }

    public function editPassword()
    {
        return view('users.change-password');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = auth()->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        DB::transaction(function () use ($user, $request) {
            $user->update(['password' => Hash::make($request->password)]);
        });

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Password updated successfully. Please log in again.');
    }

    /**
     * Enable the user.
     */
    public function enable(User $user)
    {
        $user->update(['status' => true]);
        return redirect()->route('users.index')->with('success', 'User enabled.');
    }

    /**
     * Disable the user.
     */
    public function disable(User $user)
    {
        $user->update(['status' => false]);
        return redirect()->route('users.index')->with('success', 'User disabled.');
    }

    public function destroy(User $user)
    {
        if ($user->isSuperAdmin() || $user->is(auth()->user())) {
            return redirect()->route('users.index')->with('error', 'Super Admin accounts cannot be deleted.');
        }

        $deleted = DB::transaction(function () use ($user) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            foreach (['machines', 'parts', 'units', 'categories'] as $table) {
                if (DB::table($table)->where(fn ($query) => $query->where('created_by', $lockedUser->id)->orWhere('updated_by', $lockedUser->id))->exists()) {
                    return false;
                }
            }
            foreach (['purchases', 'issues', 'stock_adjustments'] as $table) {
                if (DB::table($table)->where('created_by', $lockedUser->id)->exists()) {
                    return false;
                }
            }

            Password::broker()->deleteToken($lockedUser);
            $lockedUser->delete();
            return true;
        });

        return redirect()->route('users.index')->with($deleted
            ? ['success' => 'User deleted.']
            : ['error' => 'This user is linked to existing records and cannot be deleted. You can disable the account instead.']);
    }

    private function userSelectablePlants()
    {
        return \App\Models\Plant::whereIn('name', ['All', 'WTY', 'SLB'])
            ->orderByRaw("CASE WHEN name = 'All' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
    }

    private function userSelectablePlantIds(): array
    {
        return $this->userSelectablePlants()->pluck('id')->all();
    }

    private function userPlantValidationRule()
    {
        return Rule::exists('plants', 'id')->where(fn ($query) => $query->whereIn('id', $this->userSelectablePlantIds()));
    }

    private function defaultUserPlantId(?int $currentPlantId = null): ?int
    {
        return $currentPlantId;
    }

}
