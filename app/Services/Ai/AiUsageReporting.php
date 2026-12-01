<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiUsageReporting
{
    public function record(string $feature, string $provider, string $model, bool $fallback, int $duration, ?array $result): void
    {
        try {
            $usage = $result['usage'] ?? [];
            $input = isset($usage['input_tokens']) ? max(0, (int) $usage['input_tokens']) : null;
            $output = isset($usage['output_tokens']) ? max(0, (int) $usage['output_tokens']) : null;
            $total = isset($usage['total_tokens']) ? max(0, (int) $usage['total_tokens']) : ($input !== null && $output !== null ? $input + $output : null);
            $model = (string) ($result['model'] ?? $model);
            $cost = null;
            if ($input !== null && $output !== null) {
                foreach (app(AiAdministrationSettings::class)->all()['rates'] as $rate) {
                    if ($rate['provider'] === $provider && $rate['model'] === $model) {
                        $cost = round(($input * (float) $rate['input_usd'] + $output * (float) $rate['output_usd']) / 1000000, 8);
                        break;
                    }
                }
            }
            DB::table('ai_usage_events')->insert([
                'feature' => mb_substr($feature, 0, 100), 'provider' => mb_substr($provider, 0, 120),
                'model' => mb_substr($model, 0, 255), 'is_fallback' => $fallback, 'succeeded' => $result !== null,
                'input_tokens' => $input, 'output_tokens' => $output, 'total_tokens' => $total,
                'estimated_usd' => $cost, 'duration_ms' => max(0, $duration), 'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            // Reporting must never turn a successful generation into a failed request or trigger a fallback.
            Log::warning('AI usage recording failed.', ['exception_type' => get_class($e)]);
        }
    }

    public function query(array $filters = []): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('ai_usage_events')->where('created_at', '>=', now()->subDays((int) ($filters['days'] ?? 30)));
        foreach (['feature', 'provider', 'model'] as $key) {
            if (filled($filters[$key] ?? null)) $query->where($key, $filters[$key]);
        }
        return $query;
    }

    public function budgetStatus(): array
    {
        $settings = app(AiAdministrationSettings::class)->all();
        $result = [];
        foreach (['daily' => now()->startOfDay(), 'monthly' => now()->startOfMonth()] as $period => $start) {
            $query = DB::table('ai_usage_events')->where('created_at', '>=', $start);
            $result[$period] = [
                'limit' => $settings[$period.'_budget_usd'],
                'spent' => (float) (clone $query)->sum('estimated_usd'),
                'unpriced' => (clone $query)->whereNull('estimated_usd')->count(),
            ];
        }
        return $result;
    }

    public function checkBudget(): void
    {
        $settings = app(AiAdministrationSettings::class)->all();
        if ($settings['daily_budget_usd'] === null && $settings['monthly_budget_usd'] === null) return;
        foreach ($this->budgetStatus() as $period => $status) {
            if ($status['limit'] !== null && $status['spent'] >= (float) $status['limit']) {
                throw new AiBudgetExceeded('The '.$period.' recorded AI spending limit has been reached.');
            }
        }
    }

    public function tracked(string $feature, string $provider, string $model, bool $fallback, callable $callback): array
    {
        $this->checkBudget();
        $started = microtime(true);
        $result = null;
        try {
            return $result = $callback();
        } finally {
            $this->record($feature, $provider, $model, $fallback, (int) round((microtime(true) - $started) * 1000), $result);
        }
    }

    public function prune(bool $apply = false): int
    {
        $days = (int) app(AiAdministrationSettings::class)->all()['retention_days'];
        if ($days < 32) return 0;
        $query = DB::table('ai_usage_events')->where('created_at', '<', now()->subDays($days));
        if (! $apply) return $query->count();
        $removed = 0;
        $query->select('id')->chunkById(500, function ($rows) use (&$removed) {
            $removed += DB::table('ai_usage_events')->whereIn('id', $rows->pluck('id'))->delete();
        });
        return $removed;
    }

    public function summary(array $filters = []): array
    {
        $query = $this->query($filters);
        $columns = 'COUNT(*) as attempts, SUM(CASE WHEN succeeded = 1 THEN 1 ELSE 0 END) as successes, SUM(CASE WHEN is_fallback = 1 THEN 1 ELSE 0 END) as fallbacks, SUM(total_tokens) as tokens, COUNT(total_tokens) as token_records, SUM(estimated_usd) as estimated_usd, COUNT(estimated_usd) as priced_records';
        return [
            'totals' => (clone $query)->selectRaw($columns)->first(),
            'groups' => (clone $query)->select('feature', 'provider', 'model')->selectRaw($columns)->groupBy('feature', 'provider', 'model')->orderByDesc('attempts')->limit(100)->get(),
            'recent' => (clone $query)->orderByDesc('id')->limit(50)->get(),
        ];
    }
}
