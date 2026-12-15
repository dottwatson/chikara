<?php

namespace Chikara\Attachments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One belongsTo value stored on a permanent attachment.
 *
 * The table is rewritten whenever that attachment's meta is saved. Ajax edits the draft JSON
 * and does not write a row here.
 */
class AttachmentReference extends Model
{
    protected $table = 'entity_attachment_refs';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'attachment_id',
        'field',
        'related_type',
        'related_id',
    ];

    /**
     * Attachment row that owns this reference.
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(AttachmentRecord::class, 'attachment_id');
    }
}
