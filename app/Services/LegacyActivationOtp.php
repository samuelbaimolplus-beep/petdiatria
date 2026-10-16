<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

class LegacyActivationOtp
{
    public function shouldHash(
        ?string $token,
        DateTimeInterface|string|null $expiresAt,
        DateTimeInterface|string|null $verifiedAt,
        DateTimeInterface $now,
    ): bool {
        if ($token === null || preg_match('/^[0-9]{6}$/D', $token) !== 1 || $expiresAt === null || $verifiedAt !== null) {
            return false;
        }

        try {
            $expiration = $expiresAt instanceof DateTimeInterface
                ? DateTimeImmutable::createFromInterface($expiresAt)
                : new DateTimeImmutable($expiresAt);
        } catch (Throwable) {
            return false;
        }

        return $expiration > $now;
    }
}
