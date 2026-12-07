<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two things the legacy import needs:
 *  - courses.level may be unknown (4 catalogue rows have no level; staff fill it in, the import doesn't guess)
 *  - orders keep the invoice number the Excel row had, so the invoice register can be linked to them
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('level')->nullable()->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('legacy_invoice_number')->nullable()->index()->after('legacy_ref');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('legacy_invoice_number');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->string('level')->nullable(false)->change();
        });
    }
};
