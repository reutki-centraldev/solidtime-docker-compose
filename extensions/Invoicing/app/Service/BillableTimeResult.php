<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

readonly class BillableTimeResult
{
    /**
     * @param  array<BillableTimeLine>  $lines
     * @param  array<array{key: string, message: string, time_entry_ids: array<string>}>  $warnings
     */
    public function __construct(
        public array $lines,
        public int $totalSeconds,
        public array $warnings,
    ) {}
}
