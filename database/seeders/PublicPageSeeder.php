<?php

namespace Database\Seeders;

use App\Models\PublicPage;
use App\Services\PublicPages\PublicPageTransferService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class PublicPageSeeder extends Seeder
{
    public function run(PublicPageTransferService $transfer): void
    {
        $path = database_path('seeders/data/public-pages.json');
        if (! File::exists($path)) {
            return;
        }

        $payload = $transfer->decode(File::get($path));
        $existing = PublicPage::query()->pluck('slug')->all();
        $payload['entries'] = array_values(array_filter(
            $payload['entries'],
            fn (array $entry): bool => ! in_array($entry['slug'], $existing, true),
        ));
        $payload['entry_count'] = count($payload['entries']);

        if ($payload['entry_count'] > 0) {
            $transfer->importJson(json_encode($payload, JSON_THROW_ON_ERROR));
        }
    }
}
