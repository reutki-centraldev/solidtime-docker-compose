<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

use App\Exceptions\Api\ApiException;
use Override;

/**
 * Base class for the API exceptions of the invoicing extension.
 * The messages are translated from the extension's own translation namespace.
 */
abstract class InvoicingApiException extends ApiException
{
    /**
     * Get the translated message for the exception.
     */
    #[Override]
    public function getTranslatedMessage(): string
    {
        return __('invoicing::exceptions.api.'.$this->getKey());
    }
}
