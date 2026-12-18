<?php

declare(strict_types=1);

namespace Tests\Unit\Invoices\Domain;

use Modules\Invoices\Domain\Exception\InvalidInvoiceStatusTransition;
use Modules\Invoices\Domain\InvoiceStatus;
use Modules\Invoices\Domain\InvoiceStatusMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvoiceStatusMachine::class)]
#[CoversClass(InvalidInvoiceStatusTransition::class)]
final class InvoiceStatusMachineTest extends TestCase
{
    /**
     * @return iterable<string, array{InvoiceStatus, InvoiceStatus, bool}>
     */
    public static function transitionMatrix(): iterable
    {
        yield 'draft to draft' => [InvoiceStatus::Draft, InvoiceStatus::Draft, false];
        yield 'draft to sending' => [InvoiceStatus::Draft, InvoiceStatus::Sending, true];
        yield 'draft to sent-to-client' => [InvoiceStatus::Draft, InvoiceStatus::SentToClient, false];
        yield 'sending to draft' => [InvoiceStatus::Sending, InvoiceStatus::Draft, false];
        yield 'sending to sending' => [InvoiceStatus::Sending, InvoiceStatus::Sending, false];
        yield 'sending to sent-to-client' => [InvoiceStatus::Sending, InvoiceStatus::SentToClient, true];
        yield 'sent-to-client to draft' => [InvoiceStatus::SentToClient, InvoiceStatus::Draft, false];
        yield 'sent-to-client to sending' => [InvoiceStatus::SentToClient, InvoiceStatus::Sending, false];
        yield 'sent-to-client to sent-to-client' => [InvoiceStatus::SentToClient, InvoiceStatus::SentToClient, false];
    }

    /**
     * @return iterable<string, array{InvoiceStatus, list<InvoiceStatus>}>
     */
    public static function allowedTransitions(): iterable
    {
        yield 'draft' => [InvoiceStatus::Draft, [InvoiceStatus::Sending]];
        yield 'sending' => [InvoiceStatus::Sending, [InvoiceStatus::SentToClient]];
        yield 'sent-to-client is final' => [InvoiceStatus::SentToClient, []];
    }

    #[Test]
    #[DataProvider('transitionMatrix')]
    public function canTransitionFollowsTheTable(InvoiceStatus $from, InvoiceStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, InvoiceStatusMachine::canTransition($from, $to));
    }

    #[Test]
    #[DataProvider('transitionMatrix')]
    public function transitionReturnsTheTargetOrThrows(InvoiceStatus $from, InvoiceStatus $to, bool $allowed): void
    {
        if ($allowed) {
            $this->assertSame($to, InvoiceStatusMachine::transition($from, $to));

            return;
        }

        try {
            (void) InvoiceStatusMachine::transition($from, $to);
            $this->fail('Expected InvalidInvoiceStatusTransition.');
        } catch (InvalidInvoiceStatusTransition $exception) {
            $this->assertSame($from, $exception->from);
            $this->assertSame($to, $exception->to);
            $this->assertSame(sprintf('An invoice in "%s" status cannot move to "%s" status.', $from->value, $to->value), $exception->getMessage());
        }
    }

    /**
     * @param list<InvoiceStatus> $expected
     */
    #[Test]
    #[DataProvider('allowedTransitions')]
    public function itListsAllowedTransitions(InvoiceStatus $from, array $expected): void
    {
        $this->assertSame($expected, InvoiceStatusMachine::allowedTransitionsFrom($from));
    }

    #[Test]
    public function theMatrixCoversEveryPairOfStatuses(): void
    {
        $pairs = array_map(
            static fn(array $case): string => $case[0]->value . '>' . $case[1]->value,
            iterator_to_array(self::transitionMatrix(), false),
        );

        $this->assertCount(count(InvoiceStatus::cases()) ** 2, array_unique($pairs));
    }
}
