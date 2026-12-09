<?php

use App\Enums\Role;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Filament\Resources\SocialPosts\Pages\ListSocialPosts;
use App\Models\AutomationEvent;
use App\Models\Course;
use App\Models\SocialPost;
use App\Models\User;
use App\Models\Video;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiModel;
use App\Services\Ai\FakeAiClient;
use App\Services\Automation\AutomationTokens;
use App\Services\Social\SocialDrafter;
use App\Services\Social\SocialRequests;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Http::fake();   // the outbox would call n8n
    $this->course = Course::factory()->create(['title' => 'n8n for beginners']);
    $this->video = Video::factory()->create([
        'course_id' => $this->course->id, 'position' => 7, 'title' => 'Retry a failed step',
        'summary' => 'How to set retries on an HTTP node, and when to send the error to an error workflow instead.',
    ]);
});

function fakeAi(): FakeAiClient
{
    /** @var FakeAiClient $ai */
    $ai = app(AiClient::class);

    return $ai;
}

function aiPosts(array $overrides = []): string
{
    return "```json\n".json_encode([
        'linkedin' => 'Flaky APIs break automations. Lesson 7 shows how retries keep a workflow going.',
        'x' => 'A flaky API should not break your workflow. Retries, explained in 6 minutes.',
        'instagram' => "Retries keep your automation alive.\n\n#n8n #automation #nocode",
        'youtube' => 'In this lesson you set retries on an HTTP node and learn when to hand off to an error workflow.',
        ...$overrides,
    ])."\n```";
}

it('drafts one post per platform with the AI, from staff text only, and adds the course link itself', function () {
    fakeAi()->respondWith(aiPosts());

    $posts = app(SocialDrafter::class)->draft($this->video)->keyBy('platform');

    expect($posts->keys()->all())->toBe(['linkedin', 'x', 'instagram', 'youtube'])
        ->and($posts->every(fn (SocialPost $p) => $p->source === SocialPost::FROM_AI && $p->status === SocialPost::DRAFT))->toBeTrue()
        ->and($posts['x']->text)->toEndWith(route('courses.show', $this->course))
        ->and($posts['instagram']->text)->not->toContain('http');

    $prompt = fakeAi()->prompts[0];
    expect($prompt->purpose)->toBe('social-drafts')
        ->and($prompt->model)->toBe(AiModel::Large)
        ->and($prompt->input)->toContain('Retry a failed step')->toContain('n8n for beginners')->toContain('retries on an HTTP node');
});

it('uses the standard text for a post the AI got wrong, and for all of them offline', function () {
    fakeAi()->respondWith(aiPosts(['x' => str_repeat('too long ', 40), 'linkedin' => 'See https://evil.example for more']));

    $posts = app(SocialDrafter::class)->draft($this->video)->keyBy('platform');
    expect($posts['x']->source)->toBe(SocialPost::FROM_TEMPLATE)
        ->and(mb_strlen($posts['x']->text))->toBeLessThanOrEqual(280)
        ->and($posts['linkedin']->source)->toBe(SocialPost::FROM_TEMPLATE)
        ->and($posts['linkedin']->text)->not->toContain('evil')
        ->and($posts['youtube']->source)->toBe(SocialPost::FROM_AI);

    // The fake driver answers with nothing: every post gets the standard text, nothing fails.
    $offline = app(SocialDrafter::class)->draft($this->video);
    expect($offline)->toHaveCount(4)
        ->and($offline->every(fn (SocialPost $p) => $p->source === SocialPost::FROM_TEMPLATE))->toBeTrue()
        ->and($offline->firstWhere('platform', 'linkedin')->text)->toContain('Retry a failed step');
});

it('replaces only untouched drafts, and gives a retried event the same drafts without a second AI call', function () {
    $first = app(SocialDrafter::class)->draft($this->video)->keyBy('platform');
    $first['linkedin']->update(['text' => 'My own words', 'edited' => true]);
    $first['x']->update(['status' => SocialPost::POSTED, 'posted_at' => now()]);

    app(SocialDrafter::class)->draft($this->video);
    expect(SocialPost::where('video_id', $this->video->id)->count())->toBe(6)   // 2 kept + 4 new
        ->and(SocialPost::where('text', 'My own words')->exists())->toBeTrue()
        ->and(SocialPost::where('status', SocialPost::POSTED)->count())->toBe(1);

    $event = app(SocialRequests::class)->request($this->video);
    $once = app(SocialDrafter::class)->draft($this->video, $event);
    $again = app(SocialDrafter::class)->draft($this->video, $event);
    expect($again->pluck('id')->all())->toBe($once->pluck('id')->all())
        ->and(fakeAi()->prompts)->toHaveCount(3);
});

it('gives workflow 4 the drafts for its event, with its own token only', function () {
    $event = app(SocialRequests::class)->request($this->video);
    expect($event->type)->toBe('video.uploaded');

    $this->postJson('/api/social/drafts', ['event' => $event->uuid])->assertUnauthorized();
    $token = app(AutomationTokens::class)->issue('social')->plainTextToken;

    $json = $this->withToken($token)->postJson('/api/social/drafts', ['event' => $event->uuid])->assertOk()->json();
    expect($json)->toMatchArray(['video_id' => $this->video->id, 'drafts' => 4, 'by_ai' => 0])
        ->and($json['mail']['subject'])->toBe('Social posts to check: Retry a failed step')
        ->and($json['mail']['text'])->toContain('/admin/social-posts')
        ->and($event->fresh()->processed_at)->not->toBeNull();

    $this->withToken($token)->postJson('/api/social/drafts', ['event' => (string) str()->uuid()])->assertNotFound();
    $this->withToken($token)->getJson('/api/billing/overdue')->assertForbidden();
});

it('asks for drafts when content staff add a lesson in the panel', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Content->value));

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $this->course, 'pageClass' => EditCourse::class])
        ->callTableAction('create', data: ['position' => 8, 'title' => 'Error workflows', 'summary' => 'One workflow that catches every failure.'])
        ->assertHasNoTableActionErrors();

    $video = Video::where('title', 'Error workflows')->firstOrFail();
    expect(AutomationEvent::where('type', 'video.uploaded')->where('subject_id', $video->id)->exists())->toBeTrue()
        ->and($video->summary)->toBe('One workflow that catches every failure.');
});

it('lets marketing edit, copy and mark a post as posted; content does not see the list', function () {
    $post = app(SocialDrafter::class)->draft($this->video)->firstWhere('platform', 'x');

    $this->actingAs(User::factory()->create()->assignRole(Role::Content->value))->get('/admin/social-posts')->assertForbidden();

    $this->actingAs($marketer = User::factory()->create()->assignRole(Role::Marketing->value));
    $this->get('/admin/social-posts')->assertOk()->assertSee('Retry a failed step');

    Livewire::test(ListSocialPosts::class)
        ->callTableAction('edit', $post, data: ['text' => 'Retries in n8n, the short version.'])
        ->callTableAction('posted', $post);

    expect($post->fresh())
        ->text->toBe('Retries in n8n, the short version.')
        ->edited->toBeTrue()
        ->status->toBe(SocialPost::POSTED)
        ->posted_by->toBe($marketer->id);
});
