<?php

declare(strict_types=1);

/**
 * REST Router utama Application-Tier PHP.
 * Mendukung prefix /api, endpoint /auth/login, CRUD /resource/{id},
 * serta resolusi dinamis untuk kolaborasi modul barista/ dan manager/.
 */
class App extends Controller
{
    /**
     * Peta resource statis ke nama kelas Controller.
     *
     * @var array<string, string>
     */
    private array $resourceMap = [
        'menu' => 'MenuController',
        'menus' => 'MenuController',
        'kategori' => 'KategoriController',
        'metode-pembayaran' => 'MetodePembayaranController',
        'metode_pembayaran' => 'MetodePembayaranController',
        'transaksi' => 'TransaksiController',
        'transactions' => 'TransaksiController',
    ];

    /**
     * Menjalankan routing request HTTP yang masuk.
     */
    public function run(): void
    {
        $method = $this->resolveHttpMethod();
        $segments = $this->resolveSegments();

        if (empty($segments)) {
            if ($method === 'GET') {
                $this->success([
                    'app' => Config::$APP_NAME,
                    'version' => Config::$APP_VERSION,
                    'endpoints' => [
                        'POST /api/auth/login',
                        'GET /api/menu',
                        'GET /api/menu/{id}',
                        'GET /api/kategori',
                        'GET /api/metode-pembayaran',
                        'GET /api/transaksi',
                        'GET /api/transaksi/{id}',
                        'POST /api/transaksi',
                        'PUT /api/transaksi/{id}',
                        'DELETE /api/transaksi/{id}',
                        'GET /api/barista/antrean',
                        'PUT /api/barista/antrean/{id}/status',
                        'GET /api/barista/stok',
                        'PUT /api/barista/stok/{id}',
                    ],
                ], 'ComPOS Application-Tier API siap digunakan.');
                return;
            }

            $this->error('Method tidak diizinkan untuk root endpoint.', 405);
            return;
        }

        // Endpoint khusus Auth: POST /api/auth/login atau POST /auth/login
        if (strtolower($segments[0]) === 'auth') {
            $action = strtolower($segments[1] ?? '');

            if ($action === 'login') {
                if ($method !== 'POST') {
                    $this->error('Method tidak diizinkan. Gunakan POST untuk /auth/login.', 405);
                    return;
                }

                $controller = new AuthController();
                $controller->login();
                return;
            }

            $this->error('Endpoint auth tidak ditemukan.', 404);
            return;
        }

        // Endpoint khusus Modul Barista: /api/barista/antrean & /api/barista/stok
        if (strtolower($segments[0]) === 'barista') {
            $this->dispatchBarista($method, array_slice($segments, 1));
            return;
        }

        // Dukungan prefix role kolaborasi tim (barista/* atau manager/*)
        if (in_array(strtolower($segments[0]), ['barista', 'manager', 'kasir'], true) && isset($segments[1])) {
            array_shift($segments);
        }

        $resource = strtolower($segments[0]);
        $id = $segments[1] ?? null;
        $subAction = $segments[2] ?? null;

        $controllerClass = $this->resolveControllerClass($resource);

        if ($controllerClass === null || !class_exists($controllerClass)) {
            $this->error('Endpoint tidak ditemukan.', 404);
            return;
        }

        $controller = new $controllerClass();
        $this->dispatch($controller, $method, $id, $subAction);
    }

    /**
     * Mengurai HTTP method termasuk dukungan X-HTTP-Method-Override.
     */
    private function resolveHttpMethod(): string
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        if ($method === 'POST') {
            $override = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? ($_POST['_method'] ?? '');
            if (is_string($override) && $override !== '') {
                $candidate = strtoupper(trim($override));
                if (in_array($candidate, ['PUT', 'PATCH', 'DELETE'], true)) {
                    return $candidate;
                }
            }
        }

        return $method;
    }

    /**
     * Memecah URI request menjadi segmen-segmen bersih tanpa prefix direktori proyek atau /api.
     *
     * @return array<int, string>
     */
    private function resolveSegments(): array
    {
        $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($requestUri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';

        if (isset($_GET['url']) && is_string($_GET['url']) && trim($_GET['url']) !== '') {
            $path = '/' . ltrim($_GET['url'], '/');
        } else {
            $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
            $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

            if ($scriptDir !== '' && $scriptDir !== '/' && str_starts_with($path, $scriptDir)) {
                $path = substr($path, strlen($scriptDir));
            }

            if (str_starts_with($path, '/index.php')) {
                $path = substr($path, strlen('/index.php'));
            }
        }

        $parts = explode('/', trim($path, '/'));
        $segments = [];

        foreach ($parts as $part) {
            if ($part !== '') {
                $segments[] = urldecode($part);
            }
        }

        if (!empty($segments) && strtolower($segments[0]) === 'api') {
            array_shift($segments);
        }

        return $segments;
    }

    /**
     * Menentukan nama kelas Controller dari segmen resource URL.
     */
    private function resolveControllerClass(string $resource): ?string
    {
        if (isset($this->resourceMap[$resource])) {
            return $this->resourceMap[$resource];
        }

        $normalized = str_replace(['-', '_'], ' ', $resource);
        $pascal = str_replace(' ', '', ucwords($normalized));
        $candidate = $pascal . 'Controller';

        return class_exists($candidate) ? $candidate : null;
    }

    /**
     * Meneruskan request ke method controller yang sesuai dengan konvensi REST.
     */
    private function dispatch(object $controller, string $method, ?string $id, ?string $subAction): void
    {
        if ($subAction !== null) {
            $actionMethod = $this->toCamelCase($subAction);
            if (method_exists($controller, $actionMethod)) {
                $controller->{$actionMethod}($id);
                return;
            }

            $this->error('Sub-endpoint tidak ditemukan.', 404);
            return;
        }

        switch ($method) {
            case 'GET':
                if ($id === null) {
                    if (method_exists($controller, 'index')) {
                        $controller->index();
                        return;
                    }
                } else {
                    $actionMethod = $this->toCamelCase($id);
                    if (!ctype_digit($id) && method_exists($controller, $actionMethod) && !method_exists($controller, 'show')) {
                        $controller->{$actionMethod}();
                        return;
                    }
                    if (method_exists($controller, 'show')) {
                        $controller->show($id);
                        return;
                    }
                }
                break;

            case 'POST':
                if ($id === null) {
                    if (method_exists($controller, 'store')) {
                        $controller->store();
                        return;
                    }
                } else {
                    $actionMethod = $this->toCamelCase($id);
                    if (method_exists($controller, $actionMethod)) {
                        $controller->{$actionMethod}();
                        return;
                    }
                }
                break;

            case 'PUT':
            case 'PATCH':
                if ($id === null) {
                    $this->error('Parameter ID diperlukan untuk operasi update.', 400);
                    return;
                }
                if (method_exists($controller, 'update')) {
                    $controller->update($id);
                    return;
                }
                break;

            case 'DELETE':
                if ($id === null) {
                    $this->error('Parameter ID diperlukan untuk operasi delete.', 400);
                    return;
                }
                if (method_exists($controller, 'destroy')) {
                    $controller->destroy($id);
                    return;
                }
                break;

            default:
                $this->error("HTTP method {$method} tidak didukung.", 405);
                return;
        }

        $this->error("Method {$method} tidak diizinkan pada endpoint ini.", 405);
    }

    private function dispatchBarista(string $method, array $subSegments): void
    {
        $resource = strtolower($subSegments[0] ?? '');
        $id = $subSegments[1] ?? null;
        $subAction = isset($subSegments[2]) ? strtolower($subSegments[2]) : null;
        $controller = new BaristaController();

        if ($resource === 'antrean') {
            if ($method === 'GET' && $id === null) {
                $controller->antrean();
                return;
            }
            if (in_array($method, ['PUT', 'POST', 'PATCH'], true)
                && $id !== null
                && ($subAction === 'status' || $subAction === null)
            ) {
                $controller->updateStatusPesanan($id);
                return;
            }
            $this->error("Method {$method} tidak diizinkan pada endpoint barista/antrean.", 405);
            return;
        }

        if ($resource === 'stok') {
            if ($method === 'GET' && $id === null) {
                $controller->stok();
                return;
            }
            if (in_array($method, ['PUT', 'POST', 'PATCH'], true) && $id !== null && $subAction === null) {
                $controller->updateStok($id);
                return;
            }
            $this->error("Method {$method} tidak diizinkan pada endpoint barista/stok.", 405);
            return;
        }

        $this->error('Endpoint barista tidak ditemukan.', 404);
    }

    /**
     * Mengubah segmen kebab-case/snake_case menjadi camelCase.
     */
    private function toCamelCase(string $value): string
    {
        $normalized = str_replace(['-', '_'], ' ', strtolower($value));
        $pascal = str_replace(' ', '', ucwords($normalized));
        return lcfirst($pascal);
    }
}
