<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->updateOrInsert(
            ['group' => 'general', 'key' => 'invoice_footer_text'],
            [
                'value' => null,
                'type' => 'textarea',
                'label' => 'Invoice Footer Text',
                'description' => 'Shown at the bottom of printed and PDF invoices. Leave empty to use the default message.',
                'is_public' => false,
                'sort_order' => 3,
            ],
        );

        Cache::forget('settings');
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('group', 'general')
            ->where('key', 'invoice_footer_text')
            ->delete();

        Cache::forget('settings');
    }
};
