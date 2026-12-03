<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Tests\Unit\Service;

use App\Models\Organization;
use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceReferenceCounter;
use Extensions\Invoicing\App\Models\InvoiceSetting;
use Extensions\Invoicing\App\Service\InvoiceReferenceGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCaseWithDatabase;

#[CoversClass(InvoiceReferenceGenerator::class)]
class InvoiceReferenceGeneratorTest extends TestCaseWithDatabase
{
    private InvoiceReferenceGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = app(InvoiceReferenceGenerator::class);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function formatProvider(): array
    {
        return [
            'default' => ['{YYYY}-{SEQ:4}', true],
            'prefix and two digit year' => ['RE{YY}/{SEQ:3}', true],
            'sequence without padding' => ['{YYYY}-{SEQ}', true],
            'missing sequence' => ['{YYYY}', false],
            'missing year' => ['INV-{SEQ:4}', false],
            'two sequences' => ['{YYYY}-{SEQ:2}-{SEQ:2}', false],
            'unknown placeholder' => ['{YYYY}-{MM}-{SEQ:4}', false],
            'padding too large' => ['{YYYY}-{SEQ:13}', false],
        ];
    }

    #[DataProvider('formatProvider')]
    public function test_is_valid_format(string $format, bool $valid): void
    {
        $this->assertSame($valid, InvoiceReferenceGenerator::isValidFormat($format));
    }

    public function test_format_and_parse_are_inverse(): void
    {
        $this->assertSame('2026-0007', $this->generator->format('{YYYY}-{SEQ:4}', 2026, 7));
        $this->assertSame('RE26/12345', $this->generator->format('RE{YY}/{SEQ:3}', 2026, 12345));
        $this->assertSame(['year' => 2026, 'number' => 7], $this->generator->parse('{YYYY}-{SEQ:4}', '2026-0007'));
        $this->assertSame(['year' => 2026, 'number' => 12345], $this->generator->parse('RE{YY}/{SEQ:3}', 'RE26/12345'));
        $this->assertNull($this->generator->parse('{YYYY}-{SEQ:4}', 'CUSTOM-1'));
        $this->assertNull($this->generator->parse('{YYYY}-{SEQ:4}', '2026-01'));
    }

    public function test_allocate_creates_counter_and_allocates_unique_sequential_references_per_year(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();

        // Act
        $references = DB::transaction(fn (): array => [
            $this->generator->allocate($organization, Carbon::create(2026, 1, 1)),
            $this->generator->allocate($organization, Carbon::create(2026, 6, 1)),
            $this->generator->allocate($organization, Carbon::create(2027, 1, 1)),
            $this->generator->allocate($otherOrganization, Carbon::create(2026, 1, 1)),
        ]);

        // Assert
        $this->assertSame(['2026-0001', '2026-0002', '2027-0001', '2026-0001'], $references);
        $this->assertSame(2, InvoiceReferenceCounter::query()->whereBelongsTo($organization, 'organization')->where('year', 2026)->value('last_number'));
    }

    public function test_allocate_locks_the_counter_row(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        $this->enableQueryLog();

        // Act
        DB::transaction(fn () => $this->generator->allocate($organization, Carbon::create(2026, 1, 1)));

        // Assert
        $lockQueries = array_filter($this->getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'invoice_reference_counters') && str_contains($query['query'], 'for update'));
        $this->assertCount(1, $lockQueries);
    }

    public function test_allocate_skips_references_that_already_exist(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        Invoice::factory()->forOrganization($organization)->create(['reference' => '2026-0001']);
        Invoice::factory()->forOrganization($organization)->create(['reference' => '2026-0002']);

        // Act
        $reference = DB::transaction(fn () => $this->generator->allocate($organization, Carbon::create(2026, 3, 1)));

        // Assert
        $this->assertSame('2026-0003', $reference);
        $this->assertSame('2026-0004', $this->generator->peek($organization, Carbon::create(2026, 3, 1)));
    }

    public function test_allocate_uses_the_format_of_the_settings(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        InvoiceSetting::factory()->forOrganization($organization)->create(['reference_format' => 'INV-{YYYY}-{SEQ:6}']);

        // Act
        $reference = DB::transaction(fn () => $this->generator->allocate($organization, Carbon::create(2026, 3, 1)));

        // Assert
        $this->assertSame('INV-2026-000001', $reference);
    }

    public function test_register_used_reference_only_advances_the_counter(): void
    {
        // Arrange
        $organization = Organization::factory()->create();

        // Act
        DB::transaction(function () use ($organization): void {
            $this->generator->registerUsedReference($organization, '2026-0010');
            $this->generator->registerUsedReference($organization, '2026-0005');
            $this->generator->registerUsedReference($organization, 'CUSTOM');
        });

        // Assert
        $this->assertSame('2026-0011', $this->generator->peek($organization, Carbon::create(2026, 1, 1)));
    }

    public function test_release_reference_gives_back_only_the_latest_number(): void
    {
        // Arrange
        $organization = Organization::factory()->create();
        DB::transaction(function () use ($organization): void {
            $this->generator->allocate($organization, Carbon::create(2026, 1, 1));
            $this->generator->allocate($organization, Carbon::create(2026, 1, 1));
        });

        // Act
        DB::transaction(function () use ($organization): void {
            $this->generator->releaseReference($organization, '2026-0001');
        });
        $afterReleasingOld = $this->generator->peek($organization, Carbon::create(2026, 1, 1));
        DB::transaction(function () use ($organization): void {
            $this->generator->releaseReference($organization, '2026-0002');
        });
        $afterReleasingLatest = $this->generator->peek($organization, Carbon::create(2026, 1, 1));

        // Assert
        $this->assertSame('2026-0003', $afterReleasingOld);
        $this->assertSame('2026-0002', $afterReleasingLatest);
    }
}
