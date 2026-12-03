<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Exceptions\Api;

use App\Exceptions\Api\EntityStillInUseApiException;
use Override;

/**
 * Core "entity still in use" exception (same key and response), with entity names translated by the extension,
 * since the core translation file does not know the invoicing entities.
 */
class InvoiceRecipientStillInUseApiException extends EntityStillInUseApiException
{
    public function __construct()
    {
        parent::__construct('invoice_recipient', 'invoice');
    }

    /**
     * Get the translated message for the exception.
     */
    #[Override]
    public function getTranslatedMessage(): string
    {
        return __('exceptions.api.'.$this->getKey(), [
            'modelToDelete' => __('invoicing::validation.entities.invoice_recipient'),
            'modelInUse' => __('invoicing::validation.entities.invoice'),
        ]);
    }
}
