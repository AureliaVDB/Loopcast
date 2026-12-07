<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank statements uploaded by finance (n8n workflow 5).
 * - bank_statements: one row per uploaded KBC CSV: who, when, the result counts. The file itself
 *   is deleted after a successful import; the payments keep the data that is needed.
 * - payments.bank_statement_id: which upload brought a payment in (null for the legacy import).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_name');
            $table->string('path')->nullable();          // null once the import is done
            $table->char('sha256', 64)->unique();         // the same file twice is refused
            $table->string('status');                     // uploaded, importing, done, failed
            $table->json('summary')->nullable();          // counts only, no customer data
            $table->text('error')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('bank_statement_id')->nullable()->after('source')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_statement_id'));
        Schema::dropIfExists('bank_statements');
    }
};
