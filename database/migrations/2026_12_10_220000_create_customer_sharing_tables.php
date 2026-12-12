<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\CustomerRegistry;

return new class extends Migration
{
    public function up()
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('phone_normalized', 32)->nullable()->after('mobile')->index();
            $table->unsignedBigInteger('customer_registry_id')->nullable()->after('id')->index();
        });

        Schema::create('customer_registry', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('phone_normalized', 32)->unique();
            $table->unsignedInteger('canonical_contact_id')->unique();
            $table->unsignedInteger('owner_business_id');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('canonical_contact_id')->references('id')->on('contacts')->onDelete('restrict');
            $table->foreign('owner_business_id')->references('id')->on('business')->onDelete('cascade');
        });

        Schema::create('customer_location_access', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_registry_id');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->string('status', 20)->default('pending');
            $table->json('permissions')->nullable();
            $table->unsignedInteger('requested_by')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['customer_registry_id', 'business_id', 'location_id', 'deleted_at'],
                'customer_location_access_unique'
            );
            $table->foreign('customer_registry_id')->references('id')->on('customer_registry')->onDelete('cascade');
            $table->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            $table->foreign('location_id')->references('id')->on('business_locations')->onDelete('cascade');
            $table->foreign('requested_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
        });

        Schema::create('customer_access_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_registry_id');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('action', 40);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('customer_registry_id')->references('id')->on('customer_registry')->onDelete('cascade');
            $table->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            $table->foreign('location_id')->references('id')->on('business_locations')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
        });

        DB::table('contacts')
            ->select(['id', 'business_id', 'mobile', 'country', 'customer_registry_id'])
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById(500, function ($contacts) {
                foreach ($contacts as $contact) {
                    $region = CustomerRegistry::countryToRegion($contact->country);
                    $normalized = CustomerRegistry::normalizePhone($contact->mobile, $region);
                    if (! $normalized) {
                        continue;
                    }

                    DB::table('contacts')->where('id', $contact->id)->update(['phone_normalized' => $normalized]);

                    $registry = DB::table('customer_registry')->where('phone_normalized', $normalized)->first();
                    if (! $registry) {
                        $registryId = DB::table('customer_registry')->insertGetId([
                            'phone_normalized' => $normalized,
                            'canonical_contact_id' => $contact->id,
                            'owner_business_id' => $contact->business_id,
                            'status' => 'active',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } else {
                        $registryId = $registry->id;
                    }

                    DB::table('contacts')->where('id', $contact->id)->update(['customer_registry_id' => $registryId]);
                }
            });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreign('customer_registry_id')->references('id')->on('customer_registry')->onDelete('set null');
        });
    }

    public function down()
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropForeign(['customer_registry_id']);
            $table->dropColumn(['customer_registry_id', 'phone_normalized']);
        });
        Schema::dropIfExists('customer_access_logs');
        Schema::dropIfExists('customer_location_access');
        Schema::dropIfExists('customer_registry');
    }
};
