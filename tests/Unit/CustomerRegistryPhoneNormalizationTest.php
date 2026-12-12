<?php

namespace Tests\Unit;

use App\CustomerRegistry;

class CustomerRegistryPhoneNormalizationTest extends \PHPUnit\Framework\TestCase
{
    public function test_saudi_national_and_international_numbers_normalize_identically()
    {
        $this->assertSame(
            '966503761034',
            CustomerRegistry::normalizePhone('0503761034', 'SA')
        );
        $this->assertSame(
            '966503761034',
            CustomerRegistry::normalizePhone('+966503761034', 'SA')
        );
    }

    public function test_phone_lookup_includes_legacy_local_and_international_formats()
    {
        $candidates = CustomerRegistry::phoneLookupCandidates('0503761034', 'SA');

        $this->assertContains('0503761034', $candidates);
        $this->assertContains('966503761034', $candidates);
    }
}
