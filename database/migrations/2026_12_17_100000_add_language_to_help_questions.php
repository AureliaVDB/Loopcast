<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The language the AI recognised in the question (en, nl, fr), so the fixed text under the answer matches it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('help_questions', function (Blueprint $table) {
            $table->string('language', 2)->nullable()->after('answer');
        });
    }

    public function down(): void
    {
        Schema::table('help_questions', function (Blueprint $table) {
            $table->dropColumn('language');
        });
    }
};
