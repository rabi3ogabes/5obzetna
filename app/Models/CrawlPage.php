<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CrawlPage extends Model
{
    protected $fillable = ['crawl_run_id', 'url', 'url_hash', 'depth', 'status'];
}
