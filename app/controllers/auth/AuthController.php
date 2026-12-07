<?php

declare(strict_types=1);

/**
 * Controller HTTP untuk endpoint autentikasi.
 */
class AuthController extends Controller
{
    private AuthService $authService;

    public function __construct(?AuthService $authService = null)
    {
        $this->authService = $authService ?? new AuthService();
    }

    /**
     * POST /api/auth/login
     */
    public function login(): void
    {
        $input = $this->getJsonInput();
        $user = $this->authService->login($input);
        $this->success($user, 'Login berhasil', 200);
    }
}
