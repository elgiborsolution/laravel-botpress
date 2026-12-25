<?php

namespace ESolution\Botpress\Tests\Unit;

use ESolution\Botpress\BotpressService;
use ESolution\Botpress\Models\BotpressConfig;
use ESolution\Botpress\Tests\BotpressTestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EncryptedConfigTest extends BotpressTestCase
{
    public function test_credentials_are_stored_encrypted_and_read_back(): void
    {
        config(['botpress.use_database_config' => true]);
        BotpressConfig::create(['key' => 'api_token', 'value' => 'bp_pat_secret']);

        $raw = DB::table('botpress_configs')->where('key', 'api_token')->value('value');
        $this->assertNotSame('bp_pat_secret', $raw);
        $this->assertSame('bp_pat_secret', Crypt::decryptString($raw));
        $this->assertSame('bp_pat_secret', (new BotpressService())->getApiToken());
    }

    public function test_command_encrypts_plaintext_rows_once(): void
    {
        DB::table('botpress_configs')->insert([
            ['key' => 'auth_password', 'value' => 'plain-pass'],
            ['key' => 'api_token', 'value' => Crypt::encryptString('already-encrypted')],
            ['key' => 'auth_username', 'value' => null],
        ]);

        $this->artisan('botpress:encrypt-config')->expectsOutput('Encrypted 1 value(s).')->assertSuccessful();
        $this->artisan('botpress:encrypt-config')->expectsOutput('Encrypted 0 value(s).')->assertSuccessful();

        $values = BotpressConfig::query()->pluck('value', 'key');
        $this->assertSame('plain-pass', $values['auth_password']);
        $this->assertSame('already-encrypted', $values['api_token']);
        $this->assertNull($values['auth_username']);
    }

    public function test_plaintext_row_fails_loudly_with_hint(): void
    {
        config(['botpress.use_database_config' => true]);
        DB::table('botpress_configs')->insert(['key' => 'api_token', 'value' => 'plain']);

        $this->expectExceptionMessage('botpress:encrypt-config');
        (new BotpressService())->getApiToken();
    }
}
