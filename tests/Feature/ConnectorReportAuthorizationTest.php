<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Support\Facades\Auth;
use Modules\Connector\Http\Controllers\Api\CommonResourceController;
use Mockery;
use Tests\TestCase;

class ConnectorReportAuthorizationTest extends TestCase
{
    public function test_legacy_report_endpoints_require_their_report_permissions()
    {
        $profitLossUser = Mockery::mock(User::class);
        $profitLossUser->shouldReceive('can')->once()->with('profit_loss_report.view')->andReturnFalse();
        $stockUser = Mockery::mock(User::class);
        $stockUser->shouldReceive('can')->once()->with('stock_report.view')->andReturnFalse();
        $guard = Mockery::mock();
        $guard->shouldReceive('user')->twice()->andReturn($profitLossUser, $stockUser);
        Auth::shouldReceive('guard')->twice()->with('api')->andReturn($guard);

        $controller = $this->app->make(CommonResourceController::class);
        $profitLossResponse = $controller->getProfitLoss();
        $stockResponse = $controller->getProductStock();

        $this->assertSame(403, $profitLossResponse->getStatusCode());
        $this->assertSame('Unauthorized action.', $profitLossResponse->getData(true)['error']['message']);
        $this->assertSame(403, $stockResponse->getStatusCode());
        $this->assertSame('Unauthorized action.', $stockResponse->getData(true)['error']['message']);
    }
}
