<?php

namespace App\Support;

class ConsoleColorNormalizer
{
    public static function prepareForValidation(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $normalized = [];
        foreach (['joycon_left', 'joycon_right', 'pro_controller', 'controller'] as $key) {
            $entry = $value[$key] ?? null;

            if (is_string($entry)) {
                $normalized[$key] = ['main' => $entry];
                continue;
            }

            if (!is_array($entry)) {
                continue;
            }

            $candidate = [];
            foreach (['main', 'sub'] as $channel) {
                if (isset($entry[$channel]) || array_key_exists($channel, $entry)) {
                    $candidate[$channel] = $entry[$channel];
                }
            }

            if ($candidate !== []) {
                $normalized[$key] = $candidate;
            }
        }

        return $normalized !== [] ? $normalized : null;
    }

    public static function normalizeMap(?array $colors): ?array
    {
        if (!is_array($colors)) {
            return null;
        }

        $normalized = [];

        foreach (['joycon_left', 'joycon_right', 'pro_controller', 'controller'] as $key) {
            $entry = $colors[$key] ?? null;
            if (!is_array($entry)) {
                continue;
            }

            $sanitized = [];
            foreach (['main', 'sub'] as $channel) {
                $color = self::normalizeValue($entry[$channel] ?? null);
                if ($color !== null) {
                    $sanitized[$channel] = $color;
                }
            }

            if ($sanitized !== []) {
                $normalized[$key] = $sanitized;
            }
        }

        return $normalized !== [] ? $normalized : null;
    }

    public static function normalizeValue(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^#?([0-9a-f]{8})$/i', $value, $matches)) {
            return '#' . strtoupper(substr($matches[1], 0, 6));
        }

        if (preg_match('/^#?([0-9a-f]{6})$/i', $value, $matches)) {
            return '#' . strtoupper($matches[1]);
        }

        if (preg_match('/^#?([0-9a-f]{3})$/i', $value, $matches)) {
            $hex = strtoupper($matches[1]);
            return '#' . $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*[01](?:\.\d+)?)?\s*\)$/i', $value, $matches)) {
            return sprintf(
                '#%02X%02X%02X',
                max(0, min(255, (int) $matches[1])),
                max(0, min(255, (int) $matches[2])),
                max(0, min(255, (int) $matches[3]))
            );
        }

        if (preg_match('/#?([0-9a-f]{8}|[0-9a-f]{6})/i', $value, $matches)) {
            $hex = strtoupper($matches[1]);
            return '#' . substr($hex, 0, 6);
        }

        return $value;
    }
}
