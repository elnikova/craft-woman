<?php

namespace Modules\Workshops\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

class WorkshopFavorite extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    protected $fillable = ['user_uuid', 'workshop_uuid', 'created_at'];
}
