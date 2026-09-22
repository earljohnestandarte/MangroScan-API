<?php

namespace App\Http\Requests\Concerns;

trait SanitizesRichTextInput
{
    /**
     * Sanitize rich-text or markdown string to eliminate script injection,
     * dangerous event handlers, and unsafe iframe/object/embed tags,
     * while safely preserving standard markdown formatting and benign HTML.
     */
    protected function sanitizeRichText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        // 1. Remove dangerous script, iframe, object, embed, applet, style, link, meta blocks
        $cleaned = preg_replace('/<\s*(?:script|iframe|object|embed|applet|style|meta|link)\b[^>]*>.*?<\s*\/\s*(?:script|iframe|object|embed|applet|style)\s*>/is', '', $trimmed) ?? $trimmed;
        $cleaned = preg_replace('/<\s*(?:script|iframe|object|embed|applet|style|meta|link)\b[^>]*\/?>/is', '', $cleaned) ?? $cleaned;

        // 2. Remove inline event handlers (e.g. onload=, onclick=, onerror=)
        $cleaned = preg_replace('/\s*on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/is', '', $cleaned) ?? $cleaned;

        // 3. Remove javascript:, vbscript:, or data: script URIs
        $cleaned = preg_replace('/(?:\bhref|\bsrc)\s*=\s*(?:"\s*(?:javascript|vbscript|data:[^;]*;base64)\s*:[^"]*"|\'\s*(?:javascript|vbscript|data:[^;]*;base64)\s*:[^\']*\'|javascript:[^\s>]+)/is', '', $cleaned) ?? $cleaned;

        return trim($cleaned);
    }
}
