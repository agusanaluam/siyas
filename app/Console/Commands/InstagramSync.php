<?php
namespace App\Console\Commands;
use App\Services\InstagramSyncService; use Illuminate\Console\Command; use Throwable;
class InstagramSync extends Command { protected $signature='instagram:sync'; protected $description='Sinkronkan feed Instagram'; public function handle(InstagramSyncService $s): int { try{$n=$s->sync();$this->info("{$n} postingan disinkronkan.");return self::SUCCESS;}catch(Throwable $e){$this->error($e->getMessage());return self::FAILURE;} } }
