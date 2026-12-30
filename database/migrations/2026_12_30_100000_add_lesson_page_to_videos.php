<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The lesson page: a description for customers, the chapters in order and the tools shown
 * (with their version, which nobody recorded before). Content staff fill them in, or let the
 * lesson writer draft them from the script. Search now also looks in the summary and description.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->text('description')->nullable()->after('summary');
            $table->json('chapters')->nullable()->after('description');
            $table->string('tools_shown')->nullable()->after('chapters');
            $table->string('page_source', 20)->nullable()->after('tools_shown');   // ai | template | null (typed by hand)
        });

        $this->searchVector("setweight(to_tsvector('english', coalesce(title, '')), 'A')
            || setweight(to_tsvector('english', coalesce(summary, '') || ' ' || coalesce(description, '')), 'B')");
    }

    public function down(): void
    {
        $this->searchVector("setweight(to_tsvector('english', coalesce(title, '')), 'A')");

        Schema::table('videos', function (Blueprint $table) {
            $table->dropColumn(['description', 'chapters', 'tools_shown', 'page_source']);
        });
    }

    /** A generated column can't be altered in place: drop it and add it again. */
    private function searchVector(string $expression): void
    {
        DB::statement('DROP INDEX IF EXISTS videos_search_vector');
        DB::statement('ALTER TABLE videos DROP COLUMN IF EXISTS search_vector');
        DB::statement("ALTER TABLE videos ADD COLUMN search_vector tsvector GENERATED ALWAYS AS ({$expression}) STORED");
        DB::statement('CREATE INDEX videos_search_vector ON videos USING GIN (search_vector)');
    }
};
