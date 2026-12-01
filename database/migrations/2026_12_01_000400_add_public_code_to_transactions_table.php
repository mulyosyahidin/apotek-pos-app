<?php

use App\Support\PublicReceiptCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The 6-character code of a sale's online receipt (https://<domain>/n/<code>)
 * and when an admin turned that link off. Codes are case-sensitive
 * ("hsgA78" and "HSGA78" are different receipts), so on MySQL the column uses
 * a binary collation; SQLite compares text case-sensitively already.
 *
 * Sales made before this migration are given a random code here as well.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->char('public_code', 6)->nullable()->after('id');
            $table->timestamp('public_code_disabled_at')->nullable()->after('public_code');
        });

        // Set apart so Larastan, which reads columns from migrations, still
        // sees the column above.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE transactions MODIFY public_code CHAR(6) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL');
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->unique('public_code');
        });

        $this->fillExistingSales();
    }

    /**
     * Give every existing sale a random code, so old receipts get an online
     * link too. Codes already handed out are tracked in memory so no two
     * sales share one; the unique index is the final guard. One UPDATE per
     * 500 sales keeps this quick on tens of thousands of rows.
     */
    private function fillExistingSales(): void
    {
        $used = array_fill_keys(
            DB::table('transactions')->whereNotNull('public_code')->pluck('public_code')->all(),
            true,
        );

        DB::table('transactions')
            ->whereNull('public_code')
            ->select('id')
            ->chunkById(500, function ($sales) use (&$used) {
                $cases = [];
                $bindings = [];
                $ids = [];

                foreach ($sales as $sale) {
                    do {
                        $code = PublicReceiptCode::generate();
                    } while (isset($used[$code]));

                    $used[$code] = true;
                    $cases[] = 'WHEN ? THEN ?';
                    array_push($bindings, $sale->id, $code);
                    $ids[] = $sale->id;
                }

                $placeholders = implode(', ', array_fill(0, count($ids), '?'));

                DB::update(
                    'UPDATE transactions SET public_code = CASE id '.implode(' ', $cases).' END WHERE id IN ('.$placeholders.')',
                    [...$bindings, ...$ids],
                );
            });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['public_code']);
            $table->dropColumn(['public_code', 'public_code_disabled_at']);
        });
    }
};
