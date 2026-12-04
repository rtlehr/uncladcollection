<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('analytics:prune {--days=} {--dry-run}', function (): int {
    $days = max(1, (int) ($this->option('days') ?: config('analytics.retention_days', 730)));
    $cutoff = now()->subDays($days);
    $query = \App\Models\AnalyticsEvent::query()->where('occurred_at', '<', $cutoff);
    $count = (clone $query)->count();

    if ($this->option('dry-run')) {
        $this->info("{$count} analytics events would be deleted before {$cutoff->toDateTimeString()}.");
        return 0;
    }

    $deleted = 0;
    $chunk = max(100, (int) config('analytics.prune_chunk_size', 5000));

    do {
        $ids = (clone $query)->orderBy('id')->limit($chunk)->pluck('id');
        $batch = $ids->isEmpty() ? 0 : \App\Models\AnalyticsEvent::query()->whereIn('id', $ids)->delete();
        $deleted += $batch;
    } while ($batch === $chunk);

    app(\App\Analytics\AnalyticsReportCache::class)->flush();
    $this->info("Deleted {$deleted} analytics events older than {$days} days.");

    return 0;
})->purpose('Prune analytics events beyond the configured retention period');

Artisan::command('analytics:validate {--strict : Treat missing analytics permissions as a failure}', function (): int {
    $requiredRoutes = [
        'admin.analytics.index',
        'admin.analytics.financial',
        'admin.analytics.financial.export',
        'admin.analytics.assets.index',
        'admin.analytics.assets.export',
        'admin.analytics.assets.show',
        'admin.analytics.customers.index',
        'admin.analytics.customers.export',
        'admin.analytics.customers.show',
        'admin.analytics.blog.index',
        'admin.analytics.blog.export',
        'admin.analytics.blog.show',
        'admin.analytics.campaigns.index',
        'admin.analytics.campaigns.export',
        'admin.analytics.campaigns.show',
        'admin.analytics.search.index',
        'admin.analytics.search.export',
        'admin.analytics.search.show',
        'admin.analytics.downloads.index',
        'admin.analytics.downloads.export',
        'admin.analytics.downloads.show',
        'admin.analytics.operations.index',
        'admin.analytics.operations.export',
        'admin.analytics.operations.show',
    ];

    $requiredColumns = [
        'analytics_events' => ['event_uuid', 'fingerprint', 'event_name', 'subject_type', 'subject_id', 'user_id', 'session_id', 'dimensions', 'occurred_at'],
        'orders' => ['status', 'fulfillment_status', 'paid_at', 'fulfilled_at'],
        'licenses' => ['status', 'download_limit', 'downloads_used', 'expires_at'],
        'downloads' => ['license_id', 'user_id', 'downloaded_at'],
    ];

    $errors = [];
    $warnings = [];

    foreach ($requiredRoutes as $routeName) {
        if (! Route::has($routeName)) {
            $errors[] = "Missing route: {$routeName}";
            continue;
        }

        $route = Route::getRoutes()->getByName($routeName);
        $middleware = $route?->gatherMiddleware() ?? [];

        if (! in_array('permission:view_reports', $middleware, true)) {
            $errors[] = "Route lacks view_reports permission: {$routeName}";
        }
    }

    foreach ($requiredColumns as $table => $columns) {
        if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
            $errors[] = "Missing table: {$table}";
            continue;
        }

        foreach ($columns as $column) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
                $errors[] = "Missing column: {$table}.{$column}";
            }
        }
    }

    foreach (['view_admin', 'view_reports'] as $permission) {
        if (! \App\Models\Permission::query()->where('name', $permission)->exists()) {
            $warnings[] = "Permission record not found: {$permission}";
        }
    }

    foreach ([
        'enabled', 'exclude_bots', 'deduplicate', 'deduplication_window_seconds',
        'retention_days', 'report_cache_seconds', 'report_row_limit',
    ] as $key) {
        if (config("analytics.{$key}") === null) {
            $errors[] = "Missing analytics configuration: {$key}";
        }
    }

    $this->newLine();
    $this->info('Epic 1 analytics validation');
    $this->line('Routes checked: '.count($requiredRoutes));
    $this->line('Schema groups checked: '.count($requiredColumns));

    foreach ($warnings as $warning) {
        $this->warn($warning);
    }

    foreach ($errors as $error) {
        $this->error($error);
    }

    if ($errors !== [] || ($this->option('strict') && $warnings !== [])) {
        $this->newLine();
        $this->error('Analytics validation failed.');
        return 1;
    }

    $this->newLine();
    $this->info('Analytics validation passed.');
    return 0;
})->purpose('Validate the Epic 1 analytics routes, permissions, schema, and configuration');


Artisan::command('support:prune {--dry-run} {--attachments-only}', function (): int {
    $attachmentCutoff = now()->subDays(max(1, (int) config('support.attachments.retention_days', 365)));
    $ticketCutoff = now()->subDays(max(1, (int) config('support.retention.closed_ticket_days', 2555)));
    $chunk = max(50, (int) config('support.retention.prune_chunk_size', 500));

    $attachments = \App\Models\SupportTicketAttachment::query()
        ->whereNull('redacted_at')
        ->whereHas('ticket', fn ($q) => $q->whereNotNull('closed_at')->where('closed_at', '<', $attachmentCutoff));
    $attachmentCount = (clone $attachments)->count();

    $tickets = \App\Models\SupportTicket::onlyTrashed()
        ->where('deleted_at', '<', $ticketCutoff);
    $ticketCount = (clone $tickets)->count();

    if ($this->option('dry-run')) {
        $this->info("{$attachmentCount} closed-ticket attachments would be removed.");
        if (! $this->option('attachments-only')) {
            $this->info("{$ticketCount} soft-deleted tickets would be permanently deleted.");
        }
        return 0;
    }

    $removed = 0;
    $attachments->orderBy('id')->chunkById($chunk, function ($rows) use (&$removed): void {
        foreach ($rows as $attachment) {
            \Illuminate\Support\Facades\Storage::disk($attachment->disk)->delete($attachment->path);
            $attachment->update([
                'redacted_at' => now(),
                'redaction_reason' => 'Removed by configured retention policy.',
                'path' => '',
                'is_customer_visible' => false,
            ]);
            $removed++;
        }
    });

    $deleted = 0;
    if (! $this->option('attachments-only')) {
        $tickets->orderBy('id')->chunkById($chunk, function ($rows) use (&$deleted): void {
            foreach ($rows as $ticket) {
                $ticket->forceDelete();
                $deleted++;
            }
        });
    }

    $this->info("Removed {$removed} retained attachments and permanently deleted {$deleted} tickets.");
    return 0;
})->purpose('Apply configured support attachment and ticket retention policies');

Artisan::command('support:validate', function (): int {
    $errors = [];
    foreach ([
        'admin.support.dashboard',
        'admin.support.reports',
        'admin.support.tickets.index',
        'support.store',
        'support.guest.reply',
    ] as $routeName) {
        if (! \Illuminate\Support\Facades\Route::has($routeName)) {
            $errors[] = "Missing route: {$routeName}";
        }
    }

    foreach (['view_support_tickets', 'view_support_reports', 'manage_support_tickets'] as $permission) {
        if (! \App\Models\Permission::query()->where('name', $permission)->exists()) {
            $errors[] = "Missing permission: {$permission}";
        }
    }

    foreach (['support_tickets', 'support_ticket_messages', 'support_ticket_attachments'] as $table) {
        if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
            $errors[] = "Missing table: {$table}";
        }
    }

    foreach ($errors as $error) {
        $this->error($error);
    }

    if ($errors !== []) {
        $this->error('Support validation failed.');
        return 1;
    }

    $this->info('Support validation passed.');
    return 0;
})->purpose('Validate support routes, permissions, and schema');


Artisan::command('page-help:export {--path= : Output path relative to the project root}', function (): int {
    $path = (string) ($this->option('path') ?: 'database/seeders/data/page-help.json');
    $absolutePath = str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)
        ? $path
        : base_path($path);

    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($absolutePath));
    \Illuminate\Support\Facades\File::put(
        $absolutePath,
        app(\App\Services\PageHelp\PageHelpTransferService::class)->exportJson(),
    );

    $this->info('Exported Page Help content to '.$absolutePath);
    return 0;
})->purpose('Export database Page Help content to the version-controlled seed JSON file');

Artisan::command('page-help:import {path? : JSON path relative to the project root} {--replace} {--dry-run}', function (): int {
    $path = (string) ($this->argument('path') ?: 'database/seeders/data/page-help.json');
    $absolutePath = str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)
        ? $path
        : base_path($path);

    if (! \Illuminate\Support\Facades\File::exists($absolutePath)) {
        $this->error('Page Help export not found: '.$absolutePath);
        return 1;
    }

    try {
        $summary = app(\App\Services\PageHelp\PageHelpTransferService::class)->importJson(
            \Illuminate\Support\Facades\File::get($absolutePath),
            $this->option('replace') ? 'replace' : 'merge',
            dryRun: (bool) $this->option('dry-run'),
        );
    } catch (\InvalidArgumentException $exception) {
        $this->error($exception->getMessage());
        return 1;
    }

    $this->table(['Created', 'Updated', 'Unchanged', 'Deleted'], [[
        $summary['created'], $summary['updated'], $summary['unchanged'], $summary['deleted'],
    ]]);

    foreach ($summary['missing_roles'] as $role) {
        $this->warn('Missing role: '.$role);
    }
    foreach ($summary['missing_permissions'] as $permission) {
        $this->warn('Missing permission: '.$permission);
    }

    if ($summary['dry_run']) {
        $this->comment('Dry run only; no Page Help records were changed.');
    }

    return 0;
})->purpose('Import a Page Help JSON export in merge or replace mode');


Schedule::command('assets:rebuild-trending')->hourly()->withoutOverlapping();

Schedule::command('discovery:rebuild-user-affinities')->dailyAt('02:30')->withoutOverlapping();

Schedule::command('discovery:rebuild-search-intelligence')->dailyAt('02:40')->withoutOverlapping();


Artisan::command('customer-experience:maintain {--dry-run}', function (\App\Services\CustomerExperienceMaintenanceService $maintenance): int {
    $result = $maintenance->maintain((bool) $this->option('dry-run'));
    $verb = $result['dry_run'] ? 'would remove' : 'removed';
    $this->info("Customer-experience maintenance {$verb} {$result['watch_events']} notification watch events and {$result['download_packages']} temporary download packages.");
    return 0;
})->purpose('Prune stale customer notification watch events and temporary download packages');

Schedule::command('customer-experience:maintain')->dailyAt('02:30')->withoutOverlapping();

Artisan::command('design-studio:cleanup {--dry-run}', function (): int {
    $retentionDays = max(1, (int) config('design-studio.completed_export_retention_days', 90));
    $staleMinutes = max(5, (int) config('design-studio.stale_render_minutes', 60));
    $completedCutoff = now()->subDays($retentionDays);
    $staleCutoff = now()->subMinutes($staleMinutes);

    $completed = \App\Models\DesignExport::query()
        ->where('status', 'completed')
        ->whereNotNull('completed_at')
        ->where('completed_at', '<', $completedCutoff);

    $stale = \App\Models\DesignExport::query()
        ->whereIn('status', ['pending', 'processing'])
        ->where(function ($query) use ($staleCutoff): void {
            $query->whereNotNull('started_at')->where('started_at', '<', $staleCutoff)
                ->orWhere(function ($nested) use ($staleCutoff): void {
                    $nested->whereNull('started_at')->whereNotNull('queued_at')->where('queued_at', '<', $staleCutoff);
                })
                ->orWhere(function ($nested) use ($staleCutoff): void {
                    $nested->whereNull('started_at')->whereNull('queued_at')->where('created_at', '<', $staleCutoff);
                });
        });

    $completedCount = (clone $completed)->count();
    $staleCount = (clone $stale)->count();

    if ($this->option('dry-run')) {
        $this->info("{$completedCount} completed exports would be removed.");
        $this->info("{$staleCount} stale queued exports would be marked failed.");
        return 0;
    }

    $removed = 0;
    (clone $completed)->orderBy('id')->chunkById(100, function ($rows) use (&$removed): void {
        foreach ($rows as $export) {
            if ($export->disk && $export->path) {
                \Illuminate\Support\Facades\Storage::disk($export->disk)->delete($export->path);
            }
            $export->delete();
            $removed++;
        }
    });

    $markedFailed = 0;
    (clone $stale)->orderBy('id')->chunkById(100, function ($rows) use (&$markedFailed): void {
        foreach ($rows as $export) {
            $export->forceFill([
                'status' => 'failed',
                'error_message' => $export->error_message ?: 'This render was automatically marked failed after exceeding the processing time limit.',
            ])->save();
            $markedFailed++;
        }
    });

    $this->info("Removed {$removed} expired exports and marked {$markedFailed} stale renders as failed.");

    return 0;
})->purpose('Prune expired design exports and mark stale design renders as failed');

Schedule::command('design-studio:cleanup')->dailyAt('03:10')->withoutOverlapping();


Artisan::command('cms:prune-form-submissions {--apply : Permanently delete eligible archived submissions}', function (): int {
    $result=app(\App\Services\Cms\FormRetention::class)->run((bool)$this->option('apply'));
    $this->info(($this->option('apply')?'Applied':'Dry run').': '.$result['eligible'].' eligible, '.$result['deleted'].' deleted, '.$result['failed'].' failed.');
    return $result['failed'] ? 1 : 0;
})->purpose('Review or apply opt-in archived CMS form submission retention');

if (config('cms-forms.schedule_retention',false)) {
    Schedule::command('cms:prune-form-submissions --apply')->dailyAt('03:40')->withoutOverlapping();
}

Artisan::command('cms:deliver-form-notifications {--limit=20}', function (): int {
    $count=app(\App\Services\Cms\FormDeliveryService::class)->processPending(max(1,min(100,(int)$this->option('limit'))));
    $this->info("Processed {$count} form delivery attempts.");
    return 0;
})->purpose('Process durable CMS form notification outbox');
if (config('cms-forms.background_delivery')) {
    Schedule::command('cms:deliver-form-notifications')->everyMinute()->withoutOverlapping();
}

Artisan::command('ai:prune-usage {--apply : Permanently delete expired usage records}', function (): int {
    $apply = (bool) $this->option('apply');
    $count = app(\App\Services\Ai\AiUsageReporting::class)->prune($apply);
    $this->info($apply ? "Removed {$count} AI usage records." : "{$count} AI usage records eligible for deletion.");
    return 0;
})->purpose('Prune AI usage records according to the saved retention policy');
Schedule::command('ai:prune-usage --apply')->dailyAt('04:10')->withoutOverlapping();

Artisan::command('inventory:reconcile {--limit=100} {--order=}', function (): int {
    $query = \App\Models\Order::query()->whereExists(fn ($q) => $q->selectRaw('1')->from('product_stock_reservations as r')->whereColumn('r.order_id', 'orders.id')->where('r.status', 'reserved'));
    if ($this->option('order')) $query->whereKey((int) $this->option('order'));
    else $query->where('created_at', '<=', now()->subMinutes(40))->whereNotNull('stripe_checkout_session_id');
    $orders = $query->orderBy('id')->limit(max(1, min(500, (int) $this->option('limit'))))->get();
    $failed = false;
    foreach ($orders as $order) {
        $result = app(\App\Services\InventoryPaymentReconciliation::class)->run($order);
        $this->line($order->order_number.': '.$result);
        $failed = $failed || in_array($result, ['verification_failed', 'review_required'], true);
    }
    return $failed ? 1 : 0;
})->purpose('Verify outstanding inventory reservations against Stripe without expiring open sessions');

if (config('stripe.reconcile_inventory', false)) {
    Schedule::command('inventory:reconcile')->everyTenMinutes()->withoutOverlapping();
}

Artisan::command('inventory:check-low-stock', function (): int {
    $count = app(\App\Services\InventoryLowStockAlerts::class)->run();
    $this->info("Created low-stock alerts for {$count} SKU(s).");
    return 0;
})->purpose('Notify inventory administrators once per observed low-stock episode');
if (config('inventory.low_stock_notifications')) {
    Schedule::command('inventory:check-low-stock')->everyTenMinutes()->withoutOverlapping();
}
