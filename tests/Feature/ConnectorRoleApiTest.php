<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Modules\Connector\Http\Controllers\Api\RoleController;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConnectorRoleApiTest extends TestCase
{
    public function test_create_role_is_business_scoped_and_limits_permission_assignment()
    {
        config([
            'database.default' => 'role_api_test',
            'database.connections.role_api_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('role_api_test');

        $schema = DB::connection('role_api_test')->getSchemaBuilder();
        $schema->create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name');
            $table->unsignedInteger('business_id');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_service_staff')->default(false);
            $table->timestamps();
        });
        $schema->create('permissions', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        $schema->create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedInteger('permission_id');
            $table->unsignedInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        $schema->create('model_has_roles', function (Blueprint $table) {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('model_id');
            $table->string('model_type');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Permission::create(['name' => 'sell.view', 'guard_name' => 'web']);
        Permission::create(['name' => 'purchase.view', 'guard_name' => 'web']);

        $user = Mockery::mock(User::class)->makePartial();
        $user->business_id = 7;
        $user->id = 42;
        $user->shouldReceive('can')->with('roles.create')->times(4)->andReturn(true);
        $user->shouldReceive('can')->with('roles.view')->once()->andReturn(true);
        $user->shouldReceive('can')->with('superadmin')->times(3)->andReturn(false);
        $user->shouldReceive('hasRole')->with('Admin#7')->times(3)->andReturn(false);
        $user->shouldReceive('getAllPermissions')->times(3)->andReturn(collect([
            (object) ['name' => 'sell.view', 'guard_name' => 'web'],
        ]));

        $guard = Mockery::mock();
        $guard->shouldReceive('user')->times(6)->andReturn($user);
        Auth::shouldReceive('guard')->times(6)->with('api')->andReturn($guard);

        $controller = new RoleController();
        $created = $controller->store(Request::create('/connector/api/roles', 'POST', [
            'name' => 'Supervisor',
            'permissions' => ['sell.view'],
            'is_service_staff' => false,
        ]));
        $createdData = json_decode($created->getContent(), true);

        $this->assertSame(201, $created->getStatusCode());
        $this->assertSame('Supervisor', $createdData['data']['name']);
        $this->assertSame(7, $createdData['data']['business_id']);
        $this->assertSame(['sell.view'], $createdData['data']['permissions']);
        $this->assertDatabaseHas('roles', [
            'name' => 'Supervisor#7',
            'business_id' => 7,
            'guard_name' => 'web',
        ], 'role_api_test');

        $forbidden = $controller->store(Request::create('/connector/api/roles', 'POST', [
            'name' => 'Purchasing Supervisor',
            'permissions' => ['purchase.view'],
        ]));

        $this->assertSame(403, $forbidden->getStatusCode());
        $this->assertSame(1, Role::query()->count());

        $invalidPermission = $controller->store(Request::create('/connector/api/roles', 'POST', [
            'name' => 'Unknown Permission Role',
            'permissions' => ['does.not.exist'],
        ]));

        $this->assertSame(422, $invalidPermission->getStatusCode());
        $this->assertSame(0, Permission::query()->where('name', 'does.not.exist')->count());

        $duplicate = $controller->store(Request::create('/connector/api/roles', 'POST', [
            'name' => 'Supervisor',
            'permissions' => ['sell.view'],
        ]));

        $this->assertSame(409, $duplicate->getStatusCode());
        $this->assertSame(1, Role::query()->count());

        Role::create([
            'name' => 'Foreign Role#8',
            'guard_name' => 'web',
            'business_id' => 8,
            'is_service_staff' => false,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $createdData['data']['id'],
            'model_id' => $user->id,
            'model_type' => $user->getMorphClass(),
        ]);

        $businessRoles = $controller->index();
        $businessRoleData = json_decode($businessRoles->getContent(), true);

        $this->assertSame(200, $businessRoles->getStatusCode());
        $this->assertCount(1, $businessRoleData['data']);
        $this->assertSame(['sell.view'], $businessRoleData['data'][0]['permissions']);

        $myRoles = $controller->mine();
        $myRoleData = json_decode($myRoles->getContent(), true);

        $this->assertSame(200, $myRoles->getStatusCode());
        $this->assertCount(1, $myRoleData['data']);
        $this->assertSame('Supervisor', $myRoleData['data'][0]['name']);
        $this->assertSame(['sell.view'], $myRoleData['data'][0]['permissions']);
    }
}
