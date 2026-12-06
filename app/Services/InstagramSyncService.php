<?php
namespace App\Services;
use App\Models\InstagramPost; use App\Models\InstagramSetting;
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Http; use RuntimeException;
class InstagramSyncService {
 public function sync(): int {
  $s=InstagramSetting::singleton();
  if (!$s->enabled || !$s->instagram_user_id || !$s->access_token) throw new RuntimeException('Konfigurasi Instagram belum lengkap atau belum diaktifkan.');
  $base=rtrim(config('services.instagram.base_url'),' /');
  $response=Http::timeout(20)->get("{$base}/{$s->api_version}/{$s->instagram_user_id}/media", ['fields'=>'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp','limit'=>$s->max_posts,'access_token'=>$s->access_token]);
  if ($response->failed()) throw new RuntimeException('Gagal mengambil feed Instagram. Postingan lama tetap tersedia.');
  $items=collect($response->json('data',[]))->filter(fn($p)=>in_array($p['media_type']??'', ['IMAGE','VIDEO','CAROUSEL_ALBUM']))->take($s->max_posts);
  DB::transaction(function() use($items,$s) {
   $ids=[]; foreach($items as $p) { $ids[]=$p['id']; InstagramPost::updateOrCreate(['instagram_id'=>$p['id']], ['caption'=>$p['caption']??null,'media_type'=>$p['media_type'],'media_url'=>$p['media_url'],'thumbnail_url'=>$p['thumbnail_url']??null,'permalink'=>$p['permalink'],'posted_at'=>$p['timestamp']]); }
   InstagramPost::whereNotIn('instagram_id',$ids)->delete(); $s->update(['last_synced_at'=>now()]);
  }); return $items->count();
 }
}
