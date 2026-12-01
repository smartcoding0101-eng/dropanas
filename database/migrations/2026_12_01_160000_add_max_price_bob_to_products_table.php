<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'max_price_bob')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('max_price_bob', 12, 2)->nullable()->after('min_price_bob');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'max_price_bob')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('max_price_bob');
            });
        }
    }
};
