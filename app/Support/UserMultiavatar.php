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
        self::ensureLoaded();

        if (! class_exists(\Multiavatar::class, false) && ! class_exists('Multiavatar', false)) {
            return self::fallbackSvg($user);
        }

        $multiavatar = new \Multiavatar;

        return (string) $multiavatar(self::seedFor($user), null, null);
    }

    public static function dataUriFor(User $user): string
    {
        $svg = self::svgFor($user);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private static function ensureLoaded(): void
    {
        if (class_exists('Multiavatar', false)) {
            return;
        }

        $path = base_path('vendor/multiavatar/multiavatar-php/Multiavatar.php');
        if (is_file($path)) {
            require_once $path;
        }
    }

    private static function fallbackSvg(User $user): string
    {
        $initials = htmlspecialchars($user->getInitials() ?: 'U', ENT_QUOTES, 'UTF-8');
        $hue = abs(crc32(self::seedFor($user))) % 360;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128">'
            .'<rect width="128" height="128" rx="64" fill="hsl('.$hue.',55%,45%)"/>'
            .'<text x="64" y="72" text-anchor="middle" font-family="Arial,sans-serif" font-size="42" font-weight="700" fill="#fff">'
            .$initials
            .'</text></svg>';
    }
}
