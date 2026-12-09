<?php

declare(strict_types=1);

/**
 * Pengirim notifikasi event realtime ke server WebSocket eksternal (HTTP POST hook).
 */
class RealtimeNotifier
{
    /**
     * Mengirim event realtime ke endpoint WebSocket notifier.
     * Kegagalan jaringan tidak pernah melempar exception agar transaksi kasir tetap aman.
     */
    public static function notify(string $event, array $data = []): bool
    {
        if (!Config::$WS_NOTIFY_ENABLED) {
            return false;
        }

        $tz = new \DateTimeZone('Asia/Jakarta');
        $timestamp = (new \DateTimeImmutable('now', $tz))->format('c');

        $payload = json_encode([
            'event' => $event,
            'timestamp' => $timestamp,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($payload === false) {
            return false;
        }

        foreach (self::buildCandidateUrls(Config::$WS_NOTIFY_URL) as $targetUrl) {
            if (self::postJson($targetUrl, $payload)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private static function buildCandidateUrls(string $primaryUrl): array
    {
        $urls = [$primaryUrl];
        if (stripos($primaryUrl, '://localhost') !== false) {
            $ipv4Fallback = str_ireplace('://localhost', '://127.0.0.1', $primaryUrl);
            if ($ipv4Fallback !== $primaryUrl) {
                $urls[] = $ipv4Fallback;
            }
        }

        return $urls;
    }

    private static function postJson(string $url, string $payload): bool
    {
        $timeoutMs = max(800, (int) round(Config::$WS_NOTIFY_TIMEOUT * 1000));

        if (function_exists('curl_init')) {
            try {
                $ch = curl_init($url);
                if ($ch !== false) {
                    curl_setopt_array($ch, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => $payload,
                        CURLOPT_HTTPHEADER => [
                            'Content-Type: application/json',
                            'Accept: application/json',
                        ],
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_CONNECTTIMEOUT_MS => 500,
                        CURLOPT_TIMEOUT_MS => $timeoutMs,
                    ]);
                    $response = curl_exec($ch);
                    $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);

                    if ($response !== false && $statusCode >= 200 && $statusCode < 300) {
                        return true;
                    }
                }
            } catch (\Throwable) {
                // Lanjut ke fallback stream context bila cURL gagal
            }
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $payload,
                'timeout' => max(0.8, Config::$WS_NOTIFY_TIMEOUT),
                'ignore_errors' => true,
            ],
        ]);

        try {
            $result = @file_get_contents($url, false, $context);
            if ($result === false) {
                return false;
            }
            $headers = function_exists('http_get_last_response_headers')
                ? http_get_last_response_headers()
                : null;
            if (is_array($headers) && isset($headers[0])) {
                if (preg_match('/\s(\d{3})\s/', $headers[0], $matches) === 1) {
                    $code = (int) $matches[1];
                    return $code >= 200 && $code < 300;
                }
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
