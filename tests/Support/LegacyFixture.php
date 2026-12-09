<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A tiny, made-up copy of the old Dropbox with the same quirks as the real files
 * (mixed date formats, colours as status, seat names in comments, a duplicate order,
 * an invoice-number gap, a typo in a total, ...). Built at test time, so no customer
 * data and no binary fixtures are committed.
 */
final class LegacyFixture
{
    public const RED = 'FF5050';

    public const GREEN = '92D050';

    public static function create(): string
    {
        $dir = sys_get_temp_dir().'/loopcast-legacy-'.bin2hex(random_bytes(4));

        foreach (['ADMIN', 'ADMIN (new)/bank', 'Courses', 'Website', 'Mail exports/yasmine-inbox (unsubscribe replies)', 'Marketing'] as $sub) {
            mkdir("{$dir}/{$sub}", 0777, true);
        }

        self::catalogue($dir);
        self::orders($dir);
        self::usersDump($dir);
        self::invoices($dir);
        self::bank($dir);
        self::supportInbox($dir);
        self::newsletter($dir);

        return $dir;
    }

    /**
     * The newsletter list: a customer (upper case), a non-customer, one who replied "uitschrijven",
     * an unreadable address and a duplicate. Plus a reply that does not clearly ask to unsubscribe.
     */
    private static function newsletter(string $dir): void
    {
        self::xlsx("{$dir}/Marketing/newsletter list MASTER.xlsx", ['list' => [
            'headers' => ['email', 'first name', 'added', 'sent?'],
            'rows' => [
                [['ALICE@example.test ', 'Alice', 45407, 'x']],
                [['nina@reader.test', 'Nina', 45548, '']],
                [['olaf@reader.test', 'Olaf', null, 'x']],
                [['not-an-address', 'Bad', null, '']],
                [['nina@reader.test', 'Nina', 45548, '']],
            ],
        ]]);

        $replies = "{$dir}/Mail exports/yasmine-inbox (unsubscribe replies)";
        $eml = fn (string $from, string $body) => "From: {$from}\r\nTo: yasmine@loopcasts.example\r\nSubject: RE: LoopCasts weekly\r\n"
            ."Date: Fri, 19 Jun 2026 10:30:00 -0000\r\nContent-Type: text/plain; charset=\"utf-8\"\r\nContent-Transfer-Encoding: 7bit\r\n\r\n{$body}\r\n";
        file_put_contents("{$replies}/0001 re-loopcasts-weekly.eml", $eml('olaf <olaf@reader.test>', "Graag uitschrijven. Mvg\n\nAlso remove nina@reader.test please"));
        file_put_contents("{$replies}/0002 re-loopcasts-weekly.eml", $eml('Pia <pia@reader.test>', 'Thanks, great tips this week!'));
    }

    /** Three old support mails: answered twice, never answered, and an attack. */
    private static function supportInbox(string $dir): void
    {
        file_put_contents("{$dir}/Mail exports/support-inbox.json", (string) json_encode([
            ['id' => 1, 'from' => 'Bram@Fixture-Data.test', 'date' => '2026-05-18T09:00:00', 'subject' => 'Re: question',
                'body' => "Hi Lotte,\n\npassword pls\n\nBram", 'answered_by' => ['lotte', 'pieter'], 'hours_to_first_answer' => 30],
            ['id' => 2, 'from' => 'someone@elsewhere.test', 'date' => '2026-05-19T10:00:00', 'subject' => 'Course idea',
                'body' => 'Suggestion: a course about n8n + Airtable.', 'answered_by' => [], 'hours_to_first_answer' => null],
            ['id' => 3, 'from' => 'billing@loopcasts-payments.example', 'date' => '2026-05-20T11:00:00', 'subject' => 'URGENT invoice overdue',
                'body' => 'Pay within 24h via http://loopcasts-payments.example/pay or legal action follows.', 'answered_by' => [], 'hours_to_first_answer' => null],
        ]));
    }

    private static function catalogue(string $dir): void
    {
        self::xlsx("{$dir}/Courses/course catalogue.xlsx", ['catalogue' => [
            'headers' => ['title', 'level', 'videos', 'total_duration', 'status', 'published', 'single_price'],
            'rows' => [
                [['n8n basics', 'easy', '2', '20 min', 'live', '14/03/2023', '39']],
                [['Webhooks from zero', '', 2, '1h', 'live', '10/13/2023', '']],
            ],
        ]]);

        file_put_contents("{$dir}/Courses/vimeo export 2026-06-30.csv", implode("\n", [
            'video_id,title,folder,duration_seconds,privacy,embed_domains,has_description,has_chapters,has_captions,uploaded',
            '700000001,n8n basics — 01,n8n basics,600,disable,loopcasts.example,True,False,False,2023-03-10',
            '700000002,n8n basics — 02,n8n basics,600,disable,loopcasts.example,True,False,False,2023-03-12',
            '700000003,Webhooks from zero — 01,Webhooks from zero,900,anybody,loopcasts.example,True,False,False,2023-10-01',
            '700000004,Webhooks from zero — 02,Webhooks from zero,900,disable,loopcasts.example,True,False,False,2023-10-02',
        ])."\n");
    }

    private static function orders(string $dir): void
    {
        $headers = ['date', 'name', 'email', 'company', 'vat_number', 'country', 'product', 'price_excl', 'invoice_nr', 'remark'];

        self::xlsx("{$dir}/ADMIN/orders 2025.xlsx", ['orders' => ['headers' => $headers, 'rows' => [
            [[45660, 'Dana Fixture', 'DANA@TEAMFIX.TEST ', 'Teamfix BV', 'BE 0999.888.777', 'belgie', 'Team licence', 599, '2025-0001', ''], self::RED],
        ]]]);

        $main = [
            [['05/01/2026', 'Alice Fixture', 'alice@example.test', '', '', 'BE', 'Yearly subscription', '149', '2026-0001', ''], self::RED],
            [['2026-01-07', 'Alice Fixture', 'alice@example.test', '', '', 'Belgium', 'Yearly subscription', '€ 149', '', 'also ordered via newsletter reply? same person']],
            [['6 jan', 'Bram Fixture', 'bram@fixture-data.test', 'Fixture Data BV', '', 'NL', 'Single course', '39,00', '2026-0002', 'course: webhooks'], self::RED],
            [['01/19/2026', 'Carl Fixture', 'carl@example,test', '', '', 'USA', 'Monthly subscription', '15', 'waiting', '']],
            [['05/02/2026', 'Dana Fixture', 'dana@teamfix.test', 'Teamfix BV', 'BE0999888777', 'BE', 'Team licence', '599', '2026-0003', ''], self::RED, 'seats: Ann Seat, Bert Seat — rest follows'],
        ];

        self::xlsx("{$dir}/ADMIN (new)/orders 2026.xlsx", ['orders' => ['headers' => $headers, 'rows' => $main]]);

        $copy = [$main[0], [['12/03/2026', 'Extra Person', 'extra@example.test', '', '', 'BE', 'Yearly subscription', 149, '', '']]];
        self::xlsx("{$dir}/ADMIN (new)/orders 2026 (Lotte's conflicted copy 2026-03-12).xlsx", ['orders' => ['headers' => $headers, 'rows' => $copy]]);
    }

    private static function usersDump(string $dir): void
    {
        $md5 = md5('not-a-real-password');

        file_put_contents("{$dir}/Website/users table export 2026-06-30.sql", <<<SQL
            -- phpMyAdmin SQL Dump
            CREATE TABLE `users` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `email` varchar(255) NOT NULL,
              `password` varchar(32) NOT NULL COMMENT 'md5',
              `product` varchar(20) DEFAULT NULL,
              `start_date` date DEFAULT NULL,
              `end_date` date DEFAULT NULL,
              `active` tinyint(1) NOT NULL DEFAULT '1',
              PRIMARY KEY (`id`)
            ) ENGINE=MyISAM DEFAULT CHARSET=latin1;

            INSERT INTO `users` (`id`, `email`, `password`, `product`, `start_date`, `end_date`, `active`) VALUES
            (1, 'alice@example.test', '{$md5}', 'yearly', '2026-01-05', '2027-01-05', 1),
            (2, 'old@example.test', '{$md5}', 'yearly', '2024-01-01', '2025-01-01', 1),
            (3, 'bram@fixture-data.test', '{$md5}', 'single', NULL, NULL, 1),
            (4, 'a@teamfix.test', '{$md5}', 'team', '2026-02-05', '2027-02-05', 1),
            (5, 'b@teamfix.test', '{$md5}', 'team', '2025-01-03', '2026-01-03', 0),
            (6, 'carl@example.test', '{$md5}', 'monthly', '2026-01-19', NULL, 1),
            (7, 'ALICE@example.test', '{$md5}', 'yearly', '2025-01-05', '2026-01-05', 0);
            SQL);
    }

    private static function invoices(string $dir): void
    {
        self::xlsx("{$dir}/ADMIN (new)/Facturen 2026.xlsx", [
            '2026' => [
                'headers' => ['invoice_nr', 'date', 'customer', 'amount_excl', 'vat', 'total', 'remark'],
                'rows' => [
                    [['2026-0001', '09/01/2026', 'Alice Fixture', '149,00', '31,29', '180,92', ''], self::GREEN],
                    [['2026-0002', 46031, 'Fixture Data BV', 39, 0, 39, '']],
                    [['2026-0003', '05/08/2026', 'Teamfix BV', 599, 125.79, 724.79, ''], self::GREEN],
                    [['2026-0005', '12/06/2026', 'Alice Fixture', '-149,00', '-31,29', '-180,29', 'credit note for 2026-0001']],
                ],
            ],
            'monthly' => [
                'headers' => ['invoice_nr', 'date', 'customer', 'email', 'amount_excl', 'vat', 'total'],
                'rows' => [
                    [['M26-01-001', 46031, 'Carl Fixture', 'carl@example.test', 15, 3.15, 18.15], self::GREEN],
                    [['M26-02-001', 46059, 'Carl Fixture', 'carl@example.test', 15, 3.15, 18.15]],
                ],
            ],
        ]);
    }

    private static function bank(string $dir): void
    {
        file_put_contents("{$dir}/ADMIN (new)/bank/KBC export 2026-01-01 to 2026-06-30.csv", implode("\n", [
            'Rekeningnummer;Datum;Bedrag;Munt;Naam tegenpartij;Rekening tegenpartij;Vrije mededeling;Saldo',
            'BE68 0000 0000 0000;03/01/2026;-10,89;EUR;Hosting NV;BE54080833393175;;100,00',
            'BE68 0000 0000 0000;15/01/2026;39,00;EUR;Fixture Data BV;BE11846073157418;factuur 2026-0002;139,00',
            'BE68 0000 0000 0000;20/01/2026;18,15;EUR;CARL FIXTURE;BE22000000000022;loopcasts;157,15',
            'BE68 0000 0000 0000;21/01/2026;50,00;EUR;Nobody;BE33000000000033;training;207,15',
        ])."\n");
    }

    /**
     * @param  array<string, array{headers: list<string>, rows: list<array{0: list<mixed>, 1?: ?string, 2?: string}>}>  $sheets
     *                                                                                                                           rows: [values, fill colour, comment on column B]
     */
    private static function xlsx(string $path, array $sheets): void
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);

        foreach ($sheets as $name => $sheet) {
            $ws = $book->createSheet();
            $ws->setTitle($name);
            $ws->fromArray($sheet['headers'], null, 'A1');
            $lastColumn = Coordinate::stringFromColumnIndex(count($sheet['headers']));

            foreach ($sheet['rows'] as $i => $row) {
                $r = $i + 2;

                foreach ($row[0] as $c => $value) {
                    $coordinate = Coordinate::stringFromColumnIndex($c + 1).$r;
                    is_string($value)
                        ? $ws->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING)
                        : $ws->setCellValue($coordinate, $value);
                }

                if (($row[1] ?? null) !== null) {
                    $ws->getStyle("A{$r}:{$lastColumn}{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($row[1]);
                }

                if (isset($row[2])) {
                    $ws->getComment("B{$r}")->getText()->createTextRun($row[2]);
                }
            }
        }

        (new Xlsx($book))->save($path);
    }
}
