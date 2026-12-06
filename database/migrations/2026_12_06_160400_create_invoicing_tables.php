<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices, their numbering and the payments that settle them.
 *
 * Numbering: invoice_sequences holds the last number per series ("2026", "M26-01").
 * A new number is taken inside a DB transaction with a row lock, so two people can
 * never get the same number and a failed invoice rolls the number back (no gaps).
 *
 * Legacy invoices are imported as they were issued, including the duplicate
 * numbers 0029 and 0071 (they exist at the accountant). The uniqueness rule
 * therefore only applies to invoices created by the platform (is_legacy = false).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->string('series')->primary();           // "2026" or "M26-01"
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('type')->default('invoice');    // App\Enums\InvoiceType
            $table->string('series');
            $table->unsignedInteger('sequence');
            $table->string('number');                      // 2026-0001 / M26-01-001
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('credits_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->date('issued_on');
            $table->date('due_on');
            $table->string('status')->default('open');     // App\Enums\InvoiceStatus
            $table->string('vat_scheme');                  // App\Enums\VatScheme
            $table->decimal('vat_rate', 5, 2);
            $table->integer('amount_excl_cents');          // negative on credit notes
            $table->integer('vat_cents');
            $table->integer('total_cents');
            $table->string('payment_reference')->nullable()->unique(); // Belgian structured reference +++xxx/xxxx/xxxxx+++
            // Snapshot of the billing data at issue time: an invoice never changes afterwards.
            $table->string('billing_name')->nullable();
            $table->string('billing_company')->nullable();
            $table->string('billing_vat_number')->nullable();
            $table->string('billing_address')->nullable();
            $table->char('billing_country', 2)->nullable();
            $table->string('po_number')->nullable();
            $table->string('pdf_path')->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->string('legacy_ref')->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'due_on']);
            $table->index('number');
        });
        DB::statement('CREATE UNIQUE INDEX invoices_number_unique_new ON invoices (number) WHERE is_legacy = false');
        DB::statement('CREATE UNIQUE INDEX invoices_series_sequence_unique_new ON invoices (series, sequence) WHERE is_legacy = false');

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('source');                      // App\Enums\PaymentSource
            $table->string('external_id');                 // bank line hash / Mollie id: makes imports idempotent
            $table->date('booked_on');
            $table->integer('amount_cents');
            $table->char('currency', 3)->default('EUR');
            $table->string('counterparty_name')->nullable();
            $table->string('counterparty_iban')->nullable();
            $table->text('message')->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('match_status')->default('unmatched'); // App\Enums\PaymentMatchStatus
            $table->string('match_method')->nullable();    // structured_reference, invoice_number, amount_name, manual
            $table->unsignedTinyInteger('match_confidence')->nullable(); // 0-100
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'external_id']);
            $table->index('match_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
    }
};
