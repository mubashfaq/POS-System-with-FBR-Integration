<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SanitizeInput
{
    protected array $except = [
        'password',
        'password_confirmation',
        'current_password',
        '_token',
    ];

    protected array $allowHtml = [
        // Products / categories / brands
        'description',        // categories, brands, products
        'hs_description',     // products (HS code description)

        // Website settings
        'meta_description',   // website-settings/general:120
        'meta_keywords',      // website-settings/general:125
        'custom_css',         // website-settings/general:405  ⚠️ high risk, sanitize separately
        'close_msg',          // website-settings/general:516
        'note_msg',           // website-settings/general:579

        // Email
        'mail_body',          // mail/support-mail:191  ⚠️ rendered with {!! !!} — sanitize with Purifier

        // Misc
        'contact_address',    // website-settings/general:156
        'working_hour',       // website-settings/general:182
    ];

    public function handle(Request $request, Closure $next)
    {

        if ($request->isMethod('GET')) {
            return $next($request);
        }
        $errors = [];
        $clean = $this->clean($request->all(), '', $errors);

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        $request->merge($clean);

        if ($request->isJson()) {
            $request->json()->replace($clean);
        } else {
            $request->request->replace($clean);
        }

        return $next($request);
    }

    protected function clean(array $data, string $prefix, array &$errors): array
    {
        foreach ($data as $key => $value) {
            $path = $prefix === '' ? $key : "{$prefix}.{$key}";

            if (in_array($key, $this->except, true) || $this->isHtmlField($path)) {
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->clean($value, $path, $errors);
                continue;
            }

            if (!is_string($value)) {
                continue;
            }

            $bad = preg_match('/<\?.*?\?>/s', $value)
                || preg_match('/<%.*?%>/s', $value)
                || preg_match('/<script\b[^>]*>.*?<\/script>/is', $value)
                || preg_match('/<[a-z\/!][^>]*>/i', $value);

            if ($bad) {
                $errors[$path][] = "The {$this->humanize($path)} field contains invalid characters. HTML and PHP tags are not allowed.";
            }
        }

        return $data;
    }

    protected function isHtmlField(string $path): bool
    {
        foreach ($this->allowHtml as $field) {
            if (
                $path === $field
                || str_starts_with($path, $field . '.')
                || str_starts_with($path, $field . '[')
            ) {
                return true;
            }
        }
        return false;
    }

    protected function humanize(string $path): string
    {
        return str_replace(['.', '_'], [' ', ' '], $path);
    }
}