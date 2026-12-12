<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class CustomerRegistry extends Model
{
    protected $table = 'customer_registry';

    protected $guarded = ['id'];

    public function canonicalContact()
    {
        return $this->belongsTo(Contact::class, 'canonical_contact_id');
    }

    public function access()
    {
        return $this->hasMany(CustomerLocationAccess::class, 'customer_registry_id');
    }

    public static function normalizePhone($phone, $region = null)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }

        $region = strtoupper((string) $region);
        if (strlen($region) !== 2) {
            $region = self::countryToRegion($region);
        }

        try {
            $phoneUtil = \libphonenumber\PhoneNumberUtil::getInstance();
            $parsed = $phoneUtil->parse(self::phoneNumberInput($phone, $digits, $region, $phoneUtil), $region ?: 'ZZ');
            if ($phoneUtil->isPossibleNumber($parsed)) {
                return ltrim($phoneUtil->format($parsed, \libphonenumber\PhoneNumberFormat::E164), '+');
            }
        } catch (\libphonenumber\NumberParseException $e) {
            // Fall back to digit normalization for invalid or region-less numbers.
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '+')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }

    public static function phoneLookupCandidates($phone, $region = null)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        $normalized = self::normalizePhone($phone, $region);
        $candidates = array_filter([$normalized, $digits]);

        $region = strtoupper((string) $region);
        if (strlen($region) !== 2) {
            $region = self::countryToRegion($region);
        }

        if ($region) {
            try {
                $phoneUtil = \libphonenumber\PhoneNumberUtil::getInstance();
                $parsed = $phoneUtil->parse(self::phoneNumberInput($phone, $digits, $region, $phoneUtil), $region);
                $nationalDigits = preg_replace(
                    '/[^0-9]/',
                    '',
                    $phoneUtil->format($parsed, \libphonenumber\PhoneNumberFormat::NATIONAL)
                );
                if ($nationalDigits !== '') {
                    $candidates[] = $nationalDigits;
                }
            } catch (\libphonenumber\NumberParseException $e) {
                // The normalized and raw digit candidates are still usable.
            }
        }

        return array_values(array_unique($candidates));
    }

    protected static function phoneNumberInput($phone, $digits, $region, $phoneUtil)
    {
        $value = trim((string) $phone);
        if (str_starts_with($value, '00')) {
            return '+'.substr($value, 2);
        }

        if (! str_starts_with($value, '+') && $region) {
            $countryCode = (string) $phoneUtil->getCountryCodeForRegion($region);
            if ($countryCode !== '' && str_starts_with($digits, $countryCode) && strlen($digits) > strlen($countryCode) + 6) {
                return '+'.$digits;
            }
        }

        return $value;
    }

    public static function countryToRegion($country)
    {
        $country = strtoupper(trim((string) $country));
        $map = [
            'BANGLADESH' => 'BD',
            'SAUDI ARABIA' => 'SA',
            'UNITED ARAB EMIRATES' => 'AE',
            'UAE' => 'AE',
            'KUWAIT' => 'KW',
            'QATAR' => 'QA',
            'BAHRAIN' => 'BH',
            'OMAN' => 'OM',
            'INDIA' => 'IN',
            'PAKISTAN' => 'PK',
            'UNITED STATES' => 'US',
            'UNITED KINGDOM' => 'GB',
        ];

        return $map[$country] ?? null;
    }

}
