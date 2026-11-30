<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->updateOrInsert(
            ['group' => 'contact', 'key' => 'website'],
            [
                'value' => null,
                'type' => 'text',
                'label' => 'Website',
                'description' => 'Shown in the site footer, contact page and invoices.',
                'is_public' => true,
                'sort_order' => 7,
            ],
        );

        Cache::forget('settings');
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('group', 'contact')
            ->where('key', 'website')
            ->delete();

        Cache::forget('settings');
    }
};
