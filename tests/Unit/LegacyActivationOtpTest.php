<?php

namespace Tests\Unit;

use App\Services\LegacyActivationOtp;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class LegacyActivationOtpTest extends TestCase
{
    private LegacyActivationOtp $legacyActivationOtp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->legacyActivationOtp = new LegacyActivationOtp;
    }

    public function test_hashes_a_valid_legacy_code_for_a_pending_account(): void
    {
        $now = new DateTimeImmutable('2026-10-15 12:00:00');

        $this->assertTrue($this->legacyActivationOtp->shouldHash(
            '123456',
            new DateTimeImmutable('2026-10-15 13:00:00'),
            null,
            $now,
        ));
    }

    public function test_does_not_hash_an_expired_legacy_code(): void
    {
        $now = new DateTimeImmutable('2026-10-15 12:00:00');

        $this->assertFalse($this->legacyActivationOtp->shouldHash(
            '123456',
            new DateTimeImmutable('2026-10-15 11:59:59'),
            null,
            $now,
        ));
    }

    public function test_does_not_hash_a_code_expiring_at_the_current_instant(): void
    {
        $now = new DateTimeImmutable('2026-10-15 12:00:00');

        $this->assertFalse($this->legacyActivationOtp->shouldHash(
            '123456',
            $now,
            null,
            $now,
        ));
    }

    public function test_does_not_hash_a_code_for_an_already_verified_account(): void
    {
        $now = new DateTimeImmutable('2026-10-15 12:00:00');

        $this->assertFalse($this->legacyActivationOtp->shouldHash(
            '123456',
            new DateTimeImmutable('2026-10-15 13:00:00'),
            new DateTimeImmutable('2026-10-14 12:00:00'),
            $now,
        ));
    }

    public function test_does_not_hash_a_token_that_is_already_hashed(): void
    {
        $now = new DateTimeImmutable('2026-10-15 12:00:00');

        $this->assertFalse($this->legacyActivationOtp->shouldHash(
            password_hash('123456', PASSWORD_BCRYPT),
            new DateTimeImmutable('2026-10-15 13:00:00'),
            null,
            $now,
        ));
    }
}
