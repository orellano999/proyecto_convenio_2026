<?php

namespace Tests\Feature;

use App\Models\Agreement;
use Tests\TestCase;

class AgreementExpiryTest extends TestCase
{
    public function test_expiry_alert_excludes_dates_outside_the_requested_window(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 4)->startOfDay());
        try {
            $this->assertFalse((new Agreement)->isExpiringSoon());
            $this->assertFalse((new Agreement(['expires_at' => '2026-11-03']))->isExpiringSoon());
            $this->assertTrue((new Agreement(['expires_at' => '2026-11-05']))->isExpiringSoon());
            $this->assertTrue((new Agreement(['expires_at' => '2026-12-04']))->isExpiringSoon());
            $this->assertFalse((new Agreement(['expires_at' => '2026-12-05']))->isExpiringSoon());
            $this->assertFalse((new Agreement(['expires_at' => '2027-11-04']))->isExpiringSoon());
        } finally {
            $this->travelBack();
        }
    }
}
