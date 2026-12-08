<?php

namespace Chikara\Entities;

/**
 * The two modes a form scheme is built for.
 *
 * Create is the empty form that stores a new row. Update is the form that edits an existing row.
 * EntityCreate passes Create and EntityEdit passes Update. The backed value is the mode name,
 * "create" or "update".
 */
enum FormOperation: string
{
    case Create = 'create';
    case Update = 'update';
}
