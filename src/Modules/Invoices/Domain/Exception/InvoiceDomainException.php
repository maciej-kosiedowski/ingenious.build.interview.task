<?php

declare(strict_types=1);

namespace Modules\Invoices\Domain\Exception;

/**
 * Base type for every rule violation raised by the Invoices domain.
 */
abstract class InvoiceDomainException extends \DomainException {}
