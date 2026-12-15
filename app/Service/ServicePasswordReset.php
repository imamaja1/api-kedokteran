<?php

namespace App\Service;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ServicePasswordReset
{
    private const PASSWORD_LENGTH = 12;

    private const TOKEN_LENGTH = 40;

    private const TOKEN_TTL_MINUTES = 15;

    private const CACHE_PREFIX = 'staff_password_reset:';

    /**
     * Generate random password, simpan hash ke user, dan buat link API sekali lihat.
     *
     * @return array{password_url: string, expires_at: string}
     */
    public function resetPassword(
        Authenticatable $user,
        string $passwordColumn,
        string $type,
        string $identifier,
        string $nama,
    ): array {
        $plainPassword = Str::password(
            length: self::PASSWORD_LENGTH,
            letters: true,
            numbers: true,
            symbols: false,
        );
        $token = Str::random(self::TOKEN_LENGTH);
        $expiresAt = now()->addMinutes(self::TOKEN_TTL_MINUTES);

        $payload = Crypt::encryptString(json_encode([
            'type' => $type,
            'identifier' => $identifier,
            'nama' => $nama,
            'password' => $plainPassword,
        ], JSON_THROW_ON_ERROR));

        DB::transaction(function () use ($user, $passwordColumn, $plainPassword, $token, $payload, $expiresAt): void {
            if (! $user->update([$passwordColumn => Hash::make($plainPassword)])) {
                throw new \RuntimeException('Gagal menyimpan password baru.');
            }

            if (method_exists($user, 'tokens')) {
                $user->tokens()->delete();
            }

            Cache::put(self::CACHE_PREFIX.$token, $payload, $expiresAt);
        });

        return [
            'password_url' => route('staff.reset-password.show', ['token' => $token]),
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * Ambil password dari token sekali pakai, lalu hapus agar akses berikutnya 404.
     */
    public function consumeOneTimeUrl(string $token): JsonResponse
    {
        if (! preg_match('/^[A-Za-z0-9]{'.self::TOKEN_LENGTH.'}$/', $token)) {
            return $this->notFoundResponse();
        }

        $cacheKey = self::CACHE_PREFIX.$token;
        $encrypted = Cache::lock("lock:{$cacheKey}", 5)->block(3, fn () => Cache::pull($cacheKey));

        if (! is_string($encrypted) || $encrypted === '') {
            return $this->notFoundResponse();
        }

        try {
            $data = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return $this->notFoundResponse();
        }

        return response()->json([
            'status' => true,
            'message' => 'Password sementara berhasil diambil. Link ini hanya dapat diakses satu kali.',
            'data' => [
                'type' => $data['type'] ?? null,
                'identifier' => $data['identifier'] ?? null,
                'nama' => $data['nama'] ?? null,
                'password' => $data['password'] ?? null,
            ],
        ]);
    }

    private function notFoundResponse(): JsonResponse
    {
        return response()->json([
            'status' => false,
            'message' => 'Link password tidak ditemukan atau sudah digunakan.',
            'error' => 'NOT_FOUND',
        ], 404);
    }
}
