<?php
declare(strict_types=1);

function kcs_env_file_path(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
}

function kcs_env_file_values(): array
{
    static $values = null;
    if (is_array($values)) {
        return $values;
    }

    $values = [];
    $path = kcs_env_file_path();
    if (!is_readable($path)) {
        return $values;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $values;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if (strncmp($line, "\xEF\xBB\xBF", 3) === 0) {
            $line = substr($line, 3);
        }
        $line = preg_replace('/^\x{FEFF}/u', '', $line) ?? $line;
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }

        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }

        $key = trim(substr($line, 0, $pos));
        if (strncmp($key, "\xEF\xBB\xBF", 3) === 0) {
            $key = substr($key, 3);
        }
        $key = preg_replace('/^\x{FEFF}/u', '', $key) ?? $key;
        if ($key === '' || !preg_match('/^[A-Z0-9_]+$/i', $key)) {
            continue;
        }

        $value = trim(substr($line, $pos + 1));
        $first = $value[0] ?? '';
        $last = $value !== '' ? $value[strlen($value) - 1] : '';
        if (($first === '"' || $first === "'") && $last === $first) {
            $value = substr($value, 1, -1);
        }

        $values[$key] = $value;
    }

    return $values;
}

function kcs_gemini_api_key(): string
{
    $envValues = kcs_env_file_values();
    $sources = [
        $envValues['GEMINI_API_KEY'] ?? '',
        $envValues['GOOGLE_API_KEY'] ?? '',
        $envValues['GOOGLE_AI_API_KEY'] ?? '',
        $envValues['KCS_GEMINI_API_KEY'] ?? '',
        getenv('GEMINI_API_KEY') ?: '',
        getenv('GOOGLE_API_KEY') ?: '',
        getenv('GOOGLE_AI_API_KEY') ?: '',
        getenv('KCS_GEMINI_API_KEY') ?: '',
        $_SERVER['GEMINI_API_KEY'] ?? '',
        $_SERVER['GOOGLE_API_KEY'] ?? '',
        $_SERVER['GOOGLE_AI_API_KEY'] ?? '',
        $_SERVER['KCS_GEMINI_API_KEY'] ?? '',
        $_ENV['GEMINI_API_KEY'] ?? '',
        $_ENV['GOOGLE_API_KEY'] ?? '',
        $_ENV['GOOGLE_AI_API_KEY'] ?? '',
        $_ENV['KCS_GEMINI_API_KEY'] ?? '',
    ];

    foreach ($sources as $value) {
        $value = trim((string)$value);
        if ($value !== '') {
            return $value;
        }
    }

    return '';
}

function kcs_gemini_has_api_key(): bool
{
    return kcs_gemini_api_key() !== '';
}

function kcs_gemini_error_reason(string|false $response, int $httpCode, string $curlError = ''): string
{
    if ($curlError !== '') {
        return 'curl_error';
    }

    $reason = 'gemini_http_' . $httpCode;
    $decoded = json_decode((string)$response, true);
    if (!is_array($decoded)) {
        return $reason;
    }

    foreach (($decoded['error']['details'] ?? []) as $detail) {
        if (is_array($detail) && isset($detail['reason']) && is_string($detail['reason'])) {
            return $reason . '_' . strtolower($detail['reason']);
        }
    }

    if (isset($decoded['error']['status']) && is_string($decoded['error']['status'])) {
        return $reason . '_' . strtolower($decoded['error']['status']);
    }

    return $reason;
}
