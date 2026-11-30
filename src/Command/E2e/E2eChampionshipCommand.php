<?php

namespace App\Command\E2e;

use App\E2e\E2eChampionship;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * E2E: a pilóta-VB tároló és a fájlos RapidAPI állapota (App\E2e\E2eChampionship), illetve a RapidAPI-hívások
 * naplója. Az utolsó kimeneti sor JSON (a CodeceptJS E2eHelper ezt olvassa).
 *   app:e2e:championship store <default|empty|legacy|readonly>
 *   app:e2e:championship api <ok|preseason|down|garbage|no-response|quota|drivers-only|empty-teams>
 *   app:e2e:championship calls
 *
 * A leírás az #[AsCommand]-ban van, nem a configure()-ban: így a "list"/"help" nem példányosítja a parancsot
 * (LazyCommand), és nem hozza létre rootként a var/cache/championship mappát egy "docker exec ... bin/console list"-tel.
 */
#[AsCommand(name: 'app:e2e:championship', description: 'E2E only: set the championship standings store / file-based RapidAPI state, or list the API calls')]
class E2eChampionshipCommand extends Command
{
    public function __construct(
        private readonly E2eChampionship $championship,
        private readonly Connection $connection,
        private readonly string $kernelEnv,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('action', InputArgument::REQUIRED, 'store | api | calls')
            ->addArgument('state', InputArgument::OPTIONAL, 'store: ' . implode('|', E2eChampionship::STORE_STATES) . '; api: ' . implode('|', E2eChampionship::API_STATES));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            E2eGuard::assertE2e($this->kernelEnv);
            E2eGuard::assertE2eDatabase($this->connection->getParams()['dbname'] ?? null);

            $state = (string) $input->getArgument('state');
            match ($input->getArgument('action')) {
                'store' => $this->championship->store($state),
                'api' => $this->championship->api($state, (int) date('Y')),
                'calls' => null,
                default => throw new \InvalidArgumentException('action: store | api | calls'),
            };
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln(json_encode(['calls' => $this->championship->calls()], JSON_UNESCAPED_SLASHES));

        return Command::SUCCESS;
    }
}
