<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('source_id')->nullable()->unique()->after('id');
            $table->string('source_url', 700)->nullable()->unique()->after('source_id');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('source_url', 700)->nullable()->unique()->after('id');
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->string('source_url', 700)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['source_id']);
            $table->dropUnique(['source_url']);
            $table->dropColumn(['source_id', 'source_url']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['source_url']);
            $table->dropColumn('source_url');
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->dropUnique(['source_url']);
            $table->dropColumn('source_url');
        });
    }
};
