<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Actions the staff AI assistant asked for. The assistant never acts itself: it only writes a row here,
 * and a staff member approves or rejects it in the panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_actions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('status', 20)->default('pending')->index();
            $table->morphs('target');                                   // the invoice, login or plan it is about
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->json('params')->nullable();                         // e.g. {"days": 7}
            $table->string('reason', 300);                              // why the assistant asks, shown to the approver
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('result', 500)->nullable();                  // what was done, or why it was refused
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_actions');
    }
};
