<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Invoices\Application\Security\Actor;

/**
 * Base for invoice requests: validation and the mapping to an application command or query.
 *
 * Authorization runs in the use cases through the InvoiceAccessPolicy port, because it needs the
 * loaded invoice. That is why `authorize()` always allows the request.
 */
abstract class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function actor(): Actor
    {
        $user = ($this->getUserResolver())();
        $identifier = $user instanceof Authenticatable ? $user->getAuthIdentifier() : null;

        return is_int($identifier) || (is_string($identifier) && $identifier !== '')
            ? Actor::user((string) $identifier)
            : Actor::anonymous();
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function validationData(): array
    {
        return [...$this->all(), ...$this->routeParameters()];
    }

    protected function routeString(string $parameter): string
    {
        $value = $this->routeParameters()[$parameter] ?? null;

        if (! is_string($value)) {
            throw new \UnexpectedValueException(sprintf('Route parameter "%s" is missing.', $parameter));
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function routeParameters(): array
    {
        return $this->route()?->parameters() ?? [];
    }
}
