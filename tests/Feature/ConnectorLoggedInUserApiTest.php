<?php

namespace Tests\Feature;

use App\User;
use App\Utils\Util;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Modules\Connector\Http\Controllers\Api\UserController;
use Tests\TestCase;

class ConnectorLoggedInUserApiTest extends TestCase
{
    public function test_logged_in_user_response_includes_role_name()
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('getRoleNames')->andReturn(collect(['Cashier#1']));
        $user->shouldReceive('getAllPermissions')->once()->andReturn(collect(['sell.view']));

        $commonUtil = Mockery::mock(Util::class);
        $commonUtil->shouldReceive('is_admin')->once()->with($user)->andReturnFalse();

        Auth::shouldReceive('user')->once()->andReturn($user);
        $this->app->instance(Util::class, $commonUtil);

        $response = $this->app->make(UserController::class)->loggedin();
        $data = $response->resolve(request());

        $this->assertSame('Cashier', $data['role_name']);
    }
}
