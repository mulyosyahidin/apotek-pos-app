<?php

use App\Enums\StockEventType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Human-readable event number: the prefix of the type, the creation date and a
 * running number that restarts each day, e.g. PB-20261202-001. Events that
 * already exist are numbered in the order they were created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_events', function (Blueprint $table) {
            $table->string('number', 32)->nullable()->after('id');
        });

        $sequences = [];

        DB::table('stock_events')->orderBy('id')->get(['id', 'type', 'created_at'])->each(function ($event) use (&$sequences) {
            $prefix = StockEventType::tryFrom($event->type)?->prefix() ?? 'EV';
            $stem = $prefix.'-'.date('Ymd', strtotime($event->created_at ?? 'now')).'-';
            $sequences[$stem] = ($sequences[$stem] ?? 0) + 1;

            DB::table('stock_events')->where('id', $event->id)
                ->update(['number' => $stem.str_pad((string) $sequences[$stem], 3, '0', STR_PAD_LEFT)]);
        });

        Schema::table('stock_events', function (Blueprint $table) {
            $table->string('number', 32)->nullable(false)->change();
            $table->unique('number');
        });
    }

    public function down(): void
    {
        Schema::table('stock_events', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn('number');
        });
    }
};
