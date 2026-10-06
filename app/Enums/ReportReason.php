<?php

namespace App\Enums;

/** Why a user reported something. Mirrors the content_reports_reason_check constraint. */
enum ReportReason: string
{
    case Spam = 'spam';
    case Harassment = 'harassment';
    case Fraud = 'fraud';
    case Illegal = 'illegal';
    case Inappropriate = 'inappropriate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Spam => 'Spam or unwanted promotion',
            self::Harassment => 'Harassment or abuse',
            self::Fraud => 'Fraud or a scam',
            self::Illegal => 'Illegal timber or illegal content',
            self::Inappropriate => 'Inappropriate or offensive content',
            self::Other => 'Something else',
        };
    }
}
