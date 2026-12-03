<?php

declare(strict_types=1);

return [
    'name' => 'Invoicing',

    /*
     * Default reference format for new organizations.
     * Supported placeholders: {YYYY} (four digit year), {YY} (two digit year), {SEQ:n} (sequence, zero padded to n digits).
     * The sequence is reset every year.
     */
    'reference_format_default' => '{YYYY}-{SEQ:4}',

    /*
     * Validity of the temporary download links of rendered invoice PDFs in minutes.
     */
    'download_link_expiration_minutes' => 5,
];
