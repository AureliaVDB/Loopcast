<?php

namespace App\Services\Help;

use App\Enums\TicketCategory;

/**
 * The fixed part of every answer: what is true for this kind of question, written by us.
 * The facts and links a customer acts on come from here, never from the AI.
 */
final class HelpTopics
{
    /** Topics a person has to handle: the answer always offers "send to support". */
    public const NEEDS_A_PERSON = [TicketCategory::AccessAfterPayment, TicketCategory::CancelRefund, TicketCategory::CourseRequest, TicketCategory::Other];

    /** @return array{text: string, link: ?array{label: string, url: string}}|null */
    public static function card(TicketCategory $topic): ?array
    {
        $account = ['label' => 'My account', 'url' => route('account')];

        return match ($topic) {
            TicketCategory::Password => [
                'text' => 'To choose a new password: log out, then press "Forgot password" on the login page. The link goes only to the e-mail address of your account and works for 60 minutes. We never send passwords by mail.',
                'link' => null,
            ],
            TicketCategory::AccessAfterPayment => [
                'text' => 'Paid by bank transfer? That takes 1 to 2 working days. As soon as the payment arrives your access starts and you get a mail. What you can watch now is on your account page. Paid more than 2 working days ago? Send this to support and we check it.',
                'link' => $account,
            ],
            TicketCategory::Invoice => [
                'text' => 'Every invoice is on your account page as a PDF. A sent invoice cannot be changed (accounting rules): for a missing VAT or PO number, send this to support and finance makes a credit note and a new invoice.',
                'link' => $account,
            ],
            TicketCategory::Playback => [
                'text' => 'When the player stays black or keeps loading, it is almost always: (1) a company firewall: ask your IT team to allow '
                    .self::videoHost().'; (2) an ad blocker or privacy extension: turn it off for our site; (3) an old tab: reload, or try another browser. Works at home but not at work? Then it is the firewall.',
                'link' => null,
            ],
            TicketCategory::TeamSeats => [
                'text' => 'As the owner of a team licence you add or free seats yourself under "Team seats" on your account page. A new colleague gets a mail to choose a password.',
                'link' => $account,
            ],
            TicketCategory::CancelRefund => [
                'text' => 'Cancelling and refunds are decided personally by Marieke. Send your question to support and you get an answer within one working day.',
                'link' => null,
            ],
            TicketCategory::CourseRequest => [
                'text' => 'Thanks for the idea! Send it to support: new courses are planned from these requests.',
                'link' => null,
            ],
            TicketCategory::FindVideo, TicketCategory::Other => null,
        };
    }

    private static function videoHost(): string
    {
        return (string) (parse_url((string) config('loopcast.video_public_endpoint'), PHP_URL_HOST) ?: 'our video server');
    }
}
