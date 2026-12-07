<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** The support mix from the handbook (share of all support mail in brackets). */
enum TicketCategory: string implements HasColor, HasLabel
{
    case Password = 'password';                         // forgot password (25%)
    case AccessAfterPayment = 'access_after_payment';   // paid, where is my login (15%)
    case Invoice = 'invoice';                           // invoice copy / VAT / PO number (15%)
    case Playback = 'playback';                         // video won't play (10%)
    case FindVideo = 'find_video';                      // which video explains X (10%)
    case TeamSeats = 'team_seats';                      // team seat change (5%)
    case CancelRefund = 'cancel_refund';                // cancel / refund, Marieke decides (5%)
    case CourseRequest = 'course_request';              // course request or idea (5%)
    case Other = 'other';                               // the rest (10%)

    public function getLabel(): string
    {
        return match ($this) {
            self::Password => 'Password',
            self::AccessAfterPayment => 'Paid, no access',
            self::Invoice => 'Invoice',
            self::Playback => 'Video won\'t play',
            self::FindVideo => 'Which video',
            self::TeamSeats => 'Team seats',
            self::CancelRefund => 'Cancel / refund',
            self::CourseRequest => 'Course request',
            self::Other => 'Other',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::CancelRefund => 'danger',
            self::Invoice => 'warning',
            self::Other => 'gray',
            default => 'info',
        };
    }

    /** Who picks it up: money questions go to finance, refunds to the admin (Marieke decides). */
    public function team(): SupportTeam
    {
        return match ($this) {
            self::Invoice => SupportTeam::Finance,
            self::CancelRefund => SupportTeam::Admin,
            default => SupportTeam::Support,
        };
    }
}
