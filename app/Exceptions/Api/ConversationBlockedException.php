<?php

namespace App\Exceptions\Api;

/**
 * A messaging or chat-commerce write between two users where either has
 * blocked the other. The message is deliberately neutral and identical in both
 * directions so it never reveals who blocked whom.
 */
class ConversationBlockedException extends ApiException
{
    public const CODE = 'conversation_blocked';

    public function __construct()
    {
        parent::__construct(403, self::CODE, self::neutralMessage());
    }

    public static function neutralMessage(): string
    {
        return 'This conversation is unavailable.';
    }
}
