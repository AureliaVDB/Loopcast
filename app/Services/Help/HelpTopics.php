<?php

namespace App\Services\Help;

use App\Enums\TicketCategory;

/**
 * The fixed part of every answer: what is true for this kind of question, written by us.
 * The facts and links a customer acts on come from here, never from the AI.
 * In English, Dutch and French: the AI recognises the question's language, and the fixed
 * text follows it (English when unknown, as with the offline rules).
 */
final class HelpTopics
{
    /** Topics a person has to handle: the answer always offers "send to support". */
    public const NEEDS_A_PERSON = [TicketCategory::AccessAfterPayment, TicketCategory::CancelRefund, TicketCategory::CourseRequest, TicketCategory::Other];

    public const LANGUAGES = ['en', 'nl', 'fr'];

    /** @return array{text: string, link: ?array{label: string, url: string}}|null */
    public static function card(TicketCategory $topic, ?string $language = null): ?array
    {
        $language = in_array($language, self::LANGUAGES, true) ? $language : 'en';
        $text = self::texts(self::videoHost())[$topic->value][$language] ?? null;
        if ($text === null) {
            return null;
        }

        $withAccount = in_array($topic, [TicketCategory::AccessAfterPayment, TicketCategory::Invoice, TicketCategory::TeamSeats], true);
        $label = ['en' => 'My account', 'nl' => 'Mijn account', 'fr' => 'Mon compte'][$language];

        return ['text' => $text, 'link' => $withAccount ? ['label' => $label, 'url' => route('account')] : null];
    }

    /** @return array<string, array<string, string>> topic => language => text */
    private static function texts(string $host): array
    {
        return [
            TicketCategory::Password->value => [
                'en' => 'To choose a new password: log out, then press "Forgot password" on the login page. The link goes only to the e-mail address of your account and works for 60 minutes. We never send passwords by mail.',
                'nl' => 'Een nieuw wachtwoord kiezen: log uit en klik op de inlogpagina op "Forgot password". De link gaat alleen naar het e-mailadres van je account en werkt 60 minuten. We sturen nooit wachtwoorden per mail.',
                'fr' => 'Pour choisir un nouveau mot de passe : déconnectez-vous, puis cliquez sur « Forgot password » sur la page de connexion. Le lien est envoyé uniquement à l\'adresse e-mail de votre compte et reste valable 60 minutes. Nous n\'envoyons jamais de mot de passe par e-mail.',
            ],
            TicketCategory::AccessAfterPayment->value => [
                'en' => 'Paid by bank transfer? That takes 1 to 2 working days. As soon as the payment arrives your access starts and you get a mail. What you can watch now is on your account page. Paid more than 2 working days ago? Send this to support and we check it.',
                'nl' => 'Betaald met een overschrijving? Dat duurt 1 tot 2 werkdagen. Zodra de betaling binnen is, start je toegang en krijg je een mail. Wat je nu al kunt bekijken, staat op je accountpagina. Meer dan 2 werkdagen geleden betaald? Stuur dit naar support, dan kijken we het na.',
                'fr' => 'Vous avez payé par virement ? Cela prend 1 à 2 jours ouvrables. Dès que le paiement arrive, votre accès commence et vous recevez un e-mail. Ce que vous pouvez déjà regarder se trouve sur votre page de compte. Payé il y a plus de 2 jours ouvrables ? Envoyez ceci au support et nous vérifions.',
            ],
            TicketCategory::Invoice->value => [
                'en' => 'Every invoice is on your account page as a PDF. A sent invoice cannot be changed (accounting rules): for a missing VAT or PO number, send this to support and finance makes a credit note and a new invoice.',
                'nl' => 'Elke factuur staat als pdf op je accountpagina. Een verstuurde factuur kan niet meer veranderen (boekhoudregels): ontbreekt er een btw- of PO-nummer, stuur dit dan naar support en finance maakt een creditnota en een nieuwe factuur.',
                'fr' => 'Chaque facture se trouve en PDF sur votre page de compte. Une facture envoyée ne peut pas être modifiée (règles comptables) : s\'il manque un numéro de TVA ou de bon de commande, envoyez ceci au support et la comptabilité établit une note de crédit et une nouvelle facture.',
            ],
            TicketCategory::Playback->value => [
                'en' => "When the player stays black or keeps loading, it is almost always: (1) a company firewall: ask your IT team to allow {$host}; (2) an ad blocker or privacy extension: turn it off for our site; (3) an old tab: reload, or try another browser. Works at home but not at work? Then it is the firewall.",
                'nl' => "Blijft de speler zwart of blijft hij laden, dan is het bijna altijd: (1) een bedrijfsfirewall: vraag je IT-team om {$host} toe te laten; (2) een adblocker of privacy-extensie: zet die uit voor onze site; (3) een oud tabblad: herlaad de pagina of probeer een andere browser. Werkt het thuis wel, maar op het werk niet? Dan is het de firewall.",
                'fr' => "Si le lecteur reste noir ou charge sans fin, c'est presque toujours : (1) un pare-feu d'entreprise : demandez à votre service IT d'autoriser {$host} ; (2) un bloqueur de publicités ou une extension de confidentialité : désactivez-le pour notre site ; (3) un ancien onglet : rechargez la page ou essayez un autre navigateur. Ça marche à la maison mais pas au bureau ? C'est le pare-feu.",
            ],
            TicketCategory::TeamSeats->value => [
                'en' => 'As the owner of a team licence you add or free seats yourself under "Team seats" on your account page. A new colleague gets a mail to choose a password.',
                'nl' => 'Als eigenaar van een teamlicentie voeg je zelf plaatsen toe of maak je ze vrij onder "Team seats" op je accountpagina. Een nieuwe collega krijgt een mail om een wachtwoord te kiezen.',
                'fr' => 'En tant que propriétaire d\'une licence d\'équipe, vous ajoutez ou libérez vous-même des places sous « Team seats » sur votre page de compte. Un nouveau collègue reçoit un e-mail pour choisir un mot de passe.',
            ],
            TicketCategory::CancelRefund->value => [
                'en' => 'Cancelling and refunds are decided personally by Marieke. Send your question to support and you get an answer within one working day.',
                'nl' => 'Over opzeggen en terugbetalen beslist Marieke persoonlijk. Stuur je vraag naar support en je krijgt binnen één werkdag een antwoord.',
                'fr' => 'Les résiliations et remboursements sont décidés personnellement par Marieke. Envoyez votre question au support et vous recevrez une réponse dans un délai d\'un jour ouvrable.',
            ],
            TicketCategory::CourseRequest->value => [
                'en' => 'Thanks for the idea! Send it to support: new courses are planned from these requests.',
                'nl' => 'Bedankt voor het idee! Stuur het naar support: nieuwe cursussen worden op basis van deze vragen gepland.',
                'fr' => 'Merci pour l\'idée ! Envoyez-la au support : les nouveaux cours sont planifiés à partir de ces demandes.',
            ],
        ];
    }

    private static function videoHost(): string
    {
        return (string) (parse_url((string) config('loopcast.video_public_endpoint'), PHP_URL_HOST) ?: 'our video server');
    }
}
