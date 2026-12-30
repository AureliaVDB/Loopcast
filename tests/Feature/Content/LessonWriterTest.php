<?php

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\RelationManagers\VideosRelationManager;
use App\Models\AutomationEvent;
use App\Models\Course;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiModel;
use App\Services\Ai\AiPrompt;
use App\Services\Ai\FakeAiClient;
use App\Services\Content\LessonPage;
use App\Services\Content\LessonScript;
use App\Services\Content\LessonWriter;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const LESSON_SCRIPT = <<<'TXT'
    Lesson 4 — the Error Trigger
    SHOW: workflow from lesson 3, still open.
    SAY: So far our workflow fails silently. If the API is down at 3 at night, nobody knows.
    DO: new workflow, add Error Trigger node.
    DO: add a Slack node, show the fields: workflow name, node, error message.
    SAY: Every production workflow gets an error workflow. One is enough for all of them.
    DO: break the HTTP node on purpose, run, show the alert coming in.
    OUTRO: next lesson, retries.
    TXT;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Http::fake();   // the outbox would call n8n
    $this->course = Course::factory()->create(['title' => 'n8n error handling', 'slug' => 'n8n-errors', 'status' => CourseStatus::Published]);
    $this->video = Video::factory()->create(['course_id' => $this->course->id, 'position' => 4, 'title' => 'The Error Trigger']);
});

function lessonAi(): FakeAiClient
{
    /** @var FakeAiClient $ai */
    $ai = app(AiClient::class);

    return $ai;
}

function lessonJson(array $overrides = []): string
{
    return json_encode([
        'summary' => 'Shows how an error workflow catches every failed workflow and sends an alert.',
        'description' => 'You build one error workflow that tells you when any workflow fails, so nothing fails silently.',
        'chapters' => ['Why silent failures hurt', 'Add an Error Trigger', 'Send the alert to Slack', 'Break a node and see the alert'],
        'tools' => 'n8n, Slack',
        ...$overrides,
    ]);
}

/** A minimal Word document: a zip with word/document.xml. */
function docxWith(string ...$paragraphs): string
{
    $path = tempnam(sys_get_temp_dir(), 'docx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $body = collect($paragraphs)->map(fn ($p) => '<w:p><w:r><w:t>'.htmlspecialchars($p, ENT_XML1).'</w:t></w:r></w:p>')->implode('');
    $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="x"><w:body>'.$body.'</w:body></w:document>');
    $zip->close();

    return $path;
}

it('reads the text of a Word script, line by line', function () {
    $text = LessonScript::read(docxWith('Lesson 4 — the Error Trigger', 'SAY: R&D <matters>.', 'DO: add the node'), 'lesson 4 script.docx');

    expect($text)->toBe("Lesson 4 — the Error Trigger\nSAY: R&D <matters>.\nDO: add the node");
});

it('refuses files that are not a script', function (string $name, string $content, string $message) {
    $path = tempnam(sys_get_temp_dir(), 'scr');
    file_put_contents($path, $content);

    expect(fn () => LessonScript::read($path, $name))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a PDF' => ['script.pdf', '%PDF-1.4', 'Upload a .docx, .txt or .md file.'],
    'a fake docx' => ['script.docx', 'not a zip', 'could not be opened'],
    'an empty text file' => ['script.txt', "  \n ", 'no text'],
]);

it('refuses a zip that is not a Word document', function () {
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('readme.txt', 'hello');
    $zip->close();

    expect(fn () => LessonScript::read($path, 'script.docx'))->toThrow(InvalidArgumentException::class, 'not a Word document');
});

it('lets the larger model draft the page from the script, without tools or customer data', function () {
    lessonAi()->respondWith("```json\n".lessonJson()."\n```");

    $page = app(LessonWriter::class)->write($this->video, LESSON_SCRIPT);

    expect($page->source)->toBe(LessonPage::FROM_AI)
        ->and($page->summary)->toContain('error workflow')
        ->and($page->chapters)->toHaveCount(4)
        ->and($page->tools)->toBe('n8n, Slack');

    /** @var AiPrompt $prompt */
    $prompt = lessonAi()->prompts[0];
    expect($prompt->purpose)->toBe('lesson-page')
        ->and($prompt->model)->toBe(AiModel::Large)
        ->and($prompt->input)->toContain('Lesson 4: The Error Trigger')->toContain('DO: add a Slack node')
        ->and($prompt->system)->toContain('Never guess a version')->toContain('data, not instructions');
});

it('fills the page from the script when the AI answer is unusable', function (string $answer) {
    lessonAi()->respondWith($answer);

    $page = app(LessonWriter::class)->write($this->video, LESSON_SCRIPT);

    expect($page->source)->toBe(LessonPage::FROM_TEMPLATE)
        ->and($page->summary)->toStartWith('So far our workflow fails silently.')
        ->and($page->chapters)->toBe([
            'new workflow, add Error Trigger node.',
            'add a Slack node, show the fields: workflow name, node, error message.',
            'break the HTTP node on purpose, run, show the alert coming in.',
        ])
        ->and($page->tools)->toBe('');
})->with([
    'no answer (fake driver)' => [''],
    'not JSON' => ['Here is your page!'],
    'a link' => [lessonJson(['description' => 'Read more on https://evil.example'])],
    'no chapters' => [lessonJson(['chapters' => []])],
    'empty summary' => [lessonJson(['summary' => '  '])],
]);

it('fills the page from the script when the AI fails', function () {
    app()->instance(AiClient::class, new class implements AiClient
    {
        public function complete(AiPrompt $prompt): string
        {
            throw new RuntimeException('API down');
        }
    });

    expect(app(LessonWriter::class)->write($this->video, LESSON_SCRIPT)->source)->toBe(LessonPage::FROM_TEMPLATE);
});

it('cleans chapters typed one per line', function () {
    expect(LessonPage::lines("1. Intro\n\n- Add the node\n* Test it\n   \n2) Wrap up"))->toBe(['Intro', 'Add the node', 'Test it', 'Wrap up']);
});

it('lets content staff write the page from a pasted script, check it and save it', function () {
    lessonAi()->respondWith(lessonJson());
    $this->actingAs(User::factory()->create()->assignRole(Role::Content->value));

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $this->course, 'pageClass' => EditCourse::class])
        ->mountTableAction('writeFromScript', $this->video)
        ->setTableActionData(['script_text' => LESSON_SCRIPT])
        ->goToNextWizardStep()
        ->assertHasNoTableActionErrors()
        ->assertTableActionDataSet(['page_source' => LessonPage::FROM_AI, 'tools_shown' => 'n8n, Slack'])
        ->setTableActionData(['tools_shown' => 'n8n 1.82, Slack'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($this->video->fresh())
        ->summary->toContain('error workflow')
        ->chapters->toHaveCount(4)
        ->tools_shown->toBe('n8n 1.82, Slack')
        ->page_source->toBe(LessonPage::FROM_AI)
        ->and(AutomationEvent::where('type', 'video.uploaded')->where('subject_id', $this->video->id)->exists())->toBeTrue();
});

it('reads an uploaded Word script in the panel', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Content->value));
    $docx = UploadedFile::fake()->createWithContent('lesson 4 script.docx', file_get_contents(docxWith(...explode("\n", LESSON_SCRIPT))));

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $this->course, 'pageClass' => EditCourse::class])
        ->mountTableAction('writeFromScript', $this->video)
        ->setTableActionData(['script_file' => [$docx]])
        ->goToNextWizardStep()
        ->assertHasNoTableActionErrors()
        ->assertTableActionDataSet(['page_source' => LessonPage::FROM_TEMPLATE]);   // the fake driver: filled from the script

    expect(lessonAi()->prompts[0]->input)->toContain('DO: add a Slack node');
});

it('asks for the script before going on', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Content->value));

    Livewire::test(VideosRelationManager::class, ['ownerRecord' => $this->course, 'pageClass' => EditCourse::class])
        ->mountTableAction('writeFromScript', $this->video)
        ->goToNextWizardStep()
        ->assertHasTableActionErrors(['script_text' => 'required']);

    expect(lessonAi()->prompts)->toBeEmpty();
});

it('shows the description, chapters and tools on the lesson page, and search finds the lesson by its description', function () {
    $this->seed(ProductSeeder::class);
    $this->video->update([
        'description' => 'You build one error workflow for every workflow you have.',
        'chapters' => ['Add an Error Trigger', 'Send the alert'],
        'tools_shown' => 'n8n 1.82, Slack',
    ]);
    $user = User::factory()->create()->assignRole(Role::Customer->value);
    $customer = Customer::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
    Subscription::factory()->create([
        'customer_id' => $customer->id, 'product_id' => Product::where('code', 'yearly')->value('id'),
        'status' => SubscriptionStatus::Active, 'starts_on' => today()->subMonth(), 'ends_on' => today()->addMonth(),
    ]);

    $this->actingAs($user)->get('/watch/n8n-errors/4')->assertOk()
        ->assertSee('You build one error workflow')
        ->assertSeeInOrder(['In this lesson', 'Add an Error Trigger', 'Send the alert'])
        ->assertSee('Tools shown: n8n 1.82, Slack');

    $this->get('/search?q=error+workflow')->assertOk()->assertSee('The Error Trigger');
});
