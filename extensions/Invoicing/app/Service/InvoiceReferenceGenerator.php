<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

use App\Models\Organization;
use Carbon\CarbonInterface;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceReferenceCounter;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Allocates invoice references (numbers) from a format like "{YYYY}-{SEQ:4}".
 *
 * Placeholders: {YYYY} four digit year, {YY} two digit year, {SEQ:n} sequence zero padded to n digits.
 * The sequence is counted per organization and year (yearly reset) in invoice_reference_counters.
 * Allocation locks the counter row (SELECT ... FOR UPDATE) and therefore has to run inside a transaction.
 */
class InvoiceReferenceGenerator
{
    private const string PLACEHOLDER_PATTERN = '/\{(YYYY|YY|SEQ(?::(\d{1,2}))?)\}/';

    public static function isValidFormat(string $format): bool
    {
        if (preg_match_all('/\{SEQ(?::(\d{1,2}))?\}/', $format, $sequenceMatches) !== 1) {
            return false;
        }
        $padding = $sequenceMatches[1][0] === '' ? 1 : (int) $sequenceMatches[1][0];
        if ($padding < 1 || $padding > 12) {
            return false;
        }
        $yearPlaceholders = preg_match_all('/\{(YYYY|YY)\}/', $format);

        // Unknown placeholders are not allowed
        $withoutKnown = preg_replace(self::PLACEHOLDER_PATTERN, '', $format);
        if ($withoutKnown === null || str_contains($withoutKnown, '{') || str_contains($withoutKnown, '}')) {
            return false;
        }

        // Since the sequence is reset every year, the year has to be part of the reference to keep it unique
        return $yearPlaceholders >= 1;
    }

    public function getFormat(Organization $organization): string
    {
        /** @var string|null $format */
        $format = InvoiceSetting::query()
            ->whereBelongsTo($organization, 'organization')
            ->value('reference_format');

        return $format ?? (string) config('invoicing.reference_format_default', '{YYYY}-{SEQ:4}');
    }

    public function format(string $format, int $year, int $number): string
    {
        $result = preg_replace_callback(self::PLACEHOLDER_PATTERN, function (array $match) use ($year, $number): string {
            if ($match[1] === 'YYYY') {
                return str_pad((string) $year, 4, '0', STR_PAD_LEFT);
            }
            if ($match[1] === 'YY') {
                return str_pad((string) ($year % 100), 2, '0', STR_PAD_LEFT);
            }
            $padding = max(1, (int) ($match[2] ?? 1));

            return str_pad((string) $number, $padding, '0', STR_PAD_LEFT);
        }, $format);

        if ($result === null) {
            throw new LogicException('Failed to format invoice reference');
        }

        return $result;
    }

    /**
     * Parses a reference that was generated with the given format.
     *
     * @return array{year: int, number: int}|null
     */
    public function parse(string $format, string $reference): ?array
    {
        $regex = '';
        $offset = 0;
        preg_match_all(self::PLACEHOLDER_PATTERN, $format, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($matches as $match) {
            $position = $match[0][1];
            $regex .= preg_quote(substr($format, $offset, $position - $offset), '/');
            $offset = $position + strlen($match[0][0]);
            $regex .= match (true) {
                $match[1][0] === 'YYYY' => '(?<year>\d{4})',
                $match[1][0] === 'YY' => '(?<yy>\d{2})',
                default => '(?<seq>\d{'.max(1, (int) ($match[2][0] ?? 1)).',})',
            };
        }
        $regex .= preg_quote(substr($format, $offset), '/');

        if (preg_match('/^'.$regex.'$/', $reference, $parsed) !== 1 || ! isset($parsed['seq'])) {
            return null;
        }

        if (isset($parsed['year']) && $parsed['year'] !== '') {
            $year = (int) $parsed['year'];
        } elseif (isset($parsed['yy']) && $parsed['yy'] !== '') {
            $year = 2000 + (int) $parsed['yy'];
        } else {
            return null;
        }

        return [
            'year' => $year,
            'number' => (int) $parsed['seq'],
        ];
    }

    /**
     * Returns the reference the next invoice of the organization would get, without allocating it.
     */
    public function peek(Organization $organization, ?CarbonInterface $date = null, ?string $format = null): string
    {
        $year = ($date ?? Carbon::now())->year;
        $format ??= $this->getFormat($organization);
        /** @var int|null $lastNumber */
        $lastNumber = InvoiceReferenceCounter::query()
            ->whereBelongsTo($organization, 'organization')
            ->where('year', '=', $year)
            ->value('last_number');

        $number = ($lastNumber ?? 0) + 1;
        $reference = $this->format($format, $year, $number);
        while ($this->referenceExists($organization, $reference)) {
            $number++;
            $reference = $this->format($format, $year, $number);
        }

        return $reference;
    }

    /**
     * Allocates the next free reference for an invoice with the given date.
     * Must be called inside a database transaction.
     */
    public function allocate(Organization $organization, CarbonInterface $date, ?string $format = null): string
    {
        $this->assertInTransaction();
        $format ??= $this->getFormat($organization);
        $counter = $this->lockCounter($organization, $date->year);

        $number = $counter->last_number + 1;
        $reference = $this->format($format, $date->year, $number);
        while ($this->referenceExists($organization, $reference)) {
            $number++;
            $reference = $this->format($format, $date->year, $number);
        }

        $counter->last_number = $number;
        $counter->save();

        return $reference;
    }

    /**
     * A reference was chosen manually: if it matches the format and is ahead of the counter, the counter is advanced,
     * so that the next allocated reference does not collide with it.
     * Must be called inside a database transaction.
     */
    public function registerUsedReference(Organization $organization, string $reference, ?string $format = null): void
    {
        $this->assertInTransaction();
        $parsed = $this->parseWithFormats([$format, $this->getFormat($organization)], $reference);
        if ($parsed === null) {
            return;
        }

        $counter = $this->lockCounter($organization, $parsed['year']);
        if ($parsed['number'] > $counter->last_number) {
            $counter->last_number = $parsed['number'];
            $counter->save();
        }
    }

    /**
     * The invoice with the given reference was deleted: if it was the latest allocated number, the number is given back.
     * Must be called inside a database transaction.
     */
    public function releaseReference(Organization $organization, string $reference, ?string $format = null): void
    {
        $this->assertInTransaction();
        $parsed = $this->parseWithFormats([$format, $this->getFormat($organization)], $reference);
        if ($parsed === null) {
            return;
        }

        $counter = InvoiceReferenceCounter::query()
            ->whereBelongsTo($organization, 'organization')
            ->where('year', '=', $parsed['year'])
            ->lockForUpdate()
            ->first();
        if ($counter !== null && $counter->last_number === $parsed['number'] && $counter->last_number > 0) {
            $counter->last_number = $counter->last_number - 1;
            $counter->save();
        }
    }

    /**
     * Parses the reference with the first format that matches.
     *
     * @param  array<string|null>  $formats
     * @return array{year: int, number: int}|null
     */
    private function parseWithFormats(array $formats, string $reference): ?array
    {
        foreach (array_unique(array_filter($formats, fn (?string $format): bool => $format !== null)) as $format) {
            $parsed = $this->parse($format, $reference);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    private function lockCounter(Organization $organization, int $year): InvoiceReferenceCounter
    {
        $now = Carbon::now();
        // Note: Creates the counter on first use; "on conflict do nothing" makes this safe for concurrent requests
        InvoiceReferenceCounter::query()->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'organization_id' => $organization->getKey(),
            'year' => $year,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return InvoiceReferenceCounter::query()
            ->whereBelongsTo($organization, 'organization')
            ->where('year', '=', $year)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function referenceExists(Organization $organization, string $reference): bool
    {
        return Invoice::query()
            ->whereBelongsTo($organization, 'organization')
            ->where('reference', '=', $reference)
            ->exists();
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Invoice references can only be allocated inside a database transaction');
        }
    }
}
