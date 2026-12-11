<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappTemplate extends Model
{
    use SoftDeletes, \App\Traits\SanitizesUtf8;

    protected $fillable = [
        'name',
        'display_name',
        'category',
        'language',
        'status',
        'meta_template_id',
        'quality_score',
        'header',
        'body',
        'body_examples',
        'footer',
        'buttons',
        'rejection_reason',
        'created_by',
        'submitted_by',
        'submitted_at',
        'approved_at',
        'rejected_at',
        'last_synced_at',
    ];

    protected $casts = [
        'header'        => 'array',
        'body_examples' => 'array',
        'buttons'       => 'array',
        'submitted_at'  => 'datetime',
        'approved_at'   => 'datetime',
        'rejected_at'   => 'datetime',
        'last_synced_at'=> 'datetime',
    ];

    // ─── Status constants ──────────────────────────────────────────
    const STATUS_DRAFT     = 'DRAFT';
    const STATUS_PENDING   = 'PENDING';    // submitted, waiting
    const STATUS_APPROVED  = 'APPROVED';
    const STATUS_REJECTED  = 'REJECTED';
    const STATUS_PAUSED    = 'PAUSED';
    const STATUS_DISABLED  = 'DISABLED';

    // ─── Relationships ─────────────────────────────────────────────
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(WhatsappTemplateUsage::class, 'template_id');
    }

    // ─── Scopes ────────────────────────────────────────────────────
    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeDraft($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    // ─── Helpers ───────────────────────────────────────────────────
    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isEditable(): bool
    {
        return true;
    }

    public function canBeSubmitted(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REJECTED]);
    }

    /**
     * Return the body text with sample variable values substituted.
     */
    public function getPreviewBody(array $sampleValues = []): string
    {
        $text = $this->body;
        $examples = $sampleValues ?: ($this->body_examples ?? []);

        foreach ($examples as $index => $value) {
            $num  = $index + 1;
            $text = str_replace('{{' . $num . '}}', '<strong>' . htmlspecialchars($value ?: "{{$num}}") . '</strong>', $text);
        }

        $text = str_ireplace(['{name}', '{{name}}'], '<strong>[Contact Name]</strong>', $text);
        $text = str_ireplace(['{phone}', '{{phone}}'], '<strong>[Phone Number]</strong>', $text);

        return $text;
    }

    /**
     * Render only the body text with variables substituted (no header, footer, or buttons).
     */
    public function renderBodyOnly(array $vars = [], ?Contact $contact = null): string
    {
        $text = $this->body;

        // Named variable replacements
        $replacements = [
            '{name}'   => $contact?->name ?: ($vars['name'] ?? $vars[0] ?? 'there'),
            '{{name}}' => $contact?->name ?: ($vars['name'] ?? $vars[0] ?? 'there'),
            '{phone}'  => $contact?->phone ?: ($vars['phone'] ?? ''),
            '{{phone}}'=> $contact?->phone ?: ($vars['phone'] ?? ''),
        ];

        foreach ($replacements as $key => $val) {
            $text = str_ireplace($key, (string)$val, $text);
        }

        // Positional {{1}}, {{2}}, etc.
        foreach ($vars as $index => $value) {
            $num = is_numeric($index) ? ($index + 1) : $index;
            $val = !empty($value) ? $value : ($contact?->name && $num == 1 ? $contact->name : '');
            $text = str_replace('{{' . $num . '}}', (string)$val, $text);
        }

        // If {{1}} remains and contact has name, replace with contact name
        if ($contact?->name) {
            $text = str_replace('{{1}}', $contact->name, $text);
        }

        return trim($text);
    }

    /**
     * Render the complete WhatsApp text representation with all variables replaced.
     * Simple design with only title and body.
     */
    public function renderText(array $vars = [], ?Contact $contact = null): string
    {
        $text = $this->renderBodyOnly($vars, $contact);

        // Include Header text if present
        $fullText = '';
        if (!empty($this->header) && ($this->header['type'] ?? '') === 'text' && !empty($this->header['text'])) {
            $fullText .= '*' . trim($this->header['text']) . "*\n\n";
        }

        $fullText .= $text;

        return trim($fullText);
    }

    /**
     * Count variables ({{1}}, {{2}}, ...) in body.
     */
    public function getVariableCount(): int
    {
        preg_match_all('/\{\{(\d+)\}\}/', $this->body, $matches);
        return count(array_unique($matches[1] ?? []));
    }

    /**
     * Build the components array Meta API expects.
     */
    public function toMetaComponents(): array
    {
        $components = [];

        // Header
        if (!empty($this->header)) {
            $h = $this->header;
            $component = ['type' => 'HEADER', 'format' => strtoupper($h['type'] ?? 'TEXT')];

            if (($h['type'] ?? '') === 'text') {
                $component['text'] = $h['text'] ?? '';
                if (!empty($h['example'])) {
                    $component['example'] = ['header_text' => [$h['example']]];
                }
            } elseif (in_array($h['type'] ?? '', ['image', 'video', 'document'])) {
                if (!empty($h['example_url'])) {
                    $component['example'] = ['header_handle' => [$h['example_url']]];
                }
            }

            $components[] = $component;
        }

        // Body
        $bodyComponent = ['type' => 'BODY', 'text' => $this->body];
        if (!empty($this->body_examples)) {
            $bodyComponent['example'] = [
                'body_text' => [array_values($this->body_examples)],
            ];
        }
        $components[] = $bodyComponent;

        // Footer
        if (!empty($this->footer)) {
            $components[] = ['type' => 'FOOTER', 'text' => $this->footer];
        }

        // Buttons
        if (!empty($this->buttons)) {
            $buttons = [];
            foreach ($this->buttons as $btn) {
                $type = strtoupper($btn['type'] ?? '');

                if ($type === 'QUICK_REPLY') {
                    $buttons[] = ['type' => 'QUICK_REPLY', 'text' => $btn['text']];
                } elseif ($type === 'URL') {
                    $b = ['type' => 'URL', 'text' => $btn['text'], 'url' => $btn['url']];
                    if (!empty($btn['example_url'])) {
                        $b['example'] = [$btn['example_url']];
                    }
                    $buttons[] = $b;
                } elseif ($type === 'PHONE_NUMBER') {
                    $buttons[] = ['type' => 'PHONE_NUMBER', 'text' => $btn['text'], 'phone_number' => $btn['phone_number']];
                }
            }

            if ($buttons) {
                $components[] = ['type' => 'BUTTONS', 'buttons' => $buttons];
            }
        }

        return $components;
    }

    /**
     * Status badge color for UI.
     */
    public function getStatusBadgeClass(): string
    {
        return match($this->status) {
            self::STATUS_APPROVED  => 'bg-green-100 text-green-800',
            self::STATUS_REJECTED  => 'bg-red-100 text-red-800',
            self::STATUS_PENDING   => 'bg-yellow-100 text-yellow-800',
            self::STATUS_PAUSED    => 'bg-orange-100 text-orange-800',
            self::STATUS_DISABLED  => 'bg-gray-100 text-gray-800',
            default                => 'bg-blue-100 text-blue-800', // DRAFT
        };
    }

    /**
     * Quality badge color.
     */
    public function getQualityBadgeClass(): string
    {
        return match($this->quality_score) {
            'GREEN'  => 'text-green-600',
            'YELLOW' => 'text-yellow-600',
            'RED'    => 'text-red-600',
            default  => 'text-gray-400',
        };
    }

    // ─── UTF-8 sanitization ────────────────────────────────────────

    /**
     * Strip / replace invalid UTF-8 bytes so json_encode never throws.
     * Uses mb_convert_encoding with UTF-8→UTF-8 which drops invalid sequences.
     */
    public static function sanitizeUtf8(string $value): string
    {
        return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    /**
     * Sanitize every string element of a flat or nested array.
     */
    public static function sanitizeUtf8Array(array $values): array
    {
        array_walk_recursive($values, function (&$v) {
            if (is_string($v)) {
                $v = self::sanitizeUtf8($v);
            }
        });
        return $values;
    }

}
