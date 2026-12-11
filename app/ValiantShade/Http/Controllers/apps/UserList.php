<?php

namespace App\ValiantShade\Http\Controllers\apps;

use App\Models\PlayerXp;
use App\Models\User;
use App\Models\Role;
use App\ValiantShade\Http\Controllers\Controller;
use App\ValiantShade\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserList extends Controller
{
    protected function canManageUsers(?string $action = 'read'): bool
    {
        $user = auth()->user();
        if (! $user) {
            return true;
        }
        if ($user->isAdmin()) {
            return true;
        }

        return match ($action) {
            'create' => $user->hasPermission('users.create'),
            'update' => $user->hasPermission('users.update'),
            'delete' => $user->hasPermission('users.delete'),
            default => $user->hasPermission('users.read') || $user->hasPermission('users.all'),
        };
    }

    public function index()
    {
        $currentUser = auth()->user();
        $isAdmin = $currentUser ? ($currentUser->isAdmin() || $currentUser->hasPermission('users.all') || $currentUser->hasPermission('users.read')) : true;
        // Export and user creation are limited to real administrators.
        $isSiteAdmin = (bool) $currentUser?->isAdmin();
        $canManageRoles = Schema::hasTable('roles') && ($currentUser ? ($currentUser->isAdmin() || $currentUser->hasPermission('roles.all') || $currentUser->hasPermission('roles.read')) : false);

        // Counts use the same role list as the table (assigned roles, else the legacy role column).
        $roleSlugs = User::with('roles')->get()->map(fn (User $u) => $u->ordered_roles->pluck('slug')->map(fn ($s) => strtoupper((string) $s)));
        $totalUsers = $roleSlugs->count();
        $adminUsers = $roleSlugs->filter(fn ($slugs) => $slugs->contains('ADMIN'))->count();
        $bailiffUsers = $roleSlugs->filter(fn ($slugs) => $slugs->contains(fn ($s) => str_contains($s, 'BAILIFF')))->count();
        $standardUsers = $roleSlugs->filter(fn ($slugs) => $slugs->first() === 'PLAYER')->count();
        $activeUsers = User::where('status', 1)->count();
        $pendingUsers = User::where('status', 2)->count();

        $roles = Schema::hasTable('roles')
            ? Role::orderBy('id')->get()
            : collect([
                (object)['slug' => 'ADMIN', 'name' => 'Administrator'],
                (object)['slug' => 'GM', 'name' => 'Game Master'],
                (object)['slug' => 'BAILIFF', 'name' => 'Bailiff'],
                (object)['slug' => 'PLAYER', 'name' => 'Player'],
            ]);

        return view('valiant-shade.content.apps.app-user-list', compact(
            'totalUsers',
            'adminUsers',
            'bailiffUsers',
            'standardUsers',
            'activeUsers',
            'pendingUsers',
            'isAdmin',
            'isSiteAdmin',
            'canManageRoles',
            'roles'
        ));
    }

    public function data(Request $request): JsonResponse
    {
        $users = User::with('roles')->orderBy('id', 'desc')->get();
        $currentUser = auth()->user();
        $isAdmin = $currentUser ? ($currentUser->isAdmin() || $currentUser->hasPermission('users.all') || $currentUser->hasPermission('users.read')) : true;

        // Live (not KIA/MIA/retired) XP Tracker characters per account, as on the XP Tracker page.
        $trackerByUser = PlayerXp::query()
            ->whereNotNull('user_id')
            ->whereNotIn('status', [PlayerXp::STATUS_KIA, PlayerXp::STATUS_MIA, PlayerXp::STATUS_RETIRED])
            ->orderByDesc('level')->orderByDesc('total_xp')->orderBy('id')
            ->get(['id', 'user_id', 'character_name', 'rank', 'level', 'total_xp', 'status'])
            ->groupBy('user_id');

        $data = $users->map(function ($u) use ($trackerByUser) {
            $orderedRoles = $u->ordered_roles;
            $highest = $u->highest_role;
            $characters = ($trackerByUser[$u->id] ?? collect())->map(fn (PlayerXp $p) => [
                'name' => $p->character_name,
                'rank' => $p->rank ?: 'Aday',
                'level' => (int) $p->level,
                'total_xp' => (int) $p->total_xp,
                'status' => $p->status,
            ])->values();
            $current = trim((string) $u->current_character);
            $active = $current === '' ? null
                : $characters->first(fn ($c) => mb_strtolower($c['name']) === mb_strtolower($current));

            return [
                'id' => $u->id,
                'full_name' => $u->name ?: ($u->username),
                'role' => $highest?->name ?? 'Player',
                'role_slug' => $highest?->slug ?? 'PLAYER',
                'roles' => $orderedRoles->map(fn($r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'slug' => $r->slug,
                    'color' => $r->color ?? '#7367f0',
                    'icon' => $r->icon ?? 'ti tabler-shield',
                    'priority' => $r->priority ?? 10,
                ])->values()->all(),
                'username' => $u->username ?: strtolower(explode('@', $u->email)[0]),
                'email' => $u->email,
                'current_character' => $current,
                'active_character' => $active,
                'characters' => $characters->all(),
                'role_slugs' => $orderedRoles->pluck('slug')->filter()->values()->all(),
                'account_role' => strtoupper((string) ($u->getRawOriginal('role') ?? 'PLAYER')),
                'status' => (int) ($u->status ?? 1),
                'created_at' => $u->created_at ? $u->created_at->format('d.m.Y H:i') : '',
            ];
        });

        $roles = Schema::hasTable('roles')
            ? Role::orderByDesc('priority')->orderBy('id')->get(['id', 'slug', 'name', 'color', 'icon', 'priority'])->toArray()
            : [
                ['slug' => 'ADMIN', 'name' => 'Administrator', 'color' => '#ea5455', 'priority' => 100],
                ['slug' => 'GM', 'name' => 'Game Master', 'color' => '#7367f0', 'priority' => 80],
                ['slug' => 'BAILIFF', 'name' => 'Bailiff', 'color' => '#ff9f43', 'priority' => 60],
                ['slug' => 'VETERAN', 'name' => 'Veteran Adventurer', 'color' => '#00cfe8', 'priority' => 40],
                ['slug' => 'MEMBER', 'name' => 'Guild Member', 'color' => '#28c76f', 'priority' => 20],
                ['slug' => 'PLAYER', 'name' => 'Player', 'color' => '#82868b', 'priority' => 10],
            ];

        return response()->json([
            'data' => $data,
            'is_admin' => $isAdmin,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (auth()->check()) {
            abort_unless($this->canManageUsers('create'), 403);
        }

        $validated = $request->validate([
            'userFullname' => ['required', 'string', 'max:100'],
            'userEmail' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'userRole' => ['nullable', 'string', 'in:ADMIN,GM,BAILIFF,PLAYER'],
            'currentCharacter' => ['nullable', 'string', 'max:100'],
        ]);

        $role = $validated['userRole'] ?? 'PLAYER';
        if (!empty($validated['currentCharacter'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'currentCharacter' => __('A new user cannot select an unowned character.'),
            ]);
        }

        $user = User::create([
            'display_name' => $validated['userFullname'],
            'name' => $validated['userFullname'],
            'email' => $validated['userEmail'],
            'password' => Hash::make(Str::random(12)),
            'role' => $role,
            'status' => 1, // Active in Valiant Shade
            'current_character' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'User created successfully.',
            'user' => $user,
        ]);
    }

    public function destroy($id): JsonResponse
    {
        if (auth()->check()) {
            abort_unless($this->canManageUsers('delete'), 403);

            if (auth()->id() === (int) $id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot delete your own logged-in account.',
                ], 422);
            }
        }

        $user = User::findOrFail($id);
        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'User deleted successfully.',
        ]);
    }

    public function destroyCharacter($id): JsonResponse
    {
        $user = is_numeric($id)
            ? User::find($id)
            : User::where('uuid', $id)->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found.',
            ], 404);
        }

        $isAdmin = auth()->check() ? $this->canManageUsers('update') : true;
        $isSelf = auth()->check() && auth()->id() === $user->id;

        if (auth()->check() && !$isAdmin && !$isSelf) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized action: You do not have permission to delete this character.',
            ], 403);
        }

        app(\App\ValiantShade\Services\ActiveCharacterXpService::class)->switch($user, null);

        return response()->json([
            'success' => true,
            'message' => 'Active character removed successfully.',
            'user' => [
                'id' => $user->id,
                'uuid' => $user->uuid,
                'current_character' => null,
            ],
        ]);
    }

    public function syncCharacter(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'No user found.',
            ], 404);
        }

        $charName = $request->input('character');
        app(\App\ValiantShade\Services\ActiveCharacterXpService::class)->switch($user, !empty($charName) ? (string) $charName : null);

        return response()->json([
            'success' => true,
            'current_character' => $user->current_character,
        ]);
    }

    public function updateRole(Request $request, int $id): JsonResponse
    {
        if (auth()->check()) {
            abort_unless($this->canManageUsers('update'), 403);
        }

        $validated = $request->validate([
            'role' => ['nullable', 'string'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        $user = User::findOrFail($id);

        if (! empty($validated['roles'])) {
            $user->syncGuildRoles($validated['roles']);
        } elseif (! empty($validated['role'])) {
            $user->assignGuildRole($validated['role']);
        }

        if (array_key_exists('permissions', $validated)) {
            app(RoleService::class)->syncUserDirectPermissions($user, $validated['permissions'] ?? []);
        }

        $highest = $user->highest_role;

        return response()->json([
            'success' => true,
            'role' => $highest?->slug ?? 'PLAYER',
            'role_name' => $highest?->name ?? 'Player',
            'roles' => $user->ordered_roles,
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'direct_permissions' => $user->directPermissionNames(),
        ]);
    }

    public function updateAccount(Request $request, int $id): JsonResponse
    {
        abort_unless($this->canManageUsers('update'), 403);

        $user = User::findOrFail($id);

        $validated = $request->validate([
            'displayName' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:100', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
            'status' => ['nullable', 'integer', 'in:0,1,2,3'],
        ], [
            'username.unique' => __('This username is already taken.'),
            'email.unique' => __('This email address is already taken.'),
            'email.email' => __('Please enter a valid email address.'),
            'password.min' => __('Password must be at least :min characters.'),
            'password.confirmed' => __('Password confirmation does not match.'),
        ]);

        $displayName = trim($validated['displayName']);
        $user->display_name = $displayName;
        $user->name = $displayName;
        $user->username = $validated['username'];
        $user->email = $validated['email'];

        if (array_key_exists('status', $validated) && $validated['status'] !== null) {
            $user->status = (int) $validated['status'];
        }

        if (! empty($validated['password'])) {
            $user->password = $validated['password'];
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => __('User account updated successfully.'),
            'user' => [
                'id' => $user->id,
                'display_name' => $user->display_name,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'status' => (int) ($user->status ?? 1),
            ],
        ]);
    }

    public function access(int $id): JsonResponse
    {
        abort_unless($this->canManageUsers('read'), 403);

        $user = User::with(['roles', 'permissions'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'roles' => $user->ordered_roles->map(fn ($r) => [
                'id' => $r->id,
                'slug' => $r->slug,
                'name' => $r->name,
            ])->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'direct_permissions' => $user->directPermissionNames(),
            'flat_permissions' => app(RoleService::class)->getFlatPermissionCatalog(),
        ]);
    }
}
