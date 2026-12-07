<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer side:
 * - discount codes live in a table that staff manage (they existed only as text in order mails)
 * - full-text search over the catalogue (Postgres tsvector, no external search service).
 *   Weight A = title, B = description. Transcripts and chapters get their own vectors in Phase 2.
 * - orders remember the payment provider's reference
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();              // stored upper-case: SUMMER26
            $table->unsignedTinyInteger('percent_off');    // 1..100
            $table->string('product_type')->nullable();    // App\Enums\ProductType; null = every product
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();       // inclusive
            $table->boolean('active')->default(true);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_reference')->nullable()->unique();   // fake_... or Mollie tr_...
        });

        DB::statement("ALTER TABLE courses ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
            setweight(to_tsvector('english', coalesce(title, '')), 'A') ||
            setweight(to_tsvector('english', coalesce(description, '')), 'B')
        ) STORED");
        DB::statement('CREATE INDEX courses_search_vector ON courses USING GIN (search_vector)');

        DB::statement("ALTER TABLE videos ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
            setweight(to_tsvector('english', coalesce(title, '')), 'A')
        ) STORED");
        DB::statement('CREATE INDEX videos_search_vector ON videos USING GIN (search_vector)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE videos DROP COLUMN IF EXISTS search_vector');
        DB::statement('ALTER TABLE courses DROP COLUMN IF EXISTS search_vector');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('payment_reference'));
        Schema::dropIfExists('discount_codes');
    }
};
