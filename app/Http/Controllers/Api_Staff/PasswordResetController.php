<?php

namespace App\Http\Controllers\Api_Staff;

use App\Http\Controllers\Controller;
use App\Service\ServicePasswordReset;
use Illuminate\Http\JsonResponse;

class PasswordResetController extends Controller
{
    public function __construct(
        private readonly ServicePasswordReset $service,
    ) {}

    public function __invoke(string $token): JsonResponse
    {
        return $this->service->consumeOneTimeUrl($token);
    }
}
