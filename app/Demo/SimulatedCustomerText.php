<?php

namespace App\Demo;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiModel;
use App\Services\Ai\AiPrompt;
use Illuminate\Support\Str;
use Throwable;

/**
 * `demo:simulate --real-ai`: Claude (Haiku) writes each simulated customer's mail or question, so a run
 * tests the platform with new text every time, in English, Dutch and French, instead of the same fixed
 * list. Demo only. Any failure returns null and the simulator uses its fixed text.
 */
final class SimulatedCustomerText
{
    /** simulator category => what the customer writes about */
    private const TOPICS = [
        'password' => 'they forgot their password or cannot log in',
        'access' => 'they paid for a plan (by bank transfer or card) and still have no access or login',
        'invoice' => 'an invoice: a copy, a PO number or VAT number that must be on it, or a wrong company name',
        'playback' => 'a video does not play, stays black or keeps loading (maybe only at the office)',
        'find_video' => 'they look for the lesson that explains a topic',
        'team' => 'their team licence: a colleague left, or a new colleague needs a seat',
        'refund' => 'they want to cancel their plan or get a refund',
        'course_request' => 'they would like a course about a tool or topic that is missing',
        'other' => 'something else: a question about the company, a compliment, a workshop for their team, languages, discounts',
    ];

    private const LANGUAGES = ['English' => 60, 'Dutch' => 30, 'French' => 10];

    public function __construct(private AiClient $ai) {}

    /** @return array{0: string, 1: string}|null [subject, body] */
    public function mail(string $category, string $firstName): ?array
    {
        $topic = self::TOPICS[$category] ?? self::TOPICS['other'];
        $text = $this->write('sim-customer-mail', <<<TXT
            Write one realistic e-mail that a customer of LoopCasts sends to its support mailbox.
            LoopCasts sells online video courses about automation by subscription. Some of its courses: {$this->courses()}.
            The customer writes about: {$topic}.
            Language: {$this->language()}. Signed with the first name {$firstName}. 20 to 90 words, any tone, sometimes with a small typo.
            No real e-mail addresses, phone numbers or links.
            Answer in exactly this format and nothing else:
            Subject: <subject>

            <body>
            TXT, 300);

        if ($text === null || ! preg_match('/^\s*Subject:\s*(.+?)\R+(.+)$/s', $text, $m)) {
            return null;
        }

        return [Str::limit(trim($m[1]), 120, ''), trim($m[2])];
    }

    public function question(): ?string
    {
        $text = $this->write('sim-customer-question', <<<TXT
            Write one short question that a customer types into the help box of LoopCasts, a site with video courses about automation.
            Some of its courses: {$this->courses()}.
            Most questions look for a lesson about a topic; some are about invoices, passwords, team seats or videos that do not play.
            Language: {$this->language()}. At most 15 words. Answer with the question only.
            TXT, 60);

        return $text === null ? null : Str::limit(trim($text, " \t\n\r\"'"), 200, '');
    }

    private function write(string $purpose, string $instructions, int $maxTokens): ?string
    {
        try {
            $text = trim($this->ai->complete(new AiPrompt(purpose: $purpose, system: 'You write test data for a demo. Follow the format exactly.',
                input: $instructions, model: AiModel::Small, maxTokens: $maxTokens)));
        } catch (Throwable) {
            return null;
        }

        return $text === '' ? null : $text;
    }

    private function courses(): string
    {
        return Course::where('status', CourseStatus::Published)->inRandomOrder()->limit(6)->pluck('title')->join(', ');
    }

    private function language(): string
    {
        $roll = mt_rand(1, array_sum(self::LANGUAGES));
        foreach (self::LANGUAGES as $language => $weight) {
            if (($roll -= $weight) <= 0) {
                return $language;
            }
        }

        return 'English';
    }
}
