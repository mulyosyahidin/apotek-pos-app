<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The return deadline is set in days instead of months. Limits already saved
 * are converted at 30 days a month, both on suppliers and in the settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            // NULL means the default of App\Services\ExpirySettings.
            $table->unsignedSmallInteger('return_days_before_expiry')->nullable();
        });

        DB::table('suppliers')
            ->whereNotNull('return_months_before_expiry')
            ->update(['return_days_before_expiry' => DB::raw('return_months_before_expiry * 30')]);

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('return_months_before_expiry');
        });

        $this->convertDefault('expiry.default_return_months', 'expiry.default_return_days', fn (int $months) => $months * 30);
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedTinyInteger('return_months_before_expiry')->nullable();
        });

        DB::table('suppliers')
            ->whereNotNull('return_days_before_expiry')
            ->get(['id', 'return_days_before_expiry'])
            ->each(fn ($supplier) => DB::table('suppliers')->where('id', $supplier->id)->update([
                'return_months_before_expiry' => min(12, (int) round($supplier->return_days_before_expiry / 30)),
            ]));

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('return_days_before_expiry');
        });

        $this->convertDefault('expiry.default_return_days', 'expiry.default_return_months', fn (int $days) => min(12, (int) round($days / 30)));
    }

    private function convertDefault(string $from, string $to, Closure $convert): void
    {
        $value = DB::table('settings')->where('key', $from)->value('value');

        if ($value === null) {
            return;
        }

        DB::table('settings')->where('key', $from)->update(['key' => $to, 'value' => (string) $convert((int) $value)]);
    }
};
