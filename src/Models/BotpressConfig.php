<?php

namespace ESolution\Botpress\Models;

use Illuminate\Database\Eloquent\Model;

class BotpressConfig extends Model
{
    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'encrypted'];

    public function getTable()
    {
        return config('botpress.table_name', 'botpress_configs');
    }
}
