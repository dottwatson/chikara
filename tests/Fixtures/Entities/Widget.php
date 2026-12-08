<?php

namespace Chikara\Tests\Fixtures\Entities;

use Illuminate\Database\Eloquent\Model;

class Widget extends Model
{
    protected $table = 'widgets';

    protected $guarded = [];

    public $timestamps = false;
}
