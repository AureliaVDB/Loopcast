<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            // What the lesson shows, in a few lines by content staff: the input for the social post drafts.
            $table->text('summary')->nullable()->after('title');
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_id')->constrained()->cascadeOnDelete();
            $table->foreignId('automation_event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 20);                 // linkedin | x | instagram | youtube
            $table->text('text');
            $table->string('source', 20);                   // ai | template
            $table->string('status', 20);                   // draft | posted | discarded
            $table->boolean('edited')->default(false);       // changed by a person after drafting
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['video_id', 'platform', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
        Schema::table('videos', fn (Blueprint $table) => $table->dropColumn('summary'));
    }
};
