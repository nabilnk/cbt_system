<?php

namespace App\Services\Auth;

use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class PortalAuthentication
{
    public function school(): School
    {
        $school = School::query()
            ->where('code', config('cbt.school_code'))
            ->first();

        abort_if(
            $school === null,
            503,
            'Konfigurasi sekolah belum tersedia.'
        );

        return $school;
    }

    public function authenticate(
        Request $request,
        string $field,
        string $identifier,
        #[\SensitiveParameter] string $password,
        array $roles,
        bool $remember = false
    ): User {
        $school = $this->school();

        $key = $this->throttleKey(
            $request,
            $school,
            $field,
            $identifier
        );

        $maxAttempts = (int) config(
            'cbt.auth.max_attempts',
            5
        );

        $decaySeconds = (int) config(
            'cbt.auth.decay_seconds',
            60
        );

        if (RateLimiter::tooManyAttempts(
            $key,
            $maxAttempts
        )) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'auth' => "Terlalu banyak percobaan login. "
                    ."Silakan coba kembali dalam {$seconds} detik.",
            ]);
        }

        $authenticated = strlen($password) <= 72
            && Auth::guard('web')->attempt([
                $field => $identifier,

                'password' => $password,

                'school_id' => $school->id,

                'role' => $roles,

                'is_active' => true,

                function (Builder $query): void {
                    $query->whereHas(
                        'school',
                        function (Builder $schoolQuery): void {
                            $schoolQuery->where(
                                'is_active',
                                true
                            );
                        }
                    );
                },
            ], $remember);

        if (! $authenticated) {
            RateLimiter::hit($key, $decaySeconds);

            throw ValidationException::withMessages([
                'auth' => 'Identitas atau password tidak sesuai, '
                    .'atau akun tidak dapat digunakan.',
            ]);
        }

        RateLimiter::clear($key);

        $request->session()->regenerate();

        $request->session()->forget('url.intended');

        /** @var User $user */
        $user = Auth::guard('web')->user();

        return $user;
    }

    private function throttleKey(
        Request $request,
        School $school,
        string $field,
        string $identifier
    ): string {
        $identity = implode('|', [
            $school->id,
            $field,
            strtolower($identifier),
            $request->ip(),
        ]);

        return 'cbt-login:'.hash('sha256', $identity);
    }
}