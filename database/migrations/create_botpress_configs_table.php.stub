<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Rerun-safe: apps that already ran a timestamped copy (2.x and earlier) get a no-op here.
return new class extends Migration
{
    public function up(): void
    {
        $tableName = config('botpress.table_name', 'botpress_configs');

        if (Schema::hasTable($tableName)) {
            return;
        }

        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Leave the table to an older timestamped copy of this migration that is still recorded as ran.
        $olderCopyRan = DB::table(config('database.migrations.table', 'migrations'))
            ->where('migration', 'like', '%_create_botpress_configs_table')
            ->where('migration', '!=', basename(__FILE__, '.php'))
            ->exists();

        if (! $olderCopyRan) {
            Schema::dropIfExists(config('botpress.table_name', 'botpress_configs'));
        }
    }
};
