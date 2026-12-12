<?php

namespace App\Services;

use App\BusinessLocation;
use App\Contact;
use App\CustomerLocationAccess;
use App\CustomerRegistry;
use App\System;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerSharingService
{
    public const AUTO_SHARE_SUMMARIES_SETTING = 'auto_share_customer_summaries';

    public const AUTO_APPROVE_CUSTOMER_ACCESS_SETTING = 'auto_approve_customer_access_requests';

    public function registerNewContact(Contact $contact, int $locationId)
    {
        $location = BusinessLocation::find($locationId);
        $region = CustomerRegistry::countryToRegion($location ? $location->country : null);
        $normalized = CustomerRegistry::normalizePhone($contact->mobile, $region);
        if (! $normalized) {
            return null;
        }

        $registry = CustomerRegistry::firstOrCreate(
            ['phone_normalized' => $normalized],
            [
                'canonical_contact_id' => $contact->id,
                'owner_business_id' => $contact->business_id,
                'status' => 'active',
            ]
        );

        $canonical = $registry->canonicalContact;
        if (! $canonical || ! in_array($canonical->type, ['customer', 'both'], true)) {
            $registry->update([
                'canonical_contact_id' => $contact->id,
                'owner_business_id' => $contact->business_id,
            ]);
        }

        $contact->update([
            'phone_normalized' => $normalized,
            'customer_registry_id' => $registry->id,
        ]);

        $access = CustomerLocationAccess::withTrashed()
            ->where('customer_registry_id', $registry->id)
            ->where('business_id', $contact->business_id)
            ->where('location_id', $locationId)
            ->first();

        if (! $access) {
            $access = CustomerLocationAccess::create([
                'customer_registry_id' => $registry->id,
                'business_id' => $contact->business_id,
                'location_id' => $locationId,
                'status' => 'approved',
                'permissions' => ['view', 'sell', 'payment'],
                'requested_by' => auth()->id(),
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);
        } elseif ($access->trashed()) {
            $access->restore();
            $access->update([
                'status' => 'approved',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'revoked_at' => null,
            ]);
        }

        $this->log($registry, $contact->business_id, $locationId, 'access_granted');
        $this->autoShareSummariesForRegistry((int) $registry->id);

        return $registry;
    }

    public function autoShareSummariesForExistingApprovedAccess(): void
    {
        $this->approvedSummarySharePairsQuery()
            ->chunk(500, function ($pairs) {
                $this->insertAutomaticSummaryShares($pairs);
            });
    }

    public function autoShareSummariesForRegistry(int $registryId): void
    {
        if ((int) System::getProperty(self::AUTO_SHARE_SUMMARIES_SETTING) !== 1) {
            return;
        }

        $this->insertAutomaticSummaryShares(
            $this->approvedSummarySharePairsQuery($registryId)->get()
        );
    }

    private function approvedSummarySharePairsQuery(?int $registryId = null)
    {
        $accessPairs = DB::table('customer_location_access as source_access')
            ->join('customer_location_access as recipient_access', function ($join) {
                $join->on('recipient_access.customer_registry_id', '=', 'source_access.customer_registry_id')
                    ->on('recipient_access.business_id', '<>', 'source_access.business_id')
                    ->where('recipient_access.status', 'approved')
                    ->whereNull('recipient_access.deleted_at');
            })
            ->where('source_access.status', 'approved')
            ->whereNull('source_access.deleted_at')
            ->select([
                'source_access.customer_registry_id',
                'source_access.business_id as source_business_id',
                'recipient_access.business_id as recipient_business_id',
            ])
            ->distinct();

        $ownerPairs = DB::table('customer_registry as owner_registry')
            ->join('customer_location_access as recipient_access', function ($join) {
                $join->on('recipient_access.customer_registry_id', '=', 'owner_registry.id')
                    ->on('recipient_access.business_id', '<>', 'owner_registry.owner_business_id')
                    ->where('recipient_access.status', 'approved')
                    ->whereNull('recipient_access.deleted_at');
            })
            ->where('owner_registry.status', 'active')
            ->select([
                'owner_registry.id as customer_registry_id',
                'owner_registry.owner_business_id as source_business_id',
                'recipient_access.business_id as recipient_business_id',
            ])
            ->distinct();

        if ($registryId !== null) {
            $accessPairs->where('source_access.customer_registry_id', $registryId);
            $ownerPairs->where('owner_registry.id', $registryId);
        }

        return $accessPairs
            ->union($ownerPairs)
            ->orderBy('customer_registry_id')
            ->orderBy('source_business_id')
            ->orderBy('recipient_business_id');
    }

    private function insertAutomaticSummaryShares($pairs): void
    {
        if ($pairs->isEmpty()) {
            return;
        }

        $now = now();
        $userId = auth()->id();
        $rows = $pairs->map(function ($pair) use ($now, $userId) {
            return [
                'customer_registry_id' => $pair->customer_registry_id,
                'source_business_id' => $pair->source_business_id,
                'recipient_business_id' => $pair->recipient_business_id,
                'status' => 'approved',
                'granted_by' => $userId,
                'granted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        })->all();

        DB::table('customer_business_summary_shares')->insertOrIgnore($rows);
    }

    public function validateLocation(int $businessId, int $locationId): BusinessLocation
    {
        $location = BusinessLocation::where('id', $locationId)
            ->where('business_id', $businessId)
            ->first();

        if (! $location) {
            throw ValidationException::withMessages([
                'location_id' => 'The selected location does not belong to your business.',
            ]);
        }

        $permitted = auth()->user()->permitted_locations($businessId);
        if ($permitted !== 'all' && ! in_array((int) $locationId, array_map('intval', $permitted), true)) {
            throw ValidationException::withMessages([
                'location_id' => 'You do not have permission to access this location.',
            ]);
        }

        return $location;
    }

    public function resolveByPhone(string $phone, int $businessId, int $locationId, array $permissions = [])
    {
        $location = $this->validateLocation($businessId, $locationId);
        $region = CustomerRegistry::countryToRegion($location->country);
        $normalized = CustomerRegistry::normalizePhone($phone, $region);
        if (! $normalized) {
            throw ValidationException::withMessages([
                'phone' => 'A valid phone number is required.',
            ]);
        }

        $phoneCandidates = CustomerRegistry::phoneLookupCandidates($phone, $region);
        $matches = Contact::withoutTrashed()
            ->whereIn('type', ['customer', 'both'])
            ->where(function ($query) use ($phoneCandidates, $phone) {
                $query->whereIn('phone_normalized', $phoneCandidates)
                    ->orWhere('mobile', $phone)
                    ->orWhereIn('mobile', $phoneCandidates);
            })
            ->orderBy('id')
            ->get();

        $registryIds = $matches->pluck('customer_registry_id')->filter()->unique()->values();
        $access = $registryIds->isNotEmpty()
            ? CustomerLocationAccess::withTrashed()
                ->whereIn('customer_registry_id', $registryIds)
                ->where('business_id', $businessId)
                ->where('location_id', $locationId)
                ->first()
            : null;

        $registry = $access
            ? CustomerRegistry::find($access->customer_registry_id)
            : null;

        if ($matches->isNotEmpty()) {
            $canonical = $matches->first();
            $registry = $registry
                ?: ($canonical->customer_registry_id
                    ? CustomerRegistry::find($canonical->customer_registry_id)
                    : CustomerRegistry::whereIn('phone_normalized', $phoneCandidates)->first());

            if (! $registry) {
                $registry = CustomerRegistry::create([
                    'phone_normalized' => $normalized,
                    'canonical_contact_id' => $canonical->id,
                    'owner_business_id' => $canonical->business_id,
                    'status' => 'active',
                ]);
                $canonical->update([
                    'phone_normalized' => $normalized,
                    'customer_registry_id' => $registry->id,
                ]);
            }
        } else {
            $registry = CustomerRegistry::whereIn('phone_normalized', $phoneCandidates)->first();
        }

        if (! $registry) {
            return [
                'found' => false,
                'phone_normalized' => $normalized,
            ];
        }

        $canonical = $registry->canonicalContact;

        if (! $canonical || ! in_array($canonical->type, ['customer', 'both'], true)) {
            $canonical = Contact::withoutTrashed()
                ->whereIn('type', ['customer', 'both'])
                ->where('phone_normalized', $normalized)
                ->orderBy('id')
                ->first();

            if ($canonical) {
                $registry->update([
                    'canonical_contact_id' => $canonical->id,
                    'owner_business_id' => $canonical->business_id,
                ]);
            }
        }

        if (! $canonical) {
            return ['found' => false, 'phone_normalized' => $normalized];
        }

        $access = $access ?: CustomerLocationAccess::withTrashed()
            ->where('customer_registry_id', $registry->id)
            ->where('business_id', $businessId)
            ->where('location_id', $locationId)
            ->first();

        if ($access && $access->trashed()) {
            $access->restore();
        }

        $businessAlreadyHasAccess = (int) $registry->owner_business_id === $businessId
            || CustomerLocationAccess::where('customer_registry_id', $registry->id)
                ->where('business_id', $businessId)
                ->where('status', 'approved')
                ->exists();
        $autoApproveAccess = $businessAlreadyHasAccess || $this->shouldAutoApproveCustomerAccess();
        if (! $access) {
            $access = new CustomerLocationAccess();
            $access->fill([
                'customer_registry_id' => $registry->id,
                'business_id' => $businessId,
                'location_id' => $locationId,
                'permissions' => $permissions ?: ['view', 'sell', 'payment'],
                'requested_by' => auth()->id(),
            ]);
            $access->status = $autoApproveAccess ? 'approved' : 'pending';
            if ($autoApproveAccess) {
                $access->approved_by = auth()->id();
                $access->approved_at = now();
            }
            $access->save();
        } elseif ($access->status === 'pending' && $autoApproveAccess) {
            $access->status = 'approved';
            $access->approved_by = auth()->id();
            $access->approved_at = now();
            $access->save();
        }

        $action = $access->status === 'approved'
            ? 'access_granted'
            : ($access->status === 'pending' ? 'access_requested' : 'access_revoked');
        $this->log($registry, $businessId, $locationId, $action);

        if ($access->status === 'approved') {
            $this->autoShareSummariesForRegistry((int) $registry->id);
        }

        return [
            'found' => true,
            'access_status' => $access->status,
            'customer_registry_id' => $registry->id,
            'customer_id' => $access->status === 'approved' ? $canonical->id : null,
        ];
    }

    private function shouldAutoApproveCustomerAccess(): bool
    {
        $setting = System::getProperty(self::AUTO_APPROVE_CUSTOMER_ACCESS_SETTING);

        return $setting === null || (int) $setting === 1;
    }

    public function approve($registryId, int $businessId, int $locationId)
    {
        $access = CustomerLocationAccess::where('customer_registry_id', $registryId)
            ->where('business_id', $businessId)
            ->where('location_id', $locationId)
            ->where('status', 'pending')
            ->firstOrFail();

        $access->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        $this->log($registryId, $businessId, $locationId, 'access_approved');
        $this->autoShareSummariesForRegistry((int) $registryId);

        return $access;
    }

    public function revoke($registryId, int $businessId, int $locationId)
    {
        $access = CustomerLocationAccess::where('customer_registry_id', $registryId)
            ->where('business_id', $businessId)
            ->where('location_id', $locationId)
            ->firstOrFail();

        $access->update([
            'status' => 'revoked',
            'revoked_at' => now(),
        ]);

        $this->log($registryId, $businessId, $locationId, 'access_revoked');

        return $access;
    }

    public function approvedCanonicalContact($registryId, int $businessId, int $locationId)
    {
        $access = CustomerLocationAccess::where('customer_registry_id', $registryId)
            ->where('business_id', $businessId)
            ->where('location_id', $locationId)
            ->where('status', 'approved')
            ->first();

        if (! $access) {
            abort(403, 'Customer access is not approved for this location.');
        }

        return CustomerRegistry::findOrFail($registryId)->canonicalContact;
    }

    protected function log($registryId, int $businessId, int $locationId, string $action)
    {
        DB::table('customer_access_logs')->insert([
            'customer_registry_id' => is_object($registryId) ? $registryId->id : $registryId,
            'business_id' => $businessId,
            'location_id' => $locationId,
            'user_id' => auth()->id(),
            'action' => $action,
            'metadata' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
