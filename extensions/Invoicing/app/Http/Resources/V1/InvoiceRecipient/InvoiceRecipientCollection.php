<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Http\Resources\V1\InvoiceRecipient;

use Illuminate\Http\Resources\Json\ResourceCollection;

class InvoiceRecipientCollection extends ResourceCollection
{
    /**
     * The resource that this resource collects.
     *
     * @var string
     */
    public $collects = InvoiceRecipientResource::class;
}
