<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Goods receipts: one open receipt per user instead of one for the whole
 * store, now that cashiers enter receipts and only see their own. The open
 * receipt's draft_type becomes "receipt:<user id>" (still unique).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('stock_events')
            ->where('draft_type', 'receipt')
            ->get(['id', 'user_id'])
            ->each(fn ($event) => DB::table('stock_events')
                ->where('id', $event->id)
                ->update(['draft_type' => 'receipt:'.$event->user_id]));
    }

    public function down(): void
    {
        // Back to one open receipt for the store: the newest keeps it; the
        // others stay open but no longer hold the draft slot.
        $open = DB::table('stock_events')
            ->where('draft_type', 'like', 'receipt:%')
            ->orderByDesc('id')
            ->pluck('id');

        DB::table('stock_events')->whereIn('id', $open->skip(1))->update(['draft_type' => null]);

        if ($open->isNotEmpty()) {
            DB::table('stock_events')->where('id', $open->first())->update(['draft_type' => 'receipt']);
        }
    }
};
