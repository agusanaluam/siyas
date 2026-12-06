<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\InstagramPost; use App\Models\InstagramSetting; use App\Services\InstagramSyncService;
use Illuminate\Http\JsonResponse; use Illuminate\Http\Request; use Throwable;
class InstagramController extends Controller {
 private function admin(Request $r): void { abort_unless(in_array($r->user()?->level, ['administrator','root']),403,'Akses ditolak.'); }
 public function posts(): JsonResponse { $s=InstagramSetting::singleton(); if(!$s->enabled) return response()->json(['data'=>[]]); return response()->json(['data'=>InstagramPost::latest('posted_at')->limit($s->max_posts)->get()]); }
 public function settings(Request $r): JsonResponse { $this->admin($r); return response()->json($this->setting()->safeArray()); }
 private function setting(): InstagramSetting { return InstagramSetting::singleton(); }
 public function update(Request $r): JsonResponse { $this->admin($r); $data=$r->validate(['instagram_user_id'=>'nullable|string|max:255','access_token'=>'nullable|string|max:4096','username'=>'nullable|string|max:255','enabled'=>'required|boolean','max_posts'=>'required|integer|min:1|max:25','api_version'=>'required|regex:/^v[0-9]+\.[0-9]+$/']); if(blank($data['access_token']??null)) unset($data['access_token']); $s=$this->setting(); $s->update($data); return response()->json($s->fresh()->safeArray()); }
 public function sync(Request $r, InstagramSyncService $service): JsonResponse { $this->admin($r); try{$count=$service->sync(); return response()->json(['message'=>"{$count} postingan Instagram berhasil disinkronkan.",'count'=>$count]);}catch(Throwable $e){report($e); return response()->json(['message'=>$e->getMessage()],502);} }
}
