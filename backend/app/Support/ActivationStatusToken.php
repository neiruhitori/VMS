<?php

namespace App\Support;

use App\Models\User;

class ActivationStatusToken
{
    public static function for(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getKey(), (string) config('app.key'));
    }
}
