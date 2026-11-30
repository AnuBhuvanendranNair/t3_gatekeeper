<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Command;

use AnuBit\Gatekeeper\Transfer\PolicyYamlTransfer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Core\Bootstrap;

#[AsCommand(name: 'gatekeeper:import', description: 'Import Gatekeeper policies from a YAML file (create or replace per page).')]
final class ImportCommand extends Command
{
    public function __construct(
        private readonly PolicyYamlTransfer $transfer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'YAML file, see gatekeeper:export')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would change')
            ->addOption('prune', null, InputOption::VALUE_NONE, 'Delete policies of pages not listed in the file');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = (string)$input->getArgument('file');
        $yaml = is_readable($file) ? file_get_contents($file) : false;
        if ($yaml === false) {
            $output->writeln('<error>Cannot read ' . $file . '</error>');
            return Command::FAILURE;
        }
        // DataHandler needs a backend user (_cli_)
        Bootstrap::initializeBackendAuthentication();
        $dryRun = (bool)$input->getOption('dry-run');
        try {
            $result = $this->transfer->import($yaml, $dryRun, (bool)$input->getOption('prune'));
        } catch (\Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');
            return Command::FAILURE;
        }
        foreach ($result['messages'] as $message) {
            $output->writeln(($dryRun ? '[dry-run] ' : '') . $message);
        }
        return $result['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
