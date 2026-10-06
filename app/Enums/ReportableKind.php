<?php

namespace App\Enums;

use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;

/**
 * What can be reported. The string is stored in content_reports.reportable_type
 * (mirrors the content_reports_type_check constraint) instead of a class name.
 */
enum ReportableKind: string
{
    case Message = 'message';
    case Product = 'product';
    case Company = 'company';
    case User = 'user';
    case Conversation = 'conversation';

    /** @return class-string<\Illuminate\Database\Eloquent\Model> */
    public function modelClass(): string
    {
        return match ($this) {
            self::Message => Message::class,
            self::Product => Product::class,
            self::Company => Company::class,
            self::User => User::class,
            self::Conversation => Conversation::class,
        };
    }
}
