<?php

namespace App\Modules\Sales\Tax;

final class TaxTransportException extends \RuntimeException
{
    public function __construct(public readonly bool $submissionMayHaveOccurred = false, public readonly ?int $httpStatus = null)
    {
        parent::__construct($submissionMayHaveOccurred ? 'Tax submission outcome is uncertain; inquire before any further submission.' : 'Tax service request failed.');
    }
}
