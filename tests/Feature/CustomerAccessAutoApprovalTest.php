<?php

namespace Tests\Feature;

use App\CustomerRegistry;
use App\Services\CustomerSharingService;
use App\System;
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerAccessAutoApprovalTest extends TestCase
{
    private $phone = '+966512345678';

    private $registryId;

    private $locationId = 201;

    private $businessId = 20;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('database.connections.sqlite.prefix', '');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('system', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key')->unique();
            $table->text('value')->nullable();
        });

        Schema::create('business_locations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id');
            $table->string('country')->nullable();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id');
            $table->string('type');
            $table->string('mobile')->nullable();
            $table->string('phone_normalized', 32)->nullable();
            $table->unsignedBigInteger('customer_registry_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_registry', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('phone_normalized', 32)->unique();
            $table->unsignedInteger('canonical_contact_id')->unique();
            $table->unsignedInteger('owner_business_id');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('customer_location_access', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_registry_id');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->string('status');
            $table->json('permissions')->nullable();
            $table->unsignedInteger('requested_by')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_access_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_registry_id');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('action');
            $table->text('metadata')->nullable();
            $table->timestamps();
        });

        $user = new class extends User
        {
            public function permitted_locations($businessId = null)
            {
                return 'all';
            }
        };
        $user->forceFill(['id' => 999]);
        $this->actingAs($user);

        DB::table('business_locations')->insert([
            'id' => $this->locationId,
            'business_id' => $this->businessId,
            'country' => 'Saudi Arabia',
        ]);

        $phoneNormalized = CustomerRegistry::normalizePhone($this->phone, 'SA');
        $contactId = DB::table('contacts')->insertGetId([
            'business_id' => 10,
            'type' => 'customer',
            'mobile' => $this->phone,
            'phone_normalized' => $phoneNormalized,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->registryId = DB::table('customer_registry')->insertGetId([
            'phone_normalized' => $phoneNormalized,
            'canonical_contact_id' => $contactId,
            'owner_business_id' => 10,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('contacts')
            ->where('id', $contactId)
            ->update(['customer_registry_id' => $this->registryId]);
    }

    public function test_auto_approval_defaults_on_to_preserve_existing_behavior()
    {
        $result = app(CustomerSharingService::class)->resolveByPhone(
            $this->phone,
            $this->businessId,
            $this->locationId
        );

        $this->assertSame('approved', $result['access_status']);
        $this->assertSame(1, (int) $result['customer_id']);
        $this->assertDatabaseHas('customer_location_access', [
            'customer_registry_id' => $this->registryId,
            'business_id' => $this->businessId,
            'location_id' => $this->locationId,
            'status' => 'approved',
        ]);
    }

    public function test_disabling_auto_approval_leaves_new_customer_access_pending()
    {
        System::updateOrCreate(
            ['key' => CustomerSharingService::AUTO_APPROVE_CUSTOMER_ACCESS_SETTING],
            ['value' => 0]
        );

        $result = app(CustomerSharingService::class)->resolveByPhone(
            $this->phone,
            $this->businessId,
            $this->locationId
        );

        $this->assertSame('pending', $result['access_status']);
        $this->assertNull($result['customer_id']);
        $this->assertDatabaseHas('customer_location_access', [
            'customer_registry_id' => $this->registryId,
            'business_id' => $this->businessId,
            'location_id' => $this->locationId,
            'status' => 'pending',
        ]);
    }

    public function test_customer_owner_keeps_access_when_cross_business_auto_approval_is_disabled()
    {
        System::updateOrCreate(
            ['key' => CustomerSharingService::AUTO_APPROVE_CUSTOMER_ACCESS_SETTING],
            ['value' => 0]
        );
        DB::table('business_locations')->insert([
            'id' => 101,
            'business_id' => 10,
            'country' => 'Saudi Arabia',
        ]);

        $result = app(CustomerSharingService::class)->resolveByPhone(
            $this->phone,
            10,
            101
        );

        $this->assertSame('approved', $result['access_status']);
    }

    public function test_auto_approval_does_not_restore_revoked_customer_access()
    {
        DB::table('customer_location_access')->insert([
            'customer_registry_id' => $this->registryId,
            'business_id' => $this->businessId,
            'location_id' => $this->locationId,
            'status' => 'revoked',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(CustomerSharingService::class)->resolveByPhone(
            $this->phone,
            $this->businessId,
            $this->locationId
        );

        $this->assertSame('revoked', $result['access_status']);
        $this->assertNull($result['customer_id']);
    }
}
