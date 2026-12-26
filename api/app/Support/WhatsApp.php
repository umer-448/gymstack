<?php

namespace App\Support;

class WhatsApp
{
    public const FEE = 'Hi {name}, your fee of Rs {amount} is due on {due}. Pay here: {link}';

    public const WELCOME = 'Welcome to {gym}, {name}. Your membership number is {membership_no}.';

    public static function fill(string $template, array $vars): string
    {
        $replace = [];
        foreach ($vars as $key => $value) {
            $replace['{'.$key.'}'] = (string) $value;
        }

        return strtr($template, $replace);
    }

    public static function link(?string $phone, string $text): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '92'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }
}
