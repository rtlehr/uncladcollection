<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;

class AiAdministrationSettings
{
    public function all(): array
    {
        $stored = DB::table('ai_administration_settings')->where('id', 1)->value('settings');
        return array_replace(config('customer-ai'), ['rates' => [], 'daily_budget_usd' => null, 'monthly_budget_usd' => null, 'retention_days' => 0], $stored ? json_decode($stored, true, 512, JSON_THROW_ON_ERROR) : []);
    }

    public function save(array $settings): void
    {
        DB::table('ai_administration_settings')->upsert([
            ['id' => 1, 'settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()],
        ], ['id'], ['settings', 'updated_at']);
    }
}
