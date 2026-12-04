<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The fixed list the unit columns allowed before units became master data.
     * Only used to put the enum columns back in down().
     */
    private const LEGACY_UNITS = [
        'Ball', 'Botol', 'Box', 'Buah', 'Bungkus', 'Cup', 'Fls', 'Galon', 'Kg', 'Kit', 'Kotak',
        'Lembar', 'Liter', 'Lusin', 'Pack', 'PCS', 'Pot', 'Psg', 'Rim', 'Roll', 'Sack', 'Set',
        'Tabung', 'Tube', 'Vial', 'Tablet', 'Ampul', 'Kolf', 'Syringe', 'Pen', 'Blister',
        'Sachet', 'Stp', 'Str',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 30)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // One unit per name the products use (deleted products included), most
        // used first. An empty install gets its list from UnitSeeder instead.
        $now = now();
        $used = DB::table('products')
            ->select('unit')
            ->selectRaw('COUNT(*) as product_count')
            ->groupBy('unit')
            ->orderByDesc('product_count')
            ->orderBy('unit')
            ->pluck('unit');

        foreach ($used->values() as $index => $name) {
            DB::table('units')->insert([
                'name' => $name,
                'is_active' => true,
                'sort_order' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('unit_id')->nullable()->after('unit');
        });

        DB::table('products')->update([
            'unit_id' => DB::raw('(SELECT units.id FROM units WHERE units.name = products.unit)'),
        ]);

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('unit_id')->nullable(false)->change();

            // A unit still used by products cannot be hard-deleted; deactivate it instead.
            $table->foreign('unit_id')->references('id')->on('units')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('unit');
        });

        // A sale keeps the unit name it was sold in, as printed on the receipt;
        // it is only freed from the fixed list so new units can be sold.
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->string('unit', 30)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->enum('unit', self::LEGACY_UNITS)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->enum('unit', self::LEGACY_UNITS)->nullable()->after('stock');
        });

        DB::table('products')->update([
            'unit' => DB::raw('(SELECT units.name FROM units WHERE units.id = products.unit_id)'),
        ]);

        Schema::table('products', function (Blueprint $table) {
            $table->enum('unit', self::LEGACY_UNITS)->nullable(false)->change();
            $table->dropForeign(['unit_id']);
            $table->dropColumn('unit_id');
        });

        Schema::dropIfExists('units');
    }
};
