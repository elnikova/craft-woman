<?php

namespace Modules\Community\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

class PostLike extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    protected $fillable = ['post_uuid', 'user_uuid', 'created_at'];
}
