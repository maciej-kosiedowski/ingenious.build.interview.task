<?php

declare(strict_types=1);

namespace Modules\Invoices\Infrastructure\Providers;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Modules\Invoices\Application\CreateInvoice\CreateInvoiceHandler;
use Modules\Invoices\Application\Document\InvoiceDocumentRenderer;
use Modules\Invoices\Application\Money\MoneyFormatter;
use Modules\Invoices\Application\Notification\InvoiceNotifier;
use Modules\Invoices\Application\Notification\NotificationOutbox;
use Modules\Invoices\Application\Notification\NotificationRelayTrigger;
use Modules\Invoices\Application\Security\AccessDenied;
use Modules\Invoices\Application\Security\InvoiceAccessPolicy;
use Modules\Invoices\Domain\Exception\InvoiceDomainException;
use Modules\Invoices\Domain\InvoiceRepository;
use Modules\Invoices\Infrastructure\Console\RelayInvoiceNotificationsCommand;
use Modules\Invoices\Infrastructure\Console\RetryFailedInvoiceNotificationsCommand;
use Modules\Invoices\Infrastructure\Money\IntlMoneyFormatter;
use Modules\Invoices\Infrastructure\Money\Market;
use Modules\Invoices\Infrastructure\Notification\NotificationsModuleInvoiceNotifier;
use Modules\Invoices\Infrastructure\Notification\QueueNotificationRelayTrigger;
use Modules\Invoices\Infrastructure\Notification\WebhookDeliveredListener;
use Modules\Invoices\Infrastructure\Pdf\DompdfInvoiceDocumentRenderer;
use Modules\Invoices\Infrastructure\Pdf\InvoiceHtmlTemplate;
use Modules\Invoices\Infrastructure\Persistence\DatabaseInvoiceRepository;
use Modules\Invoices\Infrastructure\Persistence\DatabaseNotificationOutbox;
use Modules\Invoices\Infrastructure\Security\AllowAllInvoiceAccessPolicy;
use Modules\Invoices\Presentation\Http\InvoiceExceptionRenderer;
use Modules\Notifications\Api\Events\WebhookDeliveredEvent;
use Money\Currency;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * Composition root of the Invoices module: binds every port to its adapter explicitly.
 */
final class InvoicesServiceProvider extends ServiceProvider
{
    public const string RATE_LIMITER = 'invoices';

    public const int REQUESTS_PER_MINUTE = 120;

    /**
     * @var array<class-string, class-string>
     */
    public array $singletons = [
        InvoiceRepository::class => DatabaseInvoiceRepository::class,
        NotificationOutbox::class => DatabaseNotificationOutbox::class,
        InvoiceNotifier::class => NotificationsModuleInvoiceNotifier::class,
        NotificationRelayTrigger::class => QueueNotificationRelayTrigger::class,
        InvoiceAccessPolicy::class => AllowAllInvoiceAccessPolicy::class,
        MoneyFormatter::class => IntlMoneyFormatter::class,
    ];

    #[\Override]
    public function register(): void
    {
        $this->app->singleton(
            Market::class,
            static function(Application $app): Market {
                $locale = $app->make(Config::class)->get('app.locale');

                return Market::fromLocale(is_string($locale) ? $locale : '');
            },
        );

        $this->app->singletonIf(ClockInterface::class, NativeClock::class);

        $this->app->when(CreateInvoiceHandler::class)
            ->needs(Currency::class)
            ->give(static fn(Application $app): Currency => $app->make(Market::class)->currency);

        $this->app->singleton(
            InvoiceDocumentRenderer::class,
            static fn(Application $app): DompdfInvoiceDocumentRenderer => new DompdfInvoiceDocumentRenderer(
                $app->make(InvoiceHtmlTemplate::class),
                $app->storagePath('framework/cache/dompdf'),
            ),
        );
    }

    public function boot(Events $events, ExceptionHandler $exceptions, RateLimiter $rateLimiter): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Persistence/Migrations');

        $rateLimiter->for(
            self::RATE_LIMITER,
            static fn(Request $request): Limit => Limit::perMinute(self::REQUESTS_PER_MINUTE)->by((string) $request->ip()),
        );

        $events->listen(WebhookDeliveredEvent::class, [WebhookDeliveredListener::class, 'handle']);

        if ($exceptions instanceof Handler) {
            $exceptions->dontReport([InvoiceDomainException::class, AccessDenied::class]);
            $exceptions->renderable(
                static fn(InvoiceDomainException|AccessDenied $exception): JsonResponse => new InvoiceExceptionRenderer()->render($exception),
            );
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                RelayInvoiceNotificationsCommand::class,
                RetryFailedInvoiceNotificationsCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, static function(Schedule $schedule): void {
            $schedule->command(RelayInvoiceNotificationsCommand::class)->everyMinute()->withoutOverlapping();
        });
    }
}
