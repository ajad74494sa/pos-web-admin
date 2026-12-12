<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('customer_business_summary_shares', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_registry_id');
            $table->unsignedInteger('source_business_id');
            $table->unsignedInteger('recipient_business_id');
            $table->string('status', 20)->default('approved');
            $table->unsignedInteger('granted_by')->nullable();
            $table->unsignedInteger('revoked_by')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['customer_registry_id', 'source_business_id', 'recipient_business_id'],
                'customer_summary_share_unique'
            );
            $table->foreign('customer_registry_id')->references('id')->on('customer_registry')->onDelete('cascade');
            $table->foreign('source_business_id')->references('id')->on('business')->onDelete('cascade');
            $table->foreign('recipient_business_id')->references('id')->on('business')->onDelete('cascade');
            $table->foreign('granted_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('revoked_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    public function down()
    {
        Schema::dropIfExists('customer_business_summary_shares');
    }
};
