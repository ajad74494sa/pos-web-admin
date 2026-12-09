<?php

namespace Modules\Connector\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends ApiController
{
    /**
     * List the roles in the authenticated user's business with their permissions.
     *
     * @group Role management
     * @authenticated
     * @response 200 {"data":[{"id":123,"name":"Supervisor","business_id":1,"is_default":false,"is_service_staff":false,"permissions":["sell.view"]}]}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     */
    public function index()
    {
        $user = Auth::guard('api')->user();

        if (! $user || ! $user->can('roles.view')) {
            return $this->respondUnauthorized();
        }

        $businessId = (int) $user->business_id;
        if ($businessId < 1) {
            return $this->respondUnauthorized('A business account is required to list roles.');
        }

        $roles = Role::query()
            ->where('business_id', $businessId)
            ->where('guard_name', 'web')
            ->with(['permissions' => function ($query) {
                $query->orderBy('name');
            }])
            ->orderBy('name')
            ->get()
            ->map(function ($role) use ($businessId) {
                return $this->formatRole($role, $businessId);
            })
            ->values();

        return response()->json(['data' => $roles]);
    }

    /**
     * List the authenticated user's own roles with their permissions.
     *
     * @group Role management
     * @authenticated
     * @response 200 {"data":[{"id":123,"name":"Supervisor","business_id":1,"is_default":false,"is_service_staff":false,"permissions":["sell.view"]}]}
     * @response 403 {"error":{"message":"A business account is required to list roles."}}
     */
    public function mine()
    {
        $user = Auth::guard('api')->user();

        if (! $user) {
            return $this->respondUnauthorized();
        }

        $businessId = (int) $user->business_id;
        if ($businessId < 1) {
            return $this->respondUnauthorized('A business account is required to list roles.');
        }

        $roles = $user->roles()
            ->where('roles.business_id', $businessId)
            ->where('roles.guard_name', 'web')
            ->with(['permissions' => function ($query) {
                $query->orderBy('name');
            }])
            ->orderBy('roles.name')
            ->get()
            ->map(function ($role) use ($businessId) {
                return $this->formatRole($role, $businessId);
            })
            ->values();

        return response()->json(['data' => $roles]);
    }

    /**
     * Create a business-scoped role.
     *
     * @group Role management
     * @authenticated
     * @bodyParam name string required Role name without the business suffix. Example: Supervisor
     * @bodyParam permissions[] string Permission name to assign. Only existing permissions can be assigned. Example: sell.view
     * @bodyParam is_service_staff boolean Whether the role is a service staff role. Defaults to false. Example: false
     * @response 201 {"data":{"id":123,"name":"Supervisor","business_id":1,"is_service_staff":false,"permissions":["sell.view"]}}
     * @response 403 {"error":{"message":"Unauthorized action."}}
     * @response 409 {"error":{"message":"A role with this name already exists."}}
     * @response 422 {"message":"The given data was invalid.","errors":{"permissions":["One or more permissions are invalid."]}}
     */
    public function store(Request $request)
    {
        $user = Auth::guard('api')->user();

        if (! $user || ! $user->can('roles.create')) {
            return $this->respondUnauthorized();
        }

        $businessId = (int) $user->business_id;
        if ($businessId < 1) {
            return $this->respondUnauthorized('A business account is required to create a role.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'not_regex:/#/', 'regex:/\S/'],
            'permissions' => ['sometimes', 'array', 'max:200'],
            'permissions.*' => ['required', 'string', 'distinct'],
            'is_service_staff' => ['sometimes', 'boolean'],
        ]);

        $name = trim($validated['name']);
        if (in_array(strtolower($name), ['admin', 'cashier', 'superadmin'], true)) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => ['name' => ['This role name is reserved.']],
            ], 422);
        }

        $permissionNames = $validated['permissions'] ?? [];
        $existingPermissions = [];
        if (! empty($permissionNames)) {
            $existingPermissions = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', $permissionNames)
                ->pluck('name')
                ->all();

            if (! empty(array_diff($permissionNames, $existingPermissions))) {
                return response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => ['permissions' => ['One or more permissions are invalid.']],
                ], 422);
            }

            $isBusinessAdmin = $user->hasRole('Admin#'.$businessId);
            if (! $isBusinessAdmin && ! $user->can('superadmin')) {
                $assignablePermissions = $user->getAllPermissions()
                    ->where('guard_name', 'web')
                    ->pluck('name')
                    ->all();

                if (! empty(array_diff($permissionNames, $assignablePermissions))) {
                    return $this->respondUnauthorized('You cannot assign one or more requested permissions.');
                }
            }
        }

        $databaseName = $name.'#'.$businessId;
        $role = DB::transaction(function () use ($databaseName, $businessId, $validated, $permissionNames) {
            $exists = Role::query()
                ->where('business_id', $businessId)
                ->where('guard_name', 'web')
                ->where('name', $databaseName)
                ->exists();

            if ($exists) {
                return null;
            }

            $role = Role::create([
                'name' => $databaseName,
                'guard_name' => 'web',
                'business_id' => $businessId,
                'is_service_staff' => (bool) ($validated['is_service_staff'] ?? false),
            ]);
            $role->syncPermissions($permissionNames);

            return $role;
        });

        if (! $role) {
            return response()->json([
                'error' => ['message' => 'A role with this name already exists.'],
            ], 409);
        }

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $name,
                'business_id' => $businessId,
                'is_service_staff' => (bool) $role->is_service_staff,
                'permissions' => $permissionNames,
            ],
        ], 201);
    }

    private function formatRole($role, $businessId)
    {
        $suffix = '#'.$businessId;
        $name = $role->name;

        if (substr($name, -strlen($suffix)) === $suffix) {
            $name = substr($name, 0, -strlen($suffix));
        }

        return [
            'id' => (int) $role->id,
            'name' => $name,
            'business_id' => (int) $role->business_id,
            'is_default' => (bool) $role->is_default,
            'is_service_staff' => (bool) $role->is_service_staff,
            'permissions' => $role->permissions->pluck('name')->values()->all(),
        ];
    }
}
