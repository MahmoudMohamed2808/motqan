<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_sales', function (Blueprint $table) {
            $table->decimal('taxable_amount', 12, 2)->default(0)->after('total_amount');
            $table->decimal('vat_amount', 12, 2)->default(0)->after('taxable_amount');
        });
    }

    public function down(): void
    {
        Schema::table('pos_sales', function (Blueprint $table) {
            $table->dropColumn(['taxable_amount', 'vat_amount']);
        });
    }
};
