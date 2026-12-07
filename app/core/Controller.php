<?php

declare(strict_types=1);

/**
 * Base Controller untuk standarisasi parsing request JSON dan respons REST JSON.
 */
abstract class Controller
{
    /**
     * Mengirim respons JSON dengan HTTP status code tertentu.
     */
    protected function jsonResponse(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Membaca dan mendekode payload JSON dari request body.
     */
    protected function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');

        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);

            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                throw new \InvalidArgumentException(
                    'Format payload JSON tidak valid: ' . json_last_error_msg(),
                    400
                );
            }

            return $decoded;
        }

        return !empty($_POST) ? $_POST : [];
    }

    /**
     * Mengirim respons sukses terstruktur.
     */
    protected function success(
        mixed $data = null,
        string $message = 'Berhasil',
        int $statusCode = 200,
        array $extra = []
    ): void {
        $response = [
            'success' => true,
            'status' => 'success',
            'message' => $message,
            'data' => $data,
        ];

        if (!empty($extra)) {
            $response = array_merge($response, $extra);
        }

        $this->jsonResponse($response, $statusCode);
    }

    /**
     * Mengirim respons error terstruktur.
     */
    protected function error(
        string $message = 'Terjadi kesalahan',
        int $statusCode = 400,
        mixed $errors = null
    ): void {
        $response = [
            'success' => false,
            'status' => 'error',
            'message' => $message,
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        $this->jsonResponse($response, $statusCode);
    }
}
