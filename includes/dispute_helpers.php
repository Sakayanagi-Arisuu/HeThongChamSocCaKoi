<?php
if (!function_exists('dispute_evidence_type')) {
    function dispute_evidence_type(string $url, ?string $mime = null): string
    {
        $mime = strtolower((string)$mime);
        if ($mime !== '') {
            if (strncmp($mime, 'video/', 6) === 0) return 'video';
            if (strncmp($mime, 'image/', 6) === 0) return 'image';
        }

        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'avi'], true) ? 'video' : 'image';
    }
}

if (!function_exists('format_dispute_file_size')) {
    function format_dispute_file_size(int $bytes): string
    {
        if ($bytes <= 0) return '';
        $units = ['B', 'KB', 'MB', 'GB'];
        $size = (float)$bytes;
        $unitIndex = 0;
        while ($size >= 1024 && $unitIndex < count($units) - 1) {
            $size /= 1024;
            $unitIndex++;
        }
        return rtrim(rtrim(number_format($size, 1, '.', ''), '0'), '.') . ' ' . $units[$unitIndex];
    }
}

if (!function_exists('normalize_dispute_evidence')) {
    function normalize_dispute_evidence(?string $raw): array
    {
        $raw = trim((string)$raw);
        if ($raw === '') return [];

        $decoded = json_decode($raw, true);
        $entries = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [$raw];
        $items = [];

        foreach ($entries as $entry) {
            if (is_string($entry)) {
                $url = trim($entry);
                $name = basename(parse_url($url, PHP_URL_PATH) ?: $url);
                $type = dispute_evidence_type($url);
                $size = 0;
            } elseif (is_array($entry)) {
                $url = trim((string)($entry['url'] ?? $entry['path'] ?? $entry['ImageURL'] ?? ''));
                if ($url === '') continue;
                $name = trim((string)($entry['name'] ?? $entry['original_name'] ?? ''));
                if ($name === '') {
                    $name = basename(parse_url($url, PHP_URL_PATH) ?: $url);
                }
                $type = (string)($entry['type'] ?? '');
                if (!in_array($type, ['image', 'video'], true)) {
                    $type = dispute_evidence_type($url, $entry['mime'] ?? null);
                }
                $size = (int)($entry['size'] ?? 0);
            } else {
                continue;
            }

            $items[] = [
                'url' => $url,
                'name' => $name,
                'type' => $type,
                'size' => $size,
            ];
        }

        return $items;
    }
}
