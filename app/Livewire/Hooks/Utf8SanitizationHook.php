<?php

namespace App\Livewire\Hooks;

use Livewire\ComponentHook;

/**
 * Global Livewire 3 component hook that sanitizes all string data before
 * Livewire serializes the component snapshot to JSON.
 *
 * WhatsApp messages and contact names can contain invalid UTF-8 byte sequences
 * which cause json_encode() to throw "Malformed UTF-8 characters".
 * This hook intercepts the dehydration lifecycle and cleans all strings.
 */
class Utf8SanitizationHook extends ComponentHook
{
    public function dehydrate($context): void
    {
        // Sanitize all public properties on the component
        foreach (get_object_vars($this->component) as $key => $value) {
            if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
                $this->component->$key = self::cleanString($value);
            } elseif (is_array($value)) {
                $cleaned = self::cleanArray($value);
                if ($cleaned !== $value) {
                    $this->component->$key = $cleaned;
                }
            }
        }
    }

    private static function cleanString(string $value): string
    {
        return \App\Models\WhatsappTemplate::sanitizeUtf8($value);
    }

    private static function cleanArray(array $arr): array
    {
        array_walk_recursive($arr, function (&$v) {
            if (is_string($v) && ! mb_check_encoding($v, 'UTF-8')) {
                $v = self::cleanString($v);
            }
        });
        return $arr;
    }
}
