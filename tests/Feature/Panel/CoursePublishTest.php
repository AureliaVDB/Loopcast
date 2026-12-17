<?php

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Filament\Resources\Courses\Pages\ViewCourse;
use App\Models\Course;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->course = Course::factory()->create(['title' => 'Automation basics', 'status' => CourseStatus::Draft]);
});

it('publishes a draft course in one click, and takes it back', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Admin->value));

    Livewire::test(ViewCourse::class, ['record' => $this->course->getRouteKey()])
        ->assertActionVisible('publish')->assertActionHidden('unpublish')
        ->callAction('publish');
    expect($this->course->fresh()->status)->toBe(CourseStatus::Published);
    $this->get(route('courses.show', $this->course))->assertOk();

    Livewire::test(ViewCourse::class, ['record' => $this->course->getRouteKey()])->callAction('unpublish');
    expect($this->course->fresh()->status)->toBe(CourseStatus::Draft);
});

it('does not let staff outside content and admin publish', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Support->value));

    Livewire::test(ViewCourse::class, ['record' => $this->course->getRouteKey()])->assertActionHidden('publish');
    expect($this->course->fresh()->status)->toBe(CourseStatus::Draft);
});
