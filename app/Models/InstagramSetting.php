<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InstagramSetting extends Model {
 protected $fillable=['instagram_user_id','access_token','username','enabled','max_posts','api_version','last_synced_at'];
 protected $hidden=['access_token'];
 protected function casts(): array { return ['access_token'=>'encrypted','enabled'=>'boolean','max_posts'=>'integer','last_synced_at'=>'datetime']; }
 public static function singleton(): self { return static::firstOrCreate([], ['api_version'=>config('services.instagram.api_version'),'max_posts'=>6]); }
 public function safeArray(): array { return ['instagram_user_id'=>$this->instagram_user_id,'username'=>$this->username,'enabled'=>$this->enabled,'max_posts'=>$this->max_posts,'api_version'=>$this->api_version,'last_synced_at'=>$this->last_synced_at,'has_access_token'=>filled($this->access_token)]; }
}
