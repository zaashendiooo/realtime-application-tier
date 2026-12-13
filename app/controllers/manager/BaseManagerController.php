<?php

declare(strict_types=1);

/**
 * Base Controller abstrak untuk modul Manager.
 * Menstandarkan penanganan exception (400, 404, 409, 500), parsing parameter query,
 * validasi ID, dan pembacaan payload JSON.
 */
abstract class BaseManagerController extends Controller
{
    /**
     * Menjalankan aksi controller dengan penanganan exception terpusat.
     */
    protected function handleAction(callable $action): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException $e) {
            $code = (int) $e->getCode();
            $statusCode = ($code >= 400 && $code <= 499) ? $code : 400;
            $this->error($e->getMessage(), $statusCode);
        } catch (\RuntimeException $e) {
            $code = (int) $e->getCode();
            $statusCode = ($code >= 400 && $code <= 599) ? $code : 500;
            $this->error($e->getMessage(), $statusCode);
        } catch (\PDOException $e) {
            $message = Config::$DEBUG_MODE
                ? 'Kesalahan database: ' . $e->getMessage()
                : 'Terjadi kesalahan pada server database.';
            $this->error($message, 500);
        } catch (\Throwable $e) {
            $message = $e->getMessage() !== '' ? $e->getMessage() : 'Terjadi kesalahan internal server.';
            $this->error($message, 500);
        }
    }

    /**
     * Mengambil parameter query string ($_GET) dengan nilai default opsional.
     */
    protected function getQueryParam(string $key, ?string $default = null): ?string
    {
        return isset($_GET[$key]) ? (string) $_GET[$key] : $default;
    }

    /**
     * Memvalidasi parameter ID dari URL sebagai integer positif (> 0).
     */
    protected function parsePositiveId(int|string $rawId, string $errorMessage = 'ID tidak valid.'): int
    {
        $idString = (string) $rawId;
        if (!ctype_digit($idString) || (int) $idString <= 0) {
            throw new \InvalidArgumentException($errorMessage, 400);
        }

        return (int) $idString;
    }

    /**
     * Membaca dan memvalidasi body JSON request.
     */
    protected function getValidatedJsonBody(): array
    {
        return $this->getJsonInput();
    }
}
