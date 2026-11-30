<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Command;

use AnuBit\Gatekeeper\Transfer\PolicyYamlTransfer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'gatekeeper:export', description: 'Export all Gatekeeper policies as YAML.')]
final class ExportCommand extends Command
{
    public function __construct(
        private readonly PolicyYamlTransfer $transfer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('file', 'f', InputOption::VALUE_REQUIRED, 'Write to this file instead of stdout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $yaml = $this->transfer->export();
        $file = (string)$input->getOption('file');
        if ($file === '') {
            $output->write($yaml, false, OutputInterface::OUTPUT_RAW);
            return Command::SUCCESS;
        }
        if (file_put_contents($file, $yaml) === false) {
            $output->writeln('<error>Could not write ' . $file . '</error>');
            return Command::FAILURE;
        }
        $output->writeln('Exported to ' . $file);
        return Command::SUCCESS;
    }
}
