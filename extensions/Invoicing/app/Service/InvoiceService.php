<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

use App\Models\Organization;
use App\Models\TimeEntry;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Enums\InvoiceLayout;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceCanNotBeDeleted;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceIsNotEditable;
use Extensions\Invoicing\App\Exceptions\Api\InvoiceStatusTransitionNotAllowed;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Extensions\Invoicing\App\Models\InvoiceEntryTimeEntry;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Business logic of invoices: creation (incl. lines from tracked time), updates, status transitions, copy and deletion.
 *
 * The methods expect validated input (see the form requests of the extension). Keys that are missing in the input
 * are not changed (update) or filled with the defaults of the invoice settings (create).
 */
class InvoiceService
{
    private const array SELLER_FIELDS = [
        'seller_name',
        'seller_vatin',
        'seller_address_line_1',
        'seller_address_line_2',
        'seller_address_line_3',
        'seller_address_post_code',
        'seller_address_city',
        'seller_address_country',
        'seller_phone',
        'seller_email',
    ];

    private const array NULLABLE_TEXT_FIELDS = [
        'payment_iban',
        'footer',
        'notes',
        'payment_terms',
    ];

    private const array DATE_FIELDS = [
        'date',
        'due_at',
        'paid_date',
        'billing_period_start',
        'billing_period_end',
    ];

    /**
     * Files stored during the current operation, they are removed again if the operation fails.
     *
     * @var array<string>
     */
    private array $storedLogos = [];

    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly InvoiceReferenceGenerator $referenceGenerator,
        private readonly InvoiceTimeEntryBuilder $timeEntryBuilder,
        private readonly InvoiceLogoStorage $logoStorage,
    ) {}

    /**
     * Returns the invoice settings of the organization, they are created on first access.
     */
    public function getSettings(Organization $organization): InvoiceSetting
    {
        /** @var InvoiceSetting $settings */
        $settings = InvoiceSetting::query()->createOrFirst([
            'organization_id' => $organization->getKey(),
        ], [
            'reference_format' => (string) config('invoicing.reference_format_default', '{YYYY}-{SEQ:4}'),
        ]);
        if ($settings->wasRecentlyCreated) {
            // Load the default values of the database
            $settings->refresh();
            // The lazy creation is an implementation detail, responses with the settings must not use "201 Created"
            $settings->wasRecentlyCreated = false;
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $data  Validated input of InvoiceStoreRequest
     */
    public function create(Organization $organization, array $data, string $timezone): Invoice
    {
        return $this->withLogoCleanup(function () use ($organization, $data, $timezone): Invoice {
            return DB::transaction(function () use ($organization, $data, $timezone): Invoice {
                $settings = $this->getSettings($organization);
                /** @var InvoiceRecipient $recipient */
                $recipient = InvoiceRecipient::query()->whereKey($this->string($data, 'invoice_recipient_id'))->firstOrFail();

                $invoice = new Invoice;
                $invoice->organization()->associate($organization);
                $invoice->status = InvoiceStatus::Draft;
                $invoice->invoice_recipient_id = $recipient->getKey();
                $invoice->date = Carbon::createFromFormat('Y-m-d', $this->string($data, 'date'))->startOfDay();
                // Note: Omitted fields are taken from the template of the recipient, then from the invoice settings
                $invoice->currency = array_key_exists('currency', $data) ? $this->string($data, 'currency') : ($recipient->currency_default ?? $organization->currency);
                $invoice->layout = array_key_exists('layout', $data)
                    ? InvoiceLayout::from($this->string($data, 'layout'))
                    : (InvoiceLayout::tryFrom($recipient->layout_default ?? $settings->layout_default ?? '') ?? InvoiceLayout::Classic);

                /** @var array<string, mixed>|null $timeEntries */
                $timeEntries = $data['time_entries'] ?? null;
                $invoice->billing_period_start = $this->date($data['billing_period_start'] ?? $timeEntries['start'] ?? null);
                $invoice->billing_period_end = $this->date($data['billing_period_end'] ?? $timeEntries['end'] ?? null);
                $invoice->paid_date = $this->date($data['paid_date'] ?? null);
                if (array_key_exists('due_at', $data)) {
                    $invoice->due_at = $this->date($data['due_at']);
                } elseif (($recipient->due_days_default ?? $settings->due_days_default) !== null) {
                    $invoice->due_at = $invoice->date->copy()->addDays($recipient->due_days_default ?? $settings->due_days_default);
                }

                foreach (self::SELLER_FIELDS as $field) {
                    $invoice->{$field} = array_key_exists($field, $data) ? $data[$field] : $settings->{$field};
                }
                if (array_key_exists('seller_logo', $data)) {
                    $invoice->seller_logo_path = $data['seller_logo'] === null ? null : $this->storeLogo($organization, $this->string($data, 'seller_logo'));
                } else {
                    $invoice->seller_logo_path = $this->copyLogo($organization, $recipient->logo_path ?? $settings->logo_path);
                }

                $invoice->payment_iban = array_key_exists('payment_iban', $data) ? $this->nullableString($data, 'payment_iban') : ($recipient->payment_iban_default ?? $settings->payment_iban_default);
                $invoice->payment_terms = array_key_exists('payment_terms', $data) ? $this->nullableString($data, 'payment_terms') : ($recipient->payment_terms_default ?? $settings->payment_terms_default);
                $invoice->footer = array_key_exists('footer', $data) ? $this->nullableString($data, 'footer') : ($recipient->footer_default ?? $settings->footer_default);
                $invoice->notes = array_key_exists('notes', $data) ? $this->nullableString($data, 'notes') : ($recipient->notes_default ?? $settings->notes_default);
                $invoice->tax_rate = array_key_exists('tax_rate', $data) ? $this->int($data, 'tax_rate') : ($recipient->tax_rate_default ?? $settings->tax_rate_default ?? 0);
                $invoice->discount_type = isset($data['discount_type']) ? InvoiceDiscountType::from($this->string($data, 'discount_type')) : InvoiceDiscountType::Fixed;
                $invoice->discount_amount = isset($data['discount_amount']) ? $this->int($data, 'discount_amount') : 0;
                $invoice->is_eu_reverse_charge = (bool) ($data['is_eu_reverse_charge'] ?? false);

                $reference = $this->nullableString($data, 'reference');
                if ($reference !== null) {
                    $this->referenceGenerator->registerUsedReference($organization, $reference, $recipient->reference_format);
                    $invoice->reference = $reference;
                } else {
                    $invoice->reference = $this->referenceGenerator->allocate($organization, $invoice->date, $recipient->reference_format);
                }

                $this->saveCatchingDuplicateReference($invoice);

                /** @var array<int, array<string, mixed>> $entries */
                $entries = $data['entries'] ?? [];
                // Note: The keys of validated arrays are not necessarily in order
                ksort($entries);
                $orderIndex = 0;
                foreach ($entries as $index => $entryData) {
                    $entry = $this->fillEntry(new InvoiceEntry, $invoice, $entryData, $orderIndex++);
                    $entry->save();
                    if (isset($entryData['time_entry_ids'])) {
                        /** @var array<string> $ids */
                        $ids = $entryData['time_entry_ids'];
                        $this->linkTimeEntries($invoice, $entry, $ids, 'entries.'.$index.'.time_entry_ids');
                    }
                }

                if ($timeEntries !== null) {
                    /** @var array{start: string, end: string, client_id?: string|null, project_ids?: array<string>|null, group?: string|null} $timeEntries */
                    $this->appendLinesFromTimeEntries($invoice, BillableTimeFilter::fromArray($timeEntries, $timezone), $orderIndex);
                }

                $this->applyTotals($invoice);
                $invoice->save();

                return $invoice;
            });
        });
    }

    /**
     * @param  array<string, mixed>  $data  Validated input of InvoiceUpdateRequest
     *
     * @throws InvoiceIsNotEditable
     * @throws InvoiceStatusTransitionNotAllowed
     */
    public function update(Invoice $invoice, array $data, string $timezone): Invoice
    {
        return $this->withLogoCleanup(function () use ($invoice, $data, $timezone): Invoice {
            return DB::transaction(function () use ($invoice, $data, $timezone): Invoice {
                /** @var Invoice $invoice */
                $invoice = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
                $organization = $invoice->organization;
                $currentStatus = $invoice->status;
                $targetStatus = isset($data['status']) ? InvoiceStatus::from($this->string($data, 'status')) : $currentStatus;
                $previousLogoPath = $invoice->seller_logo_path;

                if ($targetStatus !== $currentStatus && ! $currentStatus->canTransitionTo($targetStatus)) {
                    throw new InvoiceStatusTransitionNotAllowed;
                }

                if ($currentStatus->isContentEditable()) {
                    $this->applyContentChanges($invoice, $data, $timezone);
                } elseif ($this->hasContentChanges($invoice, $data)) {
                    throw new InvoiceIsNotEditable;
                }

                // Fields that can always be changed
                if (array_key_exists('due_at', $data)) {
                    $invoice->due_at = $this->date($data['due_at']);
                }
                if (array_key_exists('notes', $data)) {
                    $invoice->notes = $this->nullableString($data, 'notes');
                }
                if (array_key_exists('paid_date', $data)) {
                    $invoice->paid_date = $this->date($data['paid_date']);
                }

                if ($targetStatus !== $currentStatus) {
                    $this->applyStatusTransition($invoice, $currentStatus, $targetStatus);
                }

                $this->applyTotals($invoice);
                $this->invalidatePdf($invoice);
                $this->saveCatchingDuplicateReference($invoice);

                if ($previousLogoPath !== null && $previousLogoPath !== $invoice->seller_logo_path) {
                    DB::afterCommit(fn () => $this->logoStorage->delete($previousLogoPath));
                }

                return $invoice;
            });
        });
    }

    /**
     * @throws InvoiceCanNotBeDeleted
     */
    public function delete(Invoice $invoice): void
    {
        if (! $invoice->isDraft()) {
            throw new InvoiceCanNotBeDeleted;
        }

        DB::transaction(function () use ($invoice): void {
            $organization = $invoice->organization;
            $logoPath = $invoice->seller_logo_path;
            $pdfPath = $invoice->pdf_path;
            $reference = $invoice->reference;
            $recipientFormat = $invoice->recipient->reference_format;

            // Note: The entries and the time entry links are deleted via the cascading foreign keys
            $invoice->delete();
            $this->referenceGenerator->releaseReference($organization, $reference, $recipientFormat);

            DB::afterCommit(function () use ($logoPath, $pdfPath): void {
                $this->logoStorage->delete($logoPath);
                if ($pdfPath !== null) {
                    Storage::disk((string) config('filesystems.private'))->delete($pdfPath);
                }
            });
        });
    }

    /**
     * Copies the invoice as a new draft dated today, without time entry links and without paid date.
     */
    public function copy(Invoice $source, ?string $reference): Invoice
    {
        return $this->withLogoCleanup(function () use ($source, $reference): Invoice {
            return DB::transaction(function () use ($source, $reference): Invoice {
                $organization = $source->organization;
                $today = Carbon::now()->startOfDay();

                $invoice = $source->replicate([
                    'id',
                    'reference',
                    'status',
                    'date',
                    'due_at',
                    'paid_date',
                    'sent_at',
                    'pdf_path',
                    'seller_logo_path',
                    'created_at',
                    'updated_at',
                ]);
                $invoice->status = InvoiceStatus::Draft;
                $invoice->date = $today;
                $invoice->due_at = $source->due_at !== null
                    ? $today->copy()->addDays((int) $source->date->diffInDays($source->due_at, false))
                    : null;
                $invoice->paid_date = null;
                $invoice->sent_at = null;
                $invoice->pdf_path = null;
                $invoice->seller_logo_path = $this->copyLogo($organization, $source->seller_logo_path);

                $recipientFormat = $source->recipient->reference_format;
                if ($reference !== null) {
                    $this->referenceGenerator->registerUsedReference($organization, $reference, $recipientFormat);
                    $invoice->reference = $reference;
                } else {
                    $invoice->reference = $this->referenceGenerator->allocate($organization, $today, $recipientFormat);
                }
                $this->saveCatchingDuplicateReference($invoice);

                foreach ($source->entries()->orderBy('order_index')->get() as $sourceEntry) {
                    $entry = $sourceEntry->replicate(['id', 'invoice_id', 'created_at', 'updated_at']);
                    $entry->invoice()->associate($invoice);
                    $entry->save();
                }

                $this->calculator->applyTotals($invoice);
                $invoice->save();

                return $invoice;
            });
        });
    }

    /**
     * Loads everything the detailed invoice resource needs.
     */
    public function loadDetails(Invoice $invoice): Invoice
    {
        $invoice->refresh();
        $invoice->load([
            'entries' => function ($query): void {
                /** @var HasMany<InvoiceEntry, Invoice> $query */
                $query->orderBy('order_index')->orderBy('created_at');
            },
            'entries.timeEntryLinks:id,invoice_entry_id,time_entry_id',
            'recipient',
        ]);
        $invoice->recipient->loadResourceAggregates();

        return $invoice;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyContentChanges(Invoice $invoice, array $data, string $timezone): void
    {
        $organization = $invoice->organization;

        if (array_key_exists('invoice_recipient_id', $data)) {
            $invoice->invoice_recipient_id = $this->string($data, 'invoice_recipient_id');
        }
        if (array_key_exists('date', $data)) {
            $invoice->date = Carbon::createFromFormat('Y-m-d', $this->string($data, 'date'))->startOfDay();
        }
        foreach (['billing_period_start', 'billing_period_end'] as $field) {
            if (array_key_exists($field, $data)) {
                $invoice->{$field} = $this->date($data[$field]);
            }
        }
        if (array_key_exists('reference', $data) && $data['reference'] !== null && $data['reference'] !== $invoice->reference) {
            $reference = $this->string($data, 'reference');
            $this->referenceGenerator->registerUsedReference($organization, $reference, $invoice->recipient->reference_format);
            $invoice->reference = $reference;
        }
        if (array_key_exists('layout', $data)) {
            $invoice->layout = InvoiceLayout::from($this->string($data, 'layout'));
        }
        if (array_key_exists('currency', $data)) {
            $invoice->currency = $this->string($data, 'currency');
        }
        foreach (self::SELLER_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $invoice->{$field} = $data[$field];
            }
        }
        if (array_key_exists('seller_logo', $data)) {
            $invoice->seller_logo_path = $data['seller_logo'] === null ? null : $this->storeLogo($organization, $this->string($data, 'seller_logo'));
        }
        foreach (['payment_iban', 'footer', 'payment_terms'] as $field) {
            if (array_key_exists($field, $data)) {
                $invoice->{$field} = $this->nullableString($data, $field);
            }
        }
        if (array_key_exists('tax_rate', $data)) {
            $invoice->tax_rate = $this->int($data, 'tax_rate');
        }
        if (array_key_exists('discount_type', $data)) {
            $invoice->discount_type = InvoiceDiscountType::from($this->string($data, 'discount_type'));
        }
        if (array_key_exists('discount_amount', $data)) {
            $invoice->discount_amount = $this->int($data, 'discount_amount');
        }
        if (array_key_exists('is_eu_reverse_charge', $data)) {
            $invoice->is_eu_reverse_charge = (bool) $data['is_eu_reverse_charge'];
        }

        $nextOrderIndex = null;
        if (array_key_exists('entries', $data)) {
            /** @var array<int, array<string, mixed>> $entries */
            $entries = $data['entries'] ?? [];
            $nextOrderIndex = $this->syncEntries($invoice, $entries);
        }

        if (isset($data['time_entries'])) {
            /** @var array{start: string, end: string, client_id?: string|null, project_ids?: array<string>|null, group?: string|null} $timeEntries */
            $timeEntries = $data['time_entries'];
            if ($invoice->billing_period_start === null && ! array_key_exists('billing_period_start', $data)) {
                $invoice->billing_period_start = $this->date($timeEntries['start']);
            }
            if ($invoice->billing_period_end === null && ! array_key_exists('billing_period_end', $data)) {
                $invoice->billing_period_end = $this->date($timeEntries['end']);
            }
            $nextOrderIndex ??= ((int) $invoice->entries()->max('order_index')) + 1;
            $this->appendLinesFromTimeEntries($invoice, BillableTimeFilter::fromArray($timeEntries, $timezone), $nextOrderIndex);
        }
    }

    /**
     * Replaces the entries of the invoice: entries with an ID are updated, entries without an ID are created and
     * entries that are missing are deleted (which frees their time entries).
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @return int The next free order index
     */
    private function syncEntries(Invoice $invoice, array $entries): int
    {
        // Note: The keys of validated arrays are not necessarily in order
        ksort($entries);
        $existing = $invoice->entries()->get()->keyBy('id');
        $keepIds = [];
        foreach ($entries as $entryData) {
            if (isset($entryData['id'])) {
                $keepIds[] = $entryData['id'];
            }
        }

        // 1. Delete removed entries (their time entry links are deleted via cascade)
        foreach ($existing as $id => $entry) {
            if (! in_array($id, $keepIds, true)) {
                $entry->delete();
            }
        }

        // 2. Remove links that are no longer wanted, before new links are added (time entries can move between lines)
        foreach ($entries as $entryData) {
            if (isset($entryData['id']) && array_key_exists('time_entry_ids', $entryData)) {
                /** @var array<string> $ids */
                $ids = $entryData['time_entry_ids'] ?? [];
                InvoiceEntryTimeEntry::query()
                    ->where('invoice_entry_id', '=', $entryData['id'])
                    ->whereNotIn('time_entry_id', $ids)
                    ->delete();
            }
        }

        // 3. Create/update the entries and add new links
        $orderIndex = 0;
        foreach ($entries as $index => $entryData) {
            $entry = isset($entryData['id']) ? $existing->get($entryData['id']) : null;
            $entry = $this->fillEntry($entry ?? new InvoiceEntry, $invoice, $entryData, $orderIndex++);
            $entry->save();
            if (isset($entryData['time_entry_ids'])) {
                /** @var array<string> $ids */
                $ids = $entryData['time_entry_ids'];
                $this->linkTimeEntries($invoice, $entry, $ids, 'entries.'.$index.'.time_entry_ids');
            }
        }

        return $orderIndex;
    }

    /**
     * @param  array<string, mixed>  $entryData
     */
    private function fillEntry(InvoiceEntry $entry, Invoice $invoice, array $entryData, int $orderIndex): InvoiceEntry
    {
        $entry->invoice()->associate($invoice);
        $entry->name = $this->string($entryData, 'name');
        $entry->description = $this->nullableString($entryData, 'description');
        $entry->unit_price = $this->int($entryData, 'unit_price');
        $entry->quantity = (string) BigDecimal::of($this->numeric($entryData, 'quantity'))->toScale(4, RoundingMode::HalfUp);
        $entry->order_index = $orderIndex;
        if (array_key_exists('project_id', $entryData)) {
            $entry->project_id = $this->nullableString($entryData, 'project_id');
        }
        if (array_key_exists('task_id', $entryData)) {
            $entry->task_id = $this->nullableString($entryData, 'task_id');
        }

        return $entry;
    }

    /**
     * Builds lines from billable time entries and adds them (with time entry links) to the invoice.
     */
    private function appendLinesFromTimeEntries(Invoice $invoice, BillableTimeFilter $filter, int $orderIndex): void
    {
        $result = $this->timeEntryBuilder->build($invoice->organization, $filter, true);
        foreach ($result->lines as $line) {
            $entry = new InvoiceEntry;
            $entry->invoice()->associate($invoice);
            $entry->name = $line->name;
            $entry->description = $line->description;
            $entry->unit_price = $line->unitPrice;
            $entry->quantity = $line->quantity;
            $entry->order_index = $orderIndex++;
            $entry->project_id = $line->projectId;
            $entry->task_id = $line->taskId;
            $entry->save();
            $this->linkTimeEntries($invoice, $entry, $line->timeEntryIds, 'time_entries');
        }
    }

    /**
     * Links time entries to an invoice line. The time entries are locked and their duration and billable rate are snapshotted.
     *
     * @param  array<string>  $timeEntryIds
     *
     * @throws ValidationException
     */
    private function linkTimeEntries(Invoice $invoice, InvoiceEntry $entry, array $timeEntryIds, string $errorKey): void
    {
        $timeEntryIds = array_values(array_unique($timeEntryIds));
        $alreadyLinkedToEntry = InvoiceEntryTimeEntry::query()
            ->where('invoice_entry_id', '=', $entry->getKey())
            ->pluck('time_entry_id')
            ->all();
        $newIds = array_values(array_diff($timeEntryIds, $alreadyLinkedToEntry));
        if (count($newIds) === 0) {
            return;
        }

        $timeEntries = $this->timeEntryBuilder->invoiceableQuery($invoice->organization)
            ->whereIn('id', $newIds)
            ->lockForUpdate()
            ->get();
        if ($timeEntries->count() !== count($newIds)) {
            throw ValidationException::withMessages([
                $errorKey => __('invoicing::validation.time_entry_not_invoiceable'),
            ]);
        }

        if (InvoiceEntryTimeEntry::query()->whereIn('time_entry_id', $newIds)->exists()) {
            throw $this->alreadyInvoicedException($errorKey);
        }

        $now = Carbon::now();
        $rows = $timeEntries->map(function (TimeEntry $timeEntry) use ($invoice, $entry, $now): array {
            assert($timeEntry->end !== null);

            return [
                'id' => (string) Str::uuid(),
                'invoice_entry_id' => $entry->getKey(),
                'invoice_id' => $invoice->getKey(),
                'time_entry_id' => $timeEntry->getKey(),
                'seconds' => (int) abs($timeEntry->end->getTimestamp() - $timeEntry->start->getTimestamp()),
                'billable_rate' => $timeEntry->billable_rate,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        })->all();

        try {
            InvoiceEntryTimeEntry::query()->insert($rows);
        } catch (UniqueConstraintViolationException) {
            throw $this->alreadyInvoicedException($errorKey);
        }
    }

    private function alreadyInvoicedException(string $errorKey): ValidationException
    {
        return ValidationException::withMessages([
            $errorKey => __('invoicing::validation.time_entries_already_invoiced'),
        ]);
    }

    private function applyStatusTransition(Invoice $invoice, InvoiceStatus $from, InvoiceStatus $to): void
    {
        $invoice->status = $to;

        if ($to === InvoiceStatus::Sent) {
            $invoice->sent_at = Carbon::now();
        }
        if ($to === InvoiceStatus::Paid && $invoice->paid_date === null) {
            $invoice->paid_date = Carbon::now()->startOfDay();
        }
        if ($from === InvoiceStatus::Paid && $to !== InvoiceStatus::Paid) {
            $invoice->paid_date = null;
        }
        if ($to === InvoiceStatus::Cancelled) {
            // Cancelling an invoice frees its time entries, so that they can be invoiced again
            InvoiceEntryTimeEntry::query()->where('invoice_id', '=', $invoice->getKey())->delete();
        }
    }

    /**
     * Checks whether the input changes content of the invoice, that can only be changed while it is a draft.
     * Fields that are sent with their current value are not considered a change, so that clients can send the whole invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public function hasContentChanges(Invoice $invoice, array $data): bool
    {
        foreach ($data as $field => $value) {
            if (in_array($field, Invoice::FIELDS_EDITABLE_AFTER_DRAFT, true)) {
                continue;
            }
            if ($field === 'time_entries') {
                if ($value !== null) {
                    return true;
                }

                continue;
            }
            if ($field === 'entries') {
                /** @var array<int, array<string, mixed>>|null $value */
                if ($this->entriesChanged($invoice, $value ?? [])) {
                    return true;
                }

                continue;
            }
            if ($field === 'seller_logo') {
                if ($value !== null || $invoice->seller_logo_path !== null) {
                    return true;
                }

                continue;
            }

            $current = $invoice->getAttribute($field);
            if (in_array($field, self::DATE_FIELDS, true)) {
                $current = $current instanceof CarbonInterface ? $current->format('Y-m-d') : null;
            } elseif ($current instanceof \BackedEnum) {
                $current = $current->value;
            }
            if ($field === 'is_eu_reverse_charge') {
                $value = (bool) $value;
            }
            if (in_array($field, ['tax_rate', 'discount_amount'], true) && $value !== null) {
                $value = (int) $value;
            }
            if (in_array($field, self::NULLABLE_TEXT_FIELDS, true) || in_array($field, self::SELLER_FIELDS, true)) {
                $value = $value === '' ? null : $value;
                $current = $current === '' ? null : $current;
            }
            if ($value !== $current) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function entriesChanged(Invoice $invoice, array $entries): bool
    {
        $current = $invoice->entries()->orderBy('order_index')->orderBy('created_at')->get()->values();
        if ($current->count() !== count($entries)) {
            return true;
        }
        ksort($entries);
        foreach (array_values($entries) as $index => $entryData) {
            /** @var InvoiceEntry $entry */
            $entry = $current->get($index);
            if (! isset($entryData['id']) || $entryData['id'] !== $entry->getKey()) {
                return true;
            }
            if (($entryData['name'] ?? null) !== $entry->name
                || ($entryData['description'] ?? null) !== $entry->description
                || (int) ($entryData['unit_price'] ?? 0) !== $entry->unit_price
                || ! BigDecimal::of($this->numeric($entryData, 'quantity'))->isEqualTo($entry->quantity)) {
                return true;
            }
            if (isset($entryData['time_entry_ids'])) {
                /** @var array<string> $ids */
                $ids = $entryData['time_entry_ids'];
                $linked = $entry->timeEntryLinks()->pluck('time_entry_id')->all();
                sort($ids);
                sort($linked);
                if ($ids !== $linked) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @throws ValidationException
     */
    private function applyTotals(Invoice $invoice): void
    {
        try {
            $this->calculator->applyTotals($invoice);
        } catch (MathException) {
            throw ValidationException::withMessages([
                'entries' => __('invoicing::validation.total_too_large'),
            ]);
        }
    }

    private function invalidatePdf(Invoice $invoice): void
    {
        if ($invoice->pdf_path === null) {
            return;
        }
        $pdfPath = $invoice->pdf_path;
        $invoice->pdf_path = null;
        DB::afterCommit(fn () => Storage::disk((string) config('filesystems.private'))->delete($pdfPath));
    }

    private function saveCatchingDuplicateReference(Invoice $invoice): void
    {
        try {
            DB::transaction(fn () => $invoice->save());
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'invoices_organization_id_reference_unique')) {
                throw ValidationException::withMessages([
                    'reference' => __('invoicing::validation.reference_already_exists'),
                ]);
            }
            throw $exception;
        }
    }

    private function storeLogo(Organization $organization, string $base64): string
    {
        $path = $this->logoStorage->storeBase64($organization->getKey(), $base64);
        $this->storedLogos[] = $path;

        return $path;
    }

    private function copyLogo(Organization $organization, ?string $path): ?string
    {
        $newPath = $this->logoStorage->copy($organization->getKey(), $path);
        if ($newPath !== null) {
            $this->storedLogos[] = $newPath;
        }

        return $newPath;
    }

    /**
     * Removes logos that were stored by a failed operation.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withLogoCleanup(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            foreach ($this->storedLogos as $path) {
                $this->logoStorage->delete($path);
            }
            throw $exception;
        } finally {
            $this->storedLogos = [];
        }
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value)) {
            throw new \LogicException('Date must be a string');
        }

        return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value)) {
            throw new \LogicException('Expected string for '.$key);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw new \LogicException('Expected string for '.$key);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            throw new \LogicException('Expected integer for '.$key);
        }

        return (int) $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function numeric(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (! is_numeric($value)) {
            throw new \LogicException('Expected number for '.$key);
        }

        return (string) $value;
    }
}
