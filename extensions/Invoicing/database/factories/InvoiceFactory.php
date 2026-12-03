<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Database\Factories;

use App\Models\Organization;
use Extensions\Invoicing\App\Enums\InvoiceDiscountType;
use Extensions\Invoicing\App\Enums\InvoiceStatus;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Invoice>
     */
    protected $model = Invoice::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'invoice_recipient_id' => fn (array $attributes) => InvoiceRecipient::factory()->state([
                'organization_id' => $attributes['organization_id'],
            ]),
            'reference' => 'TEST-'.Str::upper(Str::random(10)),
            'status' => InvoiceStatus::Draft,
            'date' => $this->faker->date(),
            'due_at' => null,
            'paid_date' => null,
            'billing_period_start' => null,
            'billing_period_end' => null,
            'seller_name' => $this->faker->company(),
            'seller_vatin' => null,
            'seller_address_line_1' => $this->faker->streetAddress(),
            'seller_address_line_2' => null,
            'seller_address_line_3' => null,
            'seller_address_post_code' => $this->faker->postcode(),
            'seller_address_city' => $this->faker->city(),
            'seller_address_country' => 'AT',
            'seller_phone' => null,
            'seller_email' => null,
            'seller_logo_path' => null,
            'currency' => 'EUR',
            'payment_iban' => null,
            'tax_rate' => 0,
            'discount_type' => InvoiceDiscountType::Fixed,
            'discount_amount' => 0,
            'footer' => null,
            'notes' => null,
            'payment_terms' => null,
            'is_eu_reverse_charge' => false,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 0,
            'sent_at' => null,
            'pdf_path' => null,
        ];
    }

    public function forOrganization(Organization $organization): self
    {
        return $this->state(fn (array $attributes): array => [
            'organization_id' => $organization->getKey(),
        ]);
    }

    public function forRecipient(InvoiceRecipient $recipient): self
    {
        return $this->state(fn (array $attributes): array => [
            'organization_id' => $recipient->organization_id,
            'invoice_recipient_id' => $recipient->getKey(),
        ]);
    }

    public function status(InvoiceStatus $status): self
    {
        return $this->state(fn (array $attributes): array => [
            'status' => $status,
            'sent_at' => $status === InvoiceStatus::Draft ? null : now(),
            'paid_date' => $status === InvoiceStatus::Paid ? now()->toDateString() : null,
        ]);
    }

    public function sent(): self
    {
        return $this->status(InvoiceStatus::Sent);
    }

    public function paid(): self
    {
        return $this->status(InvoiceStatus::Paid);
    }

    public function cancelled(): self
    {
        return $this->status(InvoiceStatus::Cancelled);
    }

    public function randomCreatedAt(): self
    {
        return $this->state(fn (array $attributes): array => [
            'created_at' => $this->faker->dateTimeBetween('-1 day', 'now'),
        ]);
    }
}
