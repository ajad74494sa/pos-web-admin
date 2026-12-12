<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        DB::table('customer_registry')
            ->orderBy('id')
            ->chunkById(500, function ($registries) {
                foreach ($registries as $registry) {
                    $canonical = DB::table('contacts')
                        ->where('id', $registry->canonical_contact_id)
                        ->first(['id', 'type', 'business_id']);

                    if ($canonical && in_array($canonical->type, ['customer', 'both'], true)) {
                        continue;
                    }

                    $customer = DB::table('contacts')
                        ->where('phone_normalized', $registry->phone_normalized)
                        ->whereIn('type', ['customer', 'both'])
                        ->whereNull('deleted_at')
                        ->orderBy('id')
                        ->first(['id', 'business_id']);

                    if ($customer) {
                        DB::table('customer_registry')
                            ->where('id', $registry->id)
                            ->update([
                                'canonical_contact_id' => $customer->id,
                                'owner_business_id' => $customer->business_id,
                                'updated_at' => now(),
                            ]);
                    } else {
                        DB::table('customer_registry')->where('id', $registry->id)->delete();
                    }
                }
            });

        DB::table('contacts')
            ->whereNotIn('type', ['customer', 'both'])
            ->whereNotNull('customer_registry_id')
            ->update(['customer_registry_id' => null]);

        DB::table('customer_registry')
            ->orderBy('id')
            ->chunkById(500, function ($registries) {
                foreach ($registries as $registry) {
                    DB::table('contacts')
                        ->where('phone_normalized', $registry->phone_normalized)
                        ->whereIn('type', ['customer', 'both'])
                        ->whereNull('deleted_at')
                        ->update(['customer_registry_id' => $registry->id]);
                }
            });
    }

    public function down()
    {
        // Registry links are corrected in place; reverting could re-expose supplier records.
    }
};
