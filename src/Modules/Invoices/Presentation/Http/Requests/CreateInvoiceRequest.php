<?php

declare(strict_types=1);

namespace Modules\Invoices\Presentation\Http\Requests;

use Modules\Invoices\Application\CreateInvoice\CreateInvoice;
use Modules\Invoices\Application\CreateInvoice\ProductLineInput;
use Modules\Invoices\Domain\Customer\CustomerName;
use Modules\Invoices\Domain\Customer\EmailAddress;
use Modules\Invoices\Domain\ProductLine\ProductLines;
use Modules\Invoices\Domain\ProductLine\ProductName;

/**
 * Body of `POST /api/invoices`.
 *
 * Rules reuse the limits and patterns of the domain value objects, so the API and the domain never disagree.
 * Names are normalized to Unicode NFC before validation, as the domain does, so length limits count the same
 * characters. The `filter` email style is the `FILTER_VALIDATE_EMAIL` check that `EmailAddress` uses.
 * Amounts are integers in minor units; `integer:strict` rejects strings, floats and booleans.
 */
final class CreateInvoiceRequest extends InvoiceRequest
{
    private static function productLine(mixed $line): ProductLineInput
    {
        if (! is_array($line)) {
            throw new \UnexpectedValueException('A validated product line must be an array.');
        }

        return new ProductLineInput(
            self::stringValue($line, 'product_name'),
            self::intValue($line, 'quantity'),
            self::intValue($line, 'unit_price'),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function stringValue(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : throw new \UnexpectedValueException($key . ' must be a string.');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function intValue(array $data, string $key): int
    {
        return is_int($data[$key] ?? null) ? $data[$key] : throw new \UnexpectedValueException($key . ' must be an integer.');
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<mixed>
     */
    private static function listValue(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) && array_is_list($value) ? $value : throw new \UnexpectedValueException($key . ' must be a list.');
    }

    private static function normalized(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);

        return is_string($normalized) ? $normalized : $value;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['prohibited'],
            'customer_name' => ['bail', 'required', 'string', 'max:' . CustomerName::MAX_LENGTH, 'regex:' . CustomerName::PATTERN],
            'customer_email' => ['bail', 'required', 'string', 'max:' . EmailAddress::MAX_LENGTH, 'email:rfc,strict,filter'],
            'customer_id' => ['bail', 'nullable', 'string', 'uuid'],
            'product_lines' => ['present', 'array', 'list', 'max:' . ProductLines::MAX_LINES],
            'product_lines.*' => ['required', 'array:product_name,quantity,unit_price'],
            'product_lines.*.product_name' => ['bail', 'required', 'string', 'max:' . ProductName::MAX_LENGTH, 'regex:' . ProductName::PATTERN],
            'product_lines.*.quantity' => ['bail', 'required', 'integer:strict', 'min:1'],
            'product_lines.*.unit_price' => ['bail', 'required', 'integer:strict', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function messages(): array
    {
        return [
            'status.prohibited' => 'Invoices are always created in draft status.',
            'customer_name.regex' => 'The customer name may contain letters, digits, spaces and . , \' ’ & ( ) - / only.',
            'product_lines.*.product_name.regex' => 'The product name contains characters that are not allowed.',
            'product_lines.*.quantity.integer' => 'The quantity must be an integer.',
            'product_lines.*.unit_price.integer' => 'The unit price must be an integer amount in minor units (cents).',
        ];
    }

    public function toCommand(): CreateInvoice
    {
        $data = $this->validated();

        return new CreateInvoice(
            actor: $this->actor(),
            customerName: self::stringValue($data, 'customer_name'),
            customerEmail: self::stringValue($data, 'customer_email'),
            customerId: isset($data['customer_id']) ? self::stringValue($data, 'customer_id') : null,
            productLines: array_map(self::productLine(...), self::listValue($data, 'product_lines')),
        );
    }

    #[\Override]
    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('customer_name')) {
            $normalized['customer_name'] = self::normalized($this->input('customer_name'));
        }

        $lines = $this->input('product_lines');

        if (is_array($lines)) {
            $normalized['product_lines'] = array_map(
                static fn(mixed $line): mixed => is_array($line) && array_key_exists('product_name', $line)
                    ? ['product_name' => self::normalized($line['product_name'])] + $line
                    : $line,
                $lines,
            );
        }

        $this->merge($normalized);
    }
}
