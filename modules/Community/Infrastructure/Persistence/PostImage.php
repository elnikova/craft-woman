<?php

namespace Modules\Community\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Image reference; the binary lives on the public disk. */
class PostImage extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';

    protected $fillable = ['storage_path', 'file_url', 'sort_order'];
}
