<?php

namespace ESolution\Botpress\Console;

use ElgiborSolution\Support\Console\InstallsPackage;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    use InstallsPackage;

    protected $signature = 'botpress:install {--force : Overwrite already published files}';

    protected $description = 'Publish the Botpress bridge config and migrations and print the next setup steps';

    public function handle(): int
    {
        // Migrations are published under fixed file names: an existing copy is kept (no duplicates).
        $this->publishTags(['botpress-config', 'botpress-migrations']);
        $this->permissionsHint('botpress');
        $this->nextSteps([
            'php artisan migrate',
            'Set BOTPRESS_SERVER_URL and BOTPRESS_AUTH_TYPE plus its credentials (BOTPRESS_API_TOKEN, BOTPRESS_AUTH_SECRET or BOTPRESS_AUTH_USERNAME/BOTPRESS_AUTH_PASSWORD) in .env',
        ]);

        return self::SUCCESS;
    }
}
