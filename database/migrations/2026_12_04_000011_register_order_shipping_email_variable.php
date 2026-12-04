<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function (): void {
            $template = DB::table('email_templates')->where('key', 'order.confirmed')->lockForUpdate()->first();
            if (! $template) {
                return;
            }

            $variables = json_decode($template->variables ?? '[]', true, 512, JSON_THROW_ON_ERROR) ?? [];
            if (! in_array('order_shipping', $variables, true)) {
                $variables[] = 'order_shipping';
                DB::table('email_templates')->where('id', $template->id)->update([
                    'variables' => json_encode(array_values($variables), JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Keep the optional variable: removing it could invalidate saved custom email content.
    }
};
