<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'product_variants'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->json('merchant_review')->nullable();
                $table->string('merchant_feed_id', 50)->nullable()->unique();
                $table->timestamp('merchant_first_exported_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['products', 'product_variants'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropUnique($name.'_merchant_feed_id_unique');
                $table->dropColumn(['merchant_review', 'merchant_feed_id', 'merchant_first_exported_at']);
            });
        }
    }
};
