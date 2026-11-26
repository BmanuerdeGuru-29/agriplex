<?php
/**
 * Interface languages: English (en), Shona (sn), Ndebele (nd).
 *
 * t('key', ['name' => ...]) returns the text in the current language, falling
 * back to English, then to the key itself. Strings live in lang/<code>.php.
 *
 * The Shona and Ndebele files are drafts and must be reviewed by native
 * speakers before launch. Pages not yet translated show English.
 */

declare(strict_types=1);

const LANGUAGES = ['en' => 'English', 'sn' => 'chiShona', 'nd' => 'isiNdebele'];

function current_language(): string
{
    $u = current_user();
    $lang = $u['language'] ?? ($_SESSION['lang'] ?? 'en');
    return array_key_exists($lang, LANGUAGES) ? $lang : 'en';
}

function lang_strings(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $file = __DIR__ . '/../lang/' . $lang . '.php';
        $cache[$lang] = is_file($file) ? (array) require $file : [];
    }
    return $cache[$lang];
}

/** Translate for the current user. */
function t(string $key, array $vars = []): string
{
    return t_for(current_language(), $key, $vars);
}

/** Translate for a specific language (e.g. a notification to another user). */
function t_for(string $lang, string $key, array $vars = []): string
{
    $text = lang_strings($lang)[$key] ?? lang_strings('en')[$key] ?? $key;
    foreach ($vars as $k => $v) {
        $text = str_replace('{' . $k . '}', (string) $v, $text);
    }
    return $text;
}
