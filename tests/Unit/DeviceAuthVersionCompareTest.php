<?php

namespace Tests\Unit;

use App\Services\DeviceAuth;
use Tests\TestCase;

class DeviceAuthVersionCompareTest extends TestCase
{
    public function test_beta_prerelease_is_lower_than_stable_same_core(): void
    {
        $this->assertSame(-1, DeviceAuth::compareAppVersions('2.4.7-18 beta', '2.4.7'));
        $this->assertSame(1, DeviceAuth::compareAppVersions('2.4.7', '2.4.7-18 beta'));
    }
}

