<?php

declare(strict_types=1);

function getGeminiApiKey(): string
{
    $environmentKey = getenv('GEMINI_API_KEY');
    if ($environmentKey !== false && trim($environmentKey) !== '') {
        return trim($environmentKey);
    }

    $keyFile = dirname(__DIR__) . '/config/gemini.key';
    if (is_readable($keyFile)) {
        $key = trim((string) file_get_contents($keyFile));
        if ($key !== '') {
            return $key;
        }
    }

    return '';
}
