<?php

namespace App\Traits;

trait SanitizesUtf8
{
    /**
     * Boot the SanitizesUtf8 trait.
     * Automatically registers the retrieved hook to sanitize database loads.
     */
    public static function bootSanitizesUtf8(): void
    {
        static::retrieved(function ($model) {
            $attributes = $model->getAttributes();
            $changed = false;
            $class = get_class($model);
            foreach ($attributes as $key => $value) {
                if ($value !== null && is_string($value)) {
                    if (!mb_check_encoding($value, 'UTF-8')) {
                        \Illuminate\Support\Facades\Log::warning("Sanitizing invalid UTF-8 on retrieved model {$class} [ID: {$model->id}] field '{$key}'");
                        $attributes[$key] = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                $model->setRawAttributes($attributes);
            }
        });
    }

    /**
     * Override setAttribute to sanitize values before Laravel casts or stores them.
     */
    public function setAttribute($key, $value)
    {
        $value = $this->sanitizeUtf8ValueRecursive($value);
        return parent::setAttribute($key, $value);
    }

    /**
     * Override getAttribute to sanitize values when accessed from the model.
     */
    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);
        return $this->sanitizeUtf8ValueRecursive($value);
    }

    /**
     * Recursively sanitize strings/arrays to ensure valid UTF-8.
     */
    protected function sanitizeUtf8ValueRecursive($value)
    {
        if (is_string($value)) {
            return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }
        if (is_array($value)) {
            $cleaned = [];
            foreach ($value as $k => $v) {
                $cleaned[$k] = $this->sanitizeUtf8ValueRecursive($v);
            }
            return $cleaned;
        }
        return $value;
    }
}
