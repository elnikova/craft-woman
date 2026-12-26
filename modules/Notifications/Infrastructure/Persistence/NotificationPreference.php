<?php

namespace Modules\Notifications\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/** One user's choice for one optional notification type on one channel. */
class NotificationPreference extends Model
{
    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['user_uuid', 'type', 'channel', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
