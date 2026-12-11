<?php

namespace App\Helpers;

class WhatsAppFormatter
{
    /**
     * Convert WhatsApp markdown syntax into safe HTML.
     * Order matters: escape first, then apply markdown, so user-typed
     * <script> etc. never gets interpreted as real HTML.
     */
    public static function toHtml(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        // 1. Escape first — critical for XSS safety
        $escaped = e($text);

        // 2a. Protect and autolink Email Addresses before URLs & markdown
        $emailTokens = [];
        $emailIndex = 0;
        $emailPattern = '/(?<![a-zA-Z0-9._%+-])[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,63}\b/i';

        $escaped = preg_replace_callback(
            $emailPattern,
            function ($matches) use (&$emailTokens, &$emailIndex) {
                $rawEmail = $matches[0];
                $email = $rawEmail;
                $trailing = '';

                // Strip trailing punctuation common in written text
                while ($email !== '' && preg_match('/[.,;:!?"\']$/', $email)) {
                    $trailing = substr($email, -1) . $trailing;
                    $email = substr($email, 0, -1);
                }

                // Strip trailing closing bracket/parenthesis if unbalanced
                if (str_ends_with($email, ')') && substr_count($email, '(') < substr_count($email, ')')) {
                    $trailing = ')' . $trailing;
                    $email = substr($email, 0, -1);
                }
                if (str_ends_with($email, ']') && substr_count($email, '[') < substr_count($email, ']')) {
                    $trailing = ']' . $trailing;
                    $email = substr($email, 0, -1);
                }

                if ($email === '') {
                    return $rawEmail;
                }

                $escapedEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
                $placeholder = '@@@WAMAIL' . ($emailIndex++) . '@@@';
                $emailTokens[$placeholder] = '<a href="mailto:' . $escapedEmail . '" data-email="' . $escapedEmail . '" class="wa-email-link text-[#027eb5] hover:text-[#015f8a] hover:underline underline break-all font-medium transition-colors cursor-pointer" style="word-break: break-all; overflow-wrap: anywhere;" onclick="event.stopPropagation(); if(window.handleWaEmailClick){return window.handleWaEmailClick(event, \'' . addslashes($escapedEmail) . '\');}" title="Send email to ' . $escapedEmail . '">' . $escapedEmail . '</a>' . $trailing;

                return $placeholder;
            },
            $escaped
        );

        // 2b. Protect and autolink URLs before markdown parsing so underscores/asterisks in URLs are not converted
        $urlTokens = [];
        $tokenIndex = 0;

        $commonTlds = 'com|org|net|in|co|io|app|dev|ai|me|xyz|online|shop|tech|store|info|biz|co\\.in|org\\.in|ac\\.in|gov\\.in|net\\.in';
        $pattern = '~(?<![\\w@])(?:https?://[^\\s<]+|www\\.[^\\s<]+|[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\\.(?:' . $commonTlds . ')(?:/[^\\s<]*)?)~i';

        $escaped = preg_replace_callback(
            $pattern,
            function ($matches) use (&$urlTokens, &$tokenIndex) {
                $rawUrl = $matches[0];
                $url = $rawUrl;
                $trailing = '';

                // Strip trailing punctuation common in written text
                while ($url !== '' && preg_match('/[.,;:!?"\']$/', $url)) {
                    $trailing = substr($url, -1) . $trailing;
                    $url = substr($url, 0, -1);
                }

                // Strip trailing closing bracket/parenthesis if unbalanced
                if (str_ends_with($url, ')') && substr_count($url, '(') < substr_count($url, ')')) {
                    $trailing = ')' . $trailing;
                    $url = substr($url, 0, -1);
                }
                if (str_ends_with($url, ']') && substr_count($url, '[') < substr_count($url, ']')) {
                    $trailing = ']' . $trailing;
                    $url = substr($url, 0, -1);
                }

                if ($url === '') {
                    return $rawUrl;
                }

                $href = $url;
                if (!preg_match('~^https?://~i', $href)) {
                    $href = 'https://' . $href;
                }

                // Placeholder without markdown triggers (*, _, ~, `)
                $placeholder = '@@@WALINK' . ($tokenIndex++) . '@@@';
                $urlTokens[$placeholder] = '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" class="wa-external-link text-[#027eb5] hover:text-[#015f8a] hover:underline underline break-all font-medium transition-colors cursor-pointer" style="word-break: break-all; overflow-wrap: anywhere;" onclick="event.stopPropagation();" title="Open link in new tab">' . $url . '</a>' . $trailing;

                return $placeholder;
            },
            $escaped
        );

        // 3. Bold: *text*
        $escaped = preg_replace('/(?<!\*)\*(?!\s)([^\*\n]+?)(?<!\s)\*(?!\*)/', '<strong>$1</strong>', $escaped);

        // 4. Italic: _text_
        $escaped = preg_replace('/(?<!_)_(?!\s)([^_\n]+?)(?<!\s)_(?!_)/', '<em>$1</em>', $escaped);

        // 5. Strikethrough: ~text~
        $escaped = preg_replace('/(?<!~)~(?!\s)([^~\n]+?)(?<!\s)~(?!~)/', '<del>$1</del>', $escaped);

        // 6. Monospace: ```text```
        $escaped = preg_replace('/```([^`\n]+?)```/', '<code>$1</code>', $escaped);

        // 7. Restore autolinked URL and Email tokens
        if (!empty($urlTokens)) {
            $escaped = strtr($escaped, $urlTokens);
        }
        if (!empty($emailTokens)) {
            $escaped = strtr($escaped, $emailTokens);
        }

        // 8. Preserve line breaks
        $escaped = nl2br($escaped);

        return $escaped;
    }
    /**
     * Single-line variant for the sidebar conversation-list preview —
     * skips nl2br() so the container's CSS `truncate` ellipsis still works.
     */
    public static function toInlineHtml(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        // Collapse newlines to spaces first — single-line context.
        $text = preg_replace('/\s*\n\s*/', ' ', trim($text));
        $escaped = e($text);

        $escaped = preg_replace('/(?<!\*)\*(?!\s)([^\*\n]+?)(?<!\s)\*(?!\*)/', '<strong>$1</strong>', $escaped);
        $escaped = preg_replace('/(?<!_)_(?!\s)([^_\n]+?)(?<!\s)_(?!_)/', '<em>$1</em>', $escaped);
        $escaped = preg_replace('/(?<!~)~(?!\s)([^~\n]+?)(?<!\s)~(?!~)/', '<del>$1</del>', $escaped);
        $escaped = preg_replace('/```([^`\n]+?)```/', '<code>$1</code>', $escaped);

        return $escaped;
    }

    /**
     * Strip markers entirely — for plain-text-only contexts like the
     * browser Notification API, which cannot render HTML at all.
     */
    public static function stripMarkers(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $text = preg_replace('/(?<!\*)\*(?!\s)([^\*\n]+?)(?<!\s)\*(?!\*)/', '$1', $text);
        $text = preg_replace('/(?<!_)_(?!\s)([^_\n]+?)(?<!\s)_(?!_)/', '$1', $text);
        $text = preg_replace('/(?<!~)~(?!\s)([^~\n]+?)(?<!\s)~(?!~)/', '$1', $text);
        $text = preg_replace('/```([^`\n]+?)```/', '$1', $text);

        return $text;
    }
}