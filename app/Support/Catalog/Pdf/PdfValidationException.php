<?php

namespace App\Support\Catalog\Pdf;

use RuntimeException;

/** A rendered PDF that must not be published. `reason` is a stable code; no PDF bytes in the message. */
class PdfValidationException extends RuntimeException
{
    public const EMPTY = 'pdf_empty';

    public const TOO_LARGE = 'pdf_too_large';

    public const NOT_A_PDF = 'pdf_bad_signature';

    public const TRUNCATED = 'pdf_truncated';

    public const MALFORMED = 'pdf_malformed';

    public const ENCRYPTED = 'pdf_encrypted';

    /** A structure the parser does not support (compressed cross-reference / object streams). */
    public const UNSUPPORTED = 'pdf_unsupported_structure';

    public const PAGE_COUNT = 'pdf_page_count_mismatch';

    public const PAGE_SIZE = 'pdf_page_size_not_a4';

    public const VALIDATOR_UNAVAILABLE = 'pdf_validator_unavailable';

    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct('Catalog PDF rejected: '.$reason.($detail !== '' ? " ({$detail})" : ''));
    }
}
