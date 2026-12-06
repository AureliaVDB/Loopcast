<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A customer is the billing party (a person or a company); its owner is a user (login).
 * Orders replace the rows of orders 2025/2026.xlsx; status replaces the cell colours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('email')->unique();             // stored trimmed + lower-case
            $table->string('name')->nullable();
            $table->string('company')->nullable();
            $table->string('vat_number')->nullable();      // normalised, e.g. BE0712345678
            $table->boolean('vat_valid')->nullable();      // result of the VIES check; null = never checked
            $table->timestamp('vat_checked_at')->nullable();
            $table->char('country_code', 2)->nullable();   // ISO 3166-1 alpha-2
            $table->string('street')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('city')->nullable();
            $table->string('po_number')->nullable();       // purchase-order number to print on invoices
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete(); // single-course orders
            $table->string('status')->default('pending');  // App\Enums\OrderStatus
            $table->string('source');                      // App\Enums\OrderSource
            $table->timestamp('ordered_at');
            $table->unsignedInteger('price_excl_cents');
            $table->string('discount_code')->nullable();
            $table->unsignedInteger('discount_cents')->default(0);
            $table->string('vat_scheme')->nullable();      // App\Enums\VatScheme, decided at invoicing
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->integer('vat_cents')->nullable();
            $table->integer('total_cents')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('legacy_ref')->nullable()->unique(); // e.g. "orders-2026:row-17"; makes imports idempotent
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->index(['status', 'ordered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
    }
};
