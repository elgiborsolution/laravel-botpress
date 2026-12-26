<?php

namespace ESolution\Botpress\Tests\Unit;

use ESolution\Botpress\BotpressServiceProvider;
use ESolution\Botpress\Tests\BotpressTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class MigrationPublishTest extends BotpressTestCase
{
    private string $dir;

    protected function defineDatabaseMigrations()
    {
        // Each test runs the published migrations itself.
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/botpress-mig-' . uniqid();
        mkdir($this->dir . '/old', 0777, true);
        mkdir($this->dir . '/new');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*/*.php'));
        rmdir($this->dir . '/old');
        rmdir($this->dir . '/new');
        rmdir($this->dir);
        parent::tearDown();
    }

    /** Copy the tag's files into $dir/new under their published basenames. */
    private function publish(): array
    {
        $names = [];
        foreach (ServiceProvider::pathsToPublish(BotpressServiceProvider::class, 'botpress-migrations') as $from => $to) {
            copy($from, $this->dir . '/new/' . ($names[] = basename($to)));
        }

        return $names;
    }

    private function migrate(string $sub, string $command = 'migrate'): void
    {
        $this->assertSame(0, Artisan::call($command, ['--path' => $this->dir . '/' . $sub, '--realpath' => true]));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function migrations_publish_under_fixed_names_so_republishing_does_not_duplicate()
    {
        $this->assertSame([
            '2025_01_01_000000_create_botpress_configs_table.php',
            '2025_01_01_000001_create_botpress_conversations_table.php',
        ], $this->publish());
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function fresh_install_creates_and_rolls_back_both_tables()
    {
        $this->publish();
        $this->migrate('new');
        $this->assertTrue(Schema::hasTable('botpress_configs'));
        $this->assertTrue(Schema::hasTable('botpress_conversations'));

        $this->migrate('new', 'migrate:rollback');
        $this->assertFalse(Schema::hasTable('botpress_configs'));
        $this->assertFalse(Schema::hasTable('botpress_conversations'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function app_that_already_ran_timestamped_copies_can_migrate_and_roll_back_the_fixed_copies()
    {
        // What 2.x and earlier published: same schema, file name with the publish timestamp.
        foreach (['configs' => 'botpress_configs', 'conversations' => 'botpress_conversations'] as $suffix => $table) {
            file_put_contents("{$this->dir}/old/2026_03_04_101112_create_botpress_{$suffix}_table.php", <<<PHP
                <?php
                return new class extends Illuminate\Database\Migrations\Migration {
                    public function up(): void { Illuminate\Support\Facades\Schema::create('{$table}', function (\$t) { \$t->id(); }); }
                    public function down(): void { Illuminate\Support\Facades\Schema::dropIfExists('{$table}'); }
                };
                PHP);
        }
        $this->migrate('old');
        DB::table('botpress_conversations')->insert(['id' => 7]);

        $this->publish();
        $this->migrate('new'); // must not fail with "table already exists"
        $this->assertSame(4, DB::table('migrations')->count());

        $this->migrate('new', 'migrate:rollback'); // the old copies still own the tables
        $this->assertTrue(Schema::hasTable('botpress_configs'));
        $this->assertSame(1, DB::table('botpress_conversations')->count());
    }
}
