<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One catalogue for the website, the player and the shop
 * (replaces course catalogue.xlsx and the hand-made HTML pages).
 * Money is stored in cents (integers) to avoid rounding errors.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();              // monthly, yearly, team, single, workshop
            $table->string('name');
            $table->string('type');                        // App\Enums\ProductType
            $table->string('billing_period');              // App\Enums\BillingPeriod
            $table->unsignedInteger('price_excl_cents')->nullable(); // null = on quote
            $table->unsignedSmallInteger('seats')->default(1);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('level');                       // App\Enums\CourseLevel
            $table->string('status')->default('draft');    // App\Enums\CourseStatus
            $table->date('published_on')->nullable();
            $table->unsignedInteger('single_price_cents')->default(3900);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('storage_path')->nullable();    // object key in MinIO
            $table->string('legacy_vimeo_id')->nullable()->unique();
            $table->boolean('has_captions')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videos');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('products');
    }
};
