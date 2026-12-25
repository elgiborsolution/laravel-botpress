<?php

namespace ESolution\Botpress\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EncryptConfigCommand extends Command
{
    protected $signature = 'botpress:encrypt-config';

    protected $description = 'Encrypt plaintext values in the Botpress config table (already-encrypted rows are skipped)';

    public function handle(): int
    {
        $table = config('botpress.table_name', 'botpress_configs');
        $encrypted = 0;

        DB::transaction(function () use ($table, &$encrypted) {
            foreach (DB::table($table)->whereNotNull('value')->lockForUpdate()->get(['id', 'value']) as $row) {
                try {
                    Crypt::decryptString($row->value);
                    continue; // already ciphertext for the current APP_KEY
                } catch (DecryptException) {
                    // plaintext: encrypt below
                }

                DB::table($table)->where('id', $row->id)->update(['value' => Crypt::encryptString($row->value)]);
                $encrypted++;
            }
        });

        $this->info("Encrypted {$encrypted} value(s).");

        return self::SUCCESS;
    }
}
