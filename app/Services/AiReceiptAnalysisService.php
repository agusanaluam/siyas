<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class AiReceiptAnalysisService
{
    public function __construct(private string $baseUrl = '', private string $apiKey = '', private string $model = '')
    {
        $this->baseUrl = (string) config('services.ai.base_url', '');
        $this->apiKey = (string) config('services.ai.api_key', '');
        $this->model = (string) config('services.ai.model', 'gpt-4o-mini');
    }

    public function analyzeReceipt(string $imageBase64, string $mimeType): array
    {
        if ($this->baseUrl === '' || $this->apiKey === '') return ['status' => 'failed', 'error' => 'AI configuration missing'];
        if (! Str::startsWith($mimeType, 'image/')) return ['status' => 'failed', 'error' => 'Invalid receipt'];
        $payload = ['model'=>$this->model, 'messages'=>[
            ['role'=>'system','content'=>'Extract receipt data as strict JSON with only these keys: amount, date, donor_name, bank_name, reference_number, confidence, raw_text. Missing values must be null; do not infer.'],
            ['role'=>'user','content'=>[['type'=>'text','text'=>'Analyze this receipt image.'],['type'=>'image_url','image_url'=>['url'=>"data:{$mimeType};base64,{$imageBase64}"]]]],
        ], 'response_format'=>['type'=>'json_object'], 'temperature'=>0, 'max_tokens'=>500];
        try {
            $response = Http::withHeaders(['Authorization'=>'Bearer '.$this->apiKey,'Content-Type'=>'application/json'])->timeout(30)->post(rtrim($this->baseUrl,'/').'/chat/completions', $payload);
            if (! $response->successful()) { Log::warning('AI receipt provider request failed', ['status'=>$response->status()]); return ['status'=>'failed','error'=>'Provider unavailable']; }
            $data = $response->json(); $message = is_array($data) ? data_get($data,'choices.0.message.content') : null;
            $parsed = is_string($message) ? json_decode($message,true) : null;
            $allowed = ['amount','date','donor_name','bank_name','reference_number','confidence','raw_text'];
            if (! is_array($parsed) || array_diff(array_keys($parsed),$allowed) || count(array_diff($allowed,array_keys($parsed)))) return ['status'=>'failed','error'=>'Provider response invalid'];
            if (! is_null($parsed['amount']) && ((! is_int($parsed['amount']) && ! is_float($parsed['amount'])) || $parsed['amount'] < 0 || $parsed['amount'] > 999999999999.99)) return ['status'=>'failed','error'=>'Provider response invalid'];
            if (! is_null($parsed['date']) && (! is_string($parsed['date']) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/',$parsed['date']) || ! checkdate((int)substr($parsed['date'],5,2),(int)substr($parsed['date'],8,2),(int)substr($parsed['date'],0,4)))) return ['status'=>'failed','error'=>'Provider response invalid'];
            foreach (['donor_name','bank_name','reference_number'] as $key) if (! is_null($parsed[$key]) && (! is_string($parsed[$key]) || strlen($parsed[$key]) > 150)) return ['status'=>'failed','error'=>'Provider response invalid'];
            if (! is_null($parsed['raw_text']) && (! is_string($parsed['raw_text']) || strlen($parsed['raw_text']) > 4096)) return ['status'=>'failed','error'=>'Provider response invalid'];
            if (! is_null($parsed['confidence']) && ((! is_int($parsed['confidence']) && ! is_float($parsed['confidence'])) || $parsed['confidence'] < 0 || $parsed['confidence'] > 1)) return ['status'=>'failed','error'=>'Provider response invalid'];
            return ['status'=>'completed'] + $parsed;
        } catch (\Throwable $e) { Log::warning('AI receipt provider request exception', ['type'=>get_class($e)]); return ['status'=>'failed','error'=>'Provider unavailable']; }
    }
}
