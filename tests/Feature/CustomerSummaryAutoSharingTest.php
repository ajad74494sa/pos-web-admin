<?php

namespace Tests\Feature;

use App\Services\CustomerSharingService;
use App\System;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerSummaryAutoSharingTest extends TestCase
{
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

        Schema::create('customer_registry', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('owner_business_id');
            $table->string('status')->default('active');
        });

        Schema::create('customer_location_access', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('customer_registry_id');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->string('status');
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('customer_business_summary_shares', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_registry_id');
            $table->unsignedInteger('source_business_id');
            $table->unsignedInteger('recipient_business_id');
            $table->string('status');
            $table->unsignedInteger('granted_by')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamps();
            $table->unique(['customer_registry_id', 'source_business_id', 'recipient_business_id']);
        });
    }

    public function test_it_shares_summaries_only_between_approved_businesses()
    {
        $this->setAutomaticSharing(true);
        DB::table('customer_registry')->insert([
            'id' => 1,
            'owner_business_id' => 10,
            'status' => 'active',
        ]);
        $this->addAccess(1, 10, 101);
        $this->addAccess(1, 10, 102);
        $this->addAccess(1, 20, 201);
        $this->addAccess(1, 30, 301, 'pending');
        $this->addAccess(1, 40, 401, 'approved', now());

        $this->addShare(1, 10, 20, 'revoked');

        app(CustomerSharingService::class)->autoShareSummariesForRegistry(1);

        $shares = DB::table('customer_business_summary_shares')
            ->where('customer_registry_id', 1)
            ->orderBy('source_business_id')
            ->get(['source_business_id', 'recipient_business_id', 'status'])
            ->map(function ($share) {
                return [(int) $share->source_business_id, (int) $share->recipient_business_id, $share->status];
            })
            ->all();

        $this->assertSame([
            [10, 20, 'revoked'],
            [20, 10, 'approved'],
        ], $shares);
    }

    public function test_it_does_not_auto_share_when_the_superadmin_setting_is_off()
    {
        $this->setAutomaticSharing(false);
        $this->addAccess(1, 10, 101);
        $this->addAccess(1, 20, 201);

        app(CustomerSharingService::class)->autoShareSummariesForRegistry(1);

        $this->assertSame(0, DB::table('customer_business_summary_shares')->count());
    }

    public function test_it_backfills_existing_approved_customer_access_pairs()
    {
        DB::table('customer_registry')->insert([
            ['id' => 1, 'owner_business_id' => 10, 'status' => 'active'],
            ['id' => 2, 'owner_business_id' => 20, 'status' => 'active'],
        ]);
        $this->addAccess(1, 10, 101);
        $this->addAccess(1, 20, 201);
        $this->addAccess(2, 20, 202);
        $this->addAccess(2, 30, 301);

        app(CustomerSharingService::class)->autoShareSummariesForExistingApprovedAccess();

        $this->assertSame(4, DB::table('customer_business_summary_shares')->count());
    }

    public function test_it_shares_a_legacy_registry_owner_summary_with_approved_businesses()
    {
        $this->setAutomaticSharing(true);
        DB::table('customer_registry')->insert([
            'id' => 1,
            'owner_business_id' => 10,
            'status' => 'active',
        ]);
        $this->addAccess(1, 20, 201);

        app(CustomerSharingService::class)->autoShareSummariesForRegistry(1);

        $this->assertDatabaseHas('customer_business_summary_shares', [
            'customer_registry_id' => 1,
            'source_business_id' => 10,
            'recipient_business_id' => 20,
            'status' => 'approved',
        ]);
    }

    private function setAutomaticSharing(bool $enabled): void
    {
        System::updateOrCreate(
            ['key' => CustomerSharingService::AUTO_SHARE_SUMMARIES_SETTING],
            ['value' => $enabled ? 1 : 0]
        );
    }

    private function addAccess(
        int $registryId,
        int $businessId,
        int $locationId,
        string $status = 'approved',
        $deletedAt = null
    ): void {
        DB::table('customer_location_access')->insert([
            'customer_registry_id' => $registryId,
            'business_id' => $businessId,
            'location_id' => $locationId,
            'status' => $status,
            'deleted_at' => $deletedAt,
        ]);
    }

    private function addShare(int $registryId, int $sourceBusinessId, int $recipientBusinessId, string $status): void
    {
        DB::table('customer_business_summary_shares')->insert([
            'customer_registry_id' => $registryId,
            'source_business_id' => $sourceBusinessId,
            'recipient_business_id' => $recipientBusinessId,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
