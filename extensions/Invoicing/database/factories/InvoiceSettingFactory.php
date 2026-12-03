<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Database\Factories;

use App\Models\Organization;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceSetting>
 */
class InvoiceSettingFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<InvoiceSetting>
     */
    protected $model = InvoiceSetting::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'seller_name' => $this->faker->company(),
            'seller_vatin' => 'ATU'.$this->faker->numerify('########'),
            'seller_address_line_1' => $this->faker->streetAddress(),
            'seller_address_line_2' => null,
            'seller_address_line_3' => null,
            'seller_address_post_code' => $this->faker->postcode(),
            'seller_address_city' => $this->faker->city(),
            'seller_address_country' => 'AT',
            'seller_phone' => $this->faker->phoneNumber(),
            'seller_email' => $this->faker->companyEmail(),
            'footer_default' => null,
            'notes_default' => null,
            'tax_rate_default' => null,
            'e_invoicing_enabled' => false,
            'logo_path' => null,
            'payment_iban_default' => null,
            'payment_terms_default' => null,
            'due_days_default' => null,
            'reference_format' => '{YYYY}-{SEQ:4}',
        ];
    }

    public function forOrganization(Organization $organization): self
    {
        return $this->state(fn (array $attributes): array => [
            'organization_id' => $organization->getKey(),
        ]);
    }
}
