<?php

declare(strict_types=1);

/**
 * Base Service abstrak untuk modul Manager.
 * Menyediakan helper validasi input wajib, normalisasi tanggal/boolean, format respons,
 * serta integrasi opsional ke RealtimeNotifier.
 */
abstract class BaseManagerService
{
    private ?\Closure $notifier = null;

    public function __construct(?callable $notifier = null)
    {
        if ($notifier !== null) {
            $this->notifier = \Closure::fromCallable($notifier);
        }
    }

    /**
     * Mengirim event realtime ke WebSocket notifier (atau closure injeksi saat testing).
     */
    protected function notifyRealtime(string $event, array $data = []): bool
    {
        if ($this->notifier !== null) {
            return (bool) ($this->notifier)($event, $data);
        }

        return RealtimeNotifier::notify($event, $data);
    }

    /**
     * Mengambil string wajib dari salah satu key payload dan memastikannya tidak kosong.
     *
     * @param array<int, string> $keys
     */
    protected function requireNonEmptyString(array $payload, array $keys, string $errorMessage): string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload)) {
                $value = trim((string) $payload[$key]);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        throw new \InvalidArgumentException($errorMessage, 400);
    }

    /**
     * Mengambil angka float wajib dari salah satu key payload dan memastikannya > 0.
     *
     * @param array<int, string> $keys
     */
    protected function requirePositiveFloat(array $payload, array $keys, string $errorMessage): float
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload)) {
                $value = (float) $payload[$key];
                if ($value > 0) {
                    return $value;
                }
            }
        }

        throw new \InvalidArgumentException($errorMessage, 400);
    }

    /**
     * Mengonversi flag boolean dari payload menjadi integer 1 atau 0.
     *
     * @param array<int, string> $keys
     */
    protected function parseBooleanFlag(array $payload, array $keys, bool $default = true): int
    {
        $raw = $default;
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload)) {
                $raw = $payload[$key];
                break;
            }
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }

    /**
     * Menormalisasi string tanggal atau mengembalikan nilai default bila kosong.
     */
    protected function normalizeDateOrDefault(?string $date, string $default): string
    {
        if ($date !== null && trim($date) !== '') {
            return trim($date);
        }

        return $default;
    }

    /**
     * Memastikan data hasil query ditemukan, atau melempar RuntimeException 404.
     */
    protected function ensureFound(?array $record, string $notFoundMessage): array
    {
        if ($record === null) {
            throw new \RuntimeException($notFoundMessage, 404);
        }

        return $record;
    }

    /**
     * Menyusun format respons standar internal service.
     */
    protected function formatServiceResponse(mixed $data, string $message = 'Berhasil', array $meta = []): array
    {
        return array_merge([
            'data' => $data,
            'message' => $message,
        ], $meta);
    }
}
