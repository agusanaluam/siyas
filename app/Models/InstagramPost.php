<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InstagramPost extends Model {
 protected $fillable=['instagram_id','caption','media_type','media_url','thumbnail_url','permalink','posted_at'];
 protected function casts(): array { return ['posted_at'=>'datetime']; }
}
