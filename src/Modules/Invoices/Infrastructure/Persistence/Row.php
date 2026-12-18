<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Persistence;

/**
 * Typed reader for one database row returned by the query builder.
 */
final readonly class Row
{
    public const string DATE_FORMAT = 'Y-m-d H:i:s.u';

    /**
     * @param array<string, mixed> $values
     */
    private function __construct(
        private array $values,
    ) {}

    public static function from(object $row): self
    {
        return new self(get_object_vars($row));
    }

    public static function formatDate(\DateTimeInterface $date): string
    {
        return \DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format(self::DATE_FORMAT);
    }

    public function string(string $column): string
    {
        $value = $this->values[$column] ?? null;

        if (! is_string($value)) {
            throw new \UnexpectedValueException(sprintf('Column "%s" is not a string.', $column));
        }

        return $value;
    }

    /**
     * @return non-empty-string
     */
    public function nonEmptyString(string $column): string
    {
        $value = $this->string($column);

        if ($value === '') {
            throw new \UnexpectedValueException(sprintf('Column "%s" is empty.', $column));
        }

        return $value;
    }

    public function nullableString(string $column): ?string
    {
        return ($this->values[$column] ?? null) === null ? null : $this->string($column);
    }

    public function int(string $column): int
    {
        $value = $this->values[$column] ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            $int = filter_var($value, FILTER_VALIDATE_INT);

            if (is_int($int)) {
                return $int;
            }
        }

        throw new \UnexpectedValueException(sprintf('Column "%s" is not an integer in the PHP range.', $column));
    }

    public function date(string $column): \DateTimeImmutable
    {
        $value = $this->string($column);
        $utc = new \DateTimeZone('UTC');
        $date = \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $value, $utc);

        if ($date === false) {
            $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, $utc);
        }

        if ($date === false) {
            throw new \UnexpectedValueException(sprintf('Column "%s" is not a date.', $column));
        }

        return $date;
    }
}
