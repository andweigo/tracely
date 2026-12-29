<?php

namespace App\Services;

use App\Exceptions\ApiDomainException;
use App\Mail\OtpMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/** One-time 6-digit codes sent by email, for sign-up and password reset. */
class EmailOtp
{
    public const MINUTES = 10;

    private const MAX_TRIES = 5;

    private const MAX_PER_HOUR = 5;

    /** Call before looking up an account, so known and unknown addresses are limited the same way. */
    public function throttle(string $purpose, string $identifier): void
    {
        $key = 'otp-send:'.sha1($purpose.'|'.mb_strtolower(trim($identifier)));
        foreach ([[$key.':gap', 1, 60], [$key.':hour', self::MAX_PER_HOUR, 3600]] as [$name, $max, $seconds]) {
            if (RateLimiter::tooManyAttempts($name, $max)) {
                $wait = RateLimiter::availableIn($name);
                throw new ApiDomainException(
                    'CODE_LIMIT',
                    'Please wait '.($wait > 60 ? ceil($wait / 60).' minutes' : "{$wait} seconds").' before asking for another code.',
                    429,
                );
            }
        }
        RateLimiter::hit($key.':gap', 60);
        RateLimiter::hit($key.':hour', 3600);
    }

    /** @return string|null the code, only on a developer's own machine and in tests */
    public function send(string $purpose, string $email): ?string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $key = $this->key($purpose, $email);
        Cache::put($key, Hash::make($code), now()->addMinutes(self::MINUTES));
        Cache::put($key.':tries', 0, now()->addMinutes(self::MINUTES));

        try {
            Mail::to($email)->send(new OtpMail($code, $purpose));
        } catch (\Throwable $e) {
            Cache::forget($key);
            Log::error('OTP email failed: '.$e->getMessage());
            throw new ApiDomainException('EMAIL_NOT_SENT', 'We could not send the email right now. Please try again in a minute.', 503);
        }

        return app()->environment(['local', 'testing']) ? $code : null;
    }

    public function verify(string $purpose, string $email, string $code): void
    {
        $key = $this->key($purpose, $email);
        $hash = Cache::get($key);
        $clean = preg_replace('/\D/', '', $code) ?? '';

        if (! is_string($hash) || Cache::increment($key.':tries') > self::MAX_TRIES || ! Hash::check($clean, $hash)) {
            throw new ApiDomainException('INVALID_CODE', 'That code is wrong or has expired. Check the newest email, or ask for a new code.', 422);
        }

        Cache::forget($key);
    }

    private function key(string $purpose, string $email): string
    {
        return 'otp:'.$purpose.':'.sha1(mb_strtolower(trim($email)));
    }
}
