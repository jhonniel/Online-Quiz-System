<?php

namespace App\Support;

use App\Models\User;

/**
 * Default Multiavatar for users without a custom profile picture.
 */
final class UserMultiavatar
{
    public static function seedFor(User $user): string
    {
        $parts = array_filter([
            $user->qr_code_id ?: null,
            $user->email ?: null,
            'user-'.$user->id,
        ]);

        return implode('|', $parts);
    }

    public static function svgFor(User $user): string
    {
        $multiavatar = new \Multiavatar;

        return (string) $multiavatar(self::seedFor($user), null, null);
    }

    public static function dataUriFor(User $user): string
    {
        $svg = self::svgFor($user);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
