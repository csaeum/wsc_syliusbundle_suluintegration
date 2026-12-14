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

namespace WSC\SyliusSuluIntegrationBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use WSC\SyliusSuluIntegrationBundle\Handover\HandoverKeyService;

/**
 * Räumt benutzte und abgelaufene Übergabe-Schlüssel auf (für den Cron-Aufruf).
 */
#[AsCommand(name: 'wsc:sulu:purge-handover-keys', description: 'Delete used and expired handover keys')]
final class PurgeHandoverKeysCommand extends Command
{
    public function __construct(private readonly HandoverKeyService $service)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('%d handover key(s) deleted.', $this->service->purge()));

        return Command::SUCCESS;
    }
}
