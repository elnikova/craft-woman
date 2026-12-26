<?php

namespace Modules\Community\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

class MakerFollow extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    protected $fillable = ['maker_profile_uuid', 'user_uuid', 'created_at'];
}
