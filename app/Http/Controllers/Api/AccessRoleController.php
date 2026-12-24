<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccessRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AccessRoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(AccessRole::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->withCount('users')
            ->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateRole($request);
        $role = AccessRole::create($data + [
            'tenant_id' => $request->user()->tenant_id,
            'slug' => $this->uniqueSlug($data['name'], $request->user()->tenant_id),
        ]);

        return response()->json($role, 201);
    }

    public function update(Request $request, AccessRole $role): JsonResponse
    {
        abort_unless($role->tenant_id === $request->user()->tenant_id, 404);
        $data = $this->validateRole($request, $role);
        $role->update($data + ['slug' => $this->uniqueSlug($data['name'], $role->tenant_id, $role->id)]);
        return response()->json($role->fresh()->loadCount('users'));
    }

    public function destroy(Request $request, AccessRole $role): JsonResponse
    {
        abort_unless($role->tenant_id === $request->user()->tenant_id, 404);
        if ($role->users()->exists()) {
            return response()->json(['message' => 'Role masih dipakai akun. Pindahkan akun tersebut lebih dulu.'], 422);
        }
        $role->delete();
        return response()->json(['message' => 'Role dihapus.']);
    }

    private function validateRole(Request $request, ?AccessRole $role = null): array
    {
        $tenantId = $request->user()->tenant_id;
        return $request->validate([
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('user_roles', 'name')->where('tenant_id', $tenantId)->ignore($role?->id),
            ],
            'menu_permissions' => 'present|array|min:1|max:6',
            'menu_permissions.*' => ['string', 'distinct', Rule::in(array_keys(AccessRole::MENUS))],
        ]);
    }

    private function uniqueSlug(string $name, int $tenantId, ?int $ignore = null): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        $suffix = 2;
        while (AccessRole::query()->where('tenant_id', $tenantId)->where('slug', $slug)->when($ignore, fn ($query) => $query->where('id', '!=', $ignore))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }
}
