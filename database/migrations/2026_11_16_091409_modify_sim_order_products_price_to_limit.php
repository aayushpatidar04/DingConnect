<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sim_order_products', function (Blueprint $table) {
            $table->dropColumn('price');
            $table->integer('limit')->default(20)->after('category');
        });

        DB::table('sim_order_products')->update(['limit' => 20]);
    }

    public function down(): void
    {
        Schema::table('sim_order_products', function (Blueprint $table) {
            $table->dropColumn('limit');
            $table->decimal('price', 10, 2)->default(10.00)->after('category');
        });
    }
};
