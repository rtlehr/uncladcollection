<?php

namespace App\Services\Cms;

use App\Services\MarketplaceFeatureService;

class BlockRegistry
{
    public function __construct(private readonly MarketplaceFeatureService $features) {}

    public function definitions(): array
    {
        return config('cms-blocks', []);
    }

    public function available(string $type): bool
    {
        $definition = $this->definitions()[$type] ?? null;
        if ($definition === null) {
            return false;
        }
        foreach ($definition['requires'] as $feature) {
            if (! $this->features->enabled($feature)) {
                return false;
            }
        }
        return true;
    }

    public function catalog(): array
    {
        return collect($this->definitions())->map(fn ($definition, $type) => [
            ...$definition, 'available' => $this->available($type),
        ])->all();
    }
}
