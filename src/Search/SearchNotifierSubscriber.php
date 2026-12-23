<?php

/*
 * This file is part of WSC_SyliusBundle_SuluIntegration.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

declare(strict_types=1);

namespace WSC\SyliusSuluIntegrationBundle\Search;

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;

/**
 * Löst die Suchmeldung aus, wenn die Arbeit getan ist (#8): nach der Antwort an den Browser, nach einem
 * Konsolenbefehl und nach jeder Nachricht eines Messenger-Workers. Dadurch wartet der Redakteur nie auf die Suche,
 * und mehrere Änderungen eines Vorgangs ergeben eine Meldung.
 */
final class SearchNotifierSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly SearchNotifier $notifier)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => 'flush',
            ConsoleEvents::TERMINATE => 'flush',
            WorkerMessageHandledEvent::class => 'flush',
            WorkerMessageFailedEvent::class => 'flush',
        ];
    }

    public function flush(): void
    {
        $this->notifier->flush();
    }
}
