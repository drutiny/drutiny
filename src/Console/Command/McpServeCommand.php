<?php

namespace Drutiny\Console\Command;

use Drutiny\LanguageManager;
use Drutiny\Mcp\LocalPolicyStore;
use Drutiny\Mcp\ServerFactory;
use Mcp\Server\Transport\StdioTransport;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'mcp:serve', description: 'Expose Drutiny as a Model Context Protocol (MCP) server over stdio.')]
class McpServeCommand extends Command
{
    use LanguageCommandTrait;

    public function __construct(
        protected ServerFactory $serverFactory,
        protected LocalPolicyStore $localPolicyStore,
        protected LanguageManager $languageManager,
        #[Autowire(service: 'progress_bar_output')]
        protected OutputInterface $progressOutput,
        protected LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
            Starts an MCP server that reads JSON-RPC messages from STDIN and writes responses to STDOUT.

            Configure it in an MCP client, e.g.:

              {"mcpServers": {"drutiny": {"command": "drutiny", "args": ["mcp:serve"]}}}
            HELP);
        $this->configureLanguage();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->initLanguage($input);

        // STDOUT carries the protocol: keep PHP errors and progress output off it.
        ini_set('display_errors', 'stderr');
        $this->progressOutput->setVerbosity(OutputInterface::VERBOSITY_QUIET);

        // The localfs source only scans directories that exist when it loads,
        // so create the directory before any policy lookup for policyCreate to work.
        $this->localPolicyStore->ensureDirectory();

        // The transport writes to STDOUT directly; anything Drutiny echoes would
        // corrupt the protocol stream, so send it to STDERR instead.
        ob_start(function (string $buffer): string {
            fwrite(STDERR, $buffer);
            return '';
        }, 1);

        try {
            $exitCode = $this->serverFactory->create()->run(new StdioTransport(logger: $this->logger));
        } finally {
            ob_end_flush();
        }
        return is_int($exitCode) ? $exitCode : Command::SUCCESS;
    }
}
