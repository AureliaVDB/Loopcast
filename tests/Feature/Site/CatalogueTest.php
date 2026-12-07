<?php

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Models\Course;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->n8n = Course::factory()->create(['title' => 'n8n Error Handling', 'slug' => 'n8n-error-handling', 'level' => CourseLevel::Intermediate, 'status' => CourseStatus::Published, 'description' => 'Build workflows that never fail silently.']);
    Video::factory()->create(['course_id' => $this->n8n->id, 'position' => 1, 'title' => 'Retrying failed HTTP requests', 'duration_seconds' => 610]);
    Video::factory()->create(['course_id' => $this->n8n->id, 'position' => 2, 'title' => 'The error workflow', 'duration_seconds' => 480]);
    $this->draft = Course::factory()->create(['title' => 'Secret Draft Course', 'slug' => 'secret-draft', 'status' => CourseStatus::Draft]);
    Video::factory()->create(['course_id' => $this->draft->id, 'position' => 1, 'title' => 'Draft retry lesson']);
});

it('shows the home page, the catalogue and the pricing to everyone', function () {
    $this->get('/')->assertOk()->assertSee('n8n Error Handling')->assertSee('Yearly subscription')->assertDontSee('Secret Draft Course');
    $this->get('/courses')->assertOk()->assertSee('n8n Error Handling')->assertSee('2 videos')->assertSee('18 min')->assertDontSee('Secret Draft');
    $this->get('/pricing')->assertOk()->assertSee('€ 149,00')->assertSee('€ 15,00')->assertSee('€ 599,00')->assertDontSee('Company workshop');
});

it('filters the catalogue by level and by words', function () {
    Course::factory()->create(['title' => 'Bash for Beginners', 'level' => CourseLevel::Beginner, 'status' => CourseStatus::Published]);

    $this->get('/courses?level=beginner')->assertSee('Bash for Beginners')->assertDontSee('n8n Error Handling');
    $this->get('/courses?q=silently')->assertSee('n8n Error Handling')->assertDontSee('Bash for Beginners');   // found in the description
});

it('shows a course page with its lessons, and buy buttons for visitors', function () {
    $this->get('/courses/n8n-error-handling')->assertOk()
        ->assertSeeInOrder(['Retrying failed HTTP requests', '10:10', 'The error workflow', '8:00'])
        ->assertSee('Buy this course')
        ->assertSee(route('checkout', ['product' => 'single', 'course' => 'n8n-error-handling']), false);
});

it('hides draft courses from the public but shows them to content staff', function () {
    $this->get('/courses/secret-draft')->assertNotFound();

    $pieter = User::factory()->create()->assignRole(Role::Content->value);
    $this->actingAs($pieter)->get('/courses/secret-draft')->assertOk()->assertSee('only staff can see this page');
});

it('finds videos by meaning of the words, ranked, without drafts (Postgres full-text search)', function () {
    $this->get('/search?q=retries')   // "retries" matches "Retrying" (English stemming)
        ->assertOk()
        ->assertSee('Retrying failed HTTP requests')
        ->assertDontSee('Draft retry lesson');

    $this->get('/search?q=error')->assertSeeInOrder(['Courses', 'n8n Error Handling', 'Videos', 'The error workflow']);
    $this->get('/search?q=kubernetes')->assertSee('Nothing found');
});

it('copes with search input that is not valid search syntax', function () {
    $this->get('/search?q='.urlencode('"retry & | !! ('))->assertOk();
    $this->get('/courses?q='.urlencode("' OR 1=1 --"))->assertOk();
});
