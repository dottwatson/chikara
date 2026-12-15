<?php

namespace Chikara\Attachments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Permanent attachment row.
 *
 * type is the EntityAttachment subclass. The file lives on disk at path. There is no thumb
 * column and no soft delete: the draft is a folder, and a removed file is a deleted row.
 */
class AttachmentRecord extends Model
{
    protected $table = 'entity_attachments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'attachable_type',
        'attachable_id',
        'slot',
        'disk',
        'path',
        'original_name',
        'mime',
        'size',
        'position',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'size' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * Parent row this file belongs to.
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * belongsTo values stored in meta.
     */
    public function references(): HasMany
    {
        return $this->hasMany(AttachmentReference::class, 'attachment_id');
    }
}
