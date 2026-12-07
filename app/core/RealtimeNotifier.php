<?php

declare(strict_types=1);

/**
 * Pengirim notifikasi event realtime ke server WebSocket eksternal (HTTP POST hook).
 * Nonaktif secara default selama Config::$WS_NOTIFY_ENABLED bernilai false.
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

        $payload = json_encode([
            'event' => $event,
            'timestamp' => date('c'),
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($payload === false) {
            return false;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $payload,
                'timeout' => Config::$WS_NOTIFY_TIMEOUT,
                'ignore_errors' => true,
            ],
        ]);

        try {
            $result = @file_get_contents(Config::$WS_NOTIFY_URL, false, $context);
            return $result !== false;
        } catch (\Throwable) {
            return false;
        }
    }
}
