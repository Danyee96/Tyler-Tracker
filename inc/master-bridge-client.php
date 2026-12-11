<?php
defined('FL') or exit;

function master_bridge_response(string $endpoint, string $query, string $header, string $token): array
{
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is required for the integration.');
    $body = '';
    $request = curl_init($endpoint . '?' . $query);
    curl_setopt_array($request, [
        CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>8, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>str_starts_with($endpoint, 'https:') ? CURLPROTO_HTTPS : CURLPROTO_HTTP,
        CURLOPT_HTTPHEADER=>['Accept: application/json', $header . ': ' . $token],
        CURLOPT_WRITEFUNCTION=>static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 2_000_000) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_HTTP_CODE);
    curl_close($request);
    return [$ok, $status, json_decode($body, true)];
}
