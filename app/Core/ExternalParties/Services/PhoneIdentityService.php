<?php

declare(strict_types=1);

namespace App\Core\ExternalParties\Services;

use App\Core\ExternalParties\Models\ExternalContact;
use App\Core\ExternalParties\Models\ExternalOrganization;

/** Minimal public identity projection; no notes, addresses, email or custom fields. */
final class PhoneIdentityService
{
    public function digits(string $value): string
    {
        return strtr($value, array_combine(
            preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789'),
        ));
    }

    /** Display only: keep stored caller facts and directory matching unchanged. */
    public function displayNumber(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return preg_replace('/\A(?:\+|00)?98([1-9][0-9]{9})\z/', '0$1', $value);
    }

    public function normalize(?string $value): ?string
    {
        $value = $this->digits(trim($value ?? ''));
        $value = preg_replace('/[\s().-]+/u', '', $value);
        if (! preg_match('/\A(?:\+|00)?[0-9]{7,15}\z/', $value)) {
            return null;
        }
        if (str_starts_with($value, '00')) {
            return '+'.substr($value, 2);
        }
        if (str_starts_with($value, '0')) {
            return '+'.config('telephony.country_code', '98').substr($value, 1);
        }

        $country = (string) config('telephony.country_code', '98');
        if (str_starts_with($value, $country) && strlen($value) >= strlen($country) + 7) {
            return '+'.$value;
        }

        return $value;
    }

    /** @return \Generator<int, array{kind: string, id: int, name: string, organization: ?string, department?: ?string, position?: ?string, phone: string, normalized: string, extension: ?string}> */
    public function entries(): \Generator
    {
        foreach (ExternalOrganization::query()->where('status', 'active')->whereNotNull('phone')->orderBy('id')->lazyById(200) as $organization) {
            if ($number = $this->normalize($organization->phone)) {
                yield ['kind' => 'organization', 'id' => $organization->id, 'name' => $organization->name, 'organization' => null,
                    'phone' => $organization->phone, 'normalized' => $number, 'extension' => null];
            }
        }
        $contacts = ExternalContact::query()->where('status', 'active')->where(fn ($query) => $query->whereNull('external_organization_id')->orWhereHas('organization', fn ($query) => $query->where('status', 'active')))
            ->where(fn ($query) => $query->whereNull('external_department_id')->orWhereHas('department', fn ($query) => $query->where('status', 'active')))
            ->with(['organization:id,name', 'department:id,name'])->orderBy('id')->lazyById(200);
        foreach ($contacts as $contact) {
            $seen = [];
            foreach ([$contact->phone, $contact->mobile] as $phone) {
                $number = $this->normalize($phone);
                if ($number && ! isset($seen[$number])) {
                    $seen[$number] = true;
                    yield ['kind' => 'contact', 'id' => $contact->id, 'name' => $contact->name, 'organization' => $contact->organization?->name, 'department' => $contact->department?->name, 'position' => $contact->position,
                        'phone' => $phone, 'normalized' => $number, 'extension' => $contact->extension];
                }
            }
        }
    }

    public function findUnique(?string $number): ?array
    {
        $normalized = $this->normalize($number);
        if ($normalized === null) {
            return null;
        }
        $match = null;
        foreach ($this->entries() as $entry) {
            if ($entry['normalized'] === $normalized) {
                if ($match !== null) {
                    return null; // Shared/ambiguous numbers never guess a person's identity.
                }
                $match = $entry;
            }
        }

        return $match;
    }

    public function search(string $search, int $limit = 50): array
    {
        $needle = mb_strtolower($this->digits(trim($search)));
        $number = $this->normalize($search);
        $matches = [];
        foreach ($this->entries() as $entry) {
            if ($needle === '' || ($number !== null && $entry['normalized'] === $number)
                || str_contains(mb_strtolower($this->digits($entry['name'].' '.$entry['organization'].' '.$entry['phone'])), $needle)
                || (preg_match('/\A[0-9]{2,}\z/', $needle) && str_contains($entry['normalized'], $needle))) {
                $matches[] = $entry;
                if (count($matches) >= $limit) {
                    break;
                }
            }
        }

        return $matches;
    }
}
