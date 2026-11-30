<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bug #1 (docs/BUG.md): deleting a supplier, product group or user used to
 * cascade into products, transaction items and stock histories, wiping out
 * sales history. Suppliers and product groups now use soft deletes, and the
 * foreign keys refuse hard deletes of rows that are still referenced.
 */
return new class extends Migration
{
    /**
     * Foreign keys switched from cascadeOnDelete to restrictOnDelete.
     *
     * @var array<int, array{0: string, 1: string, 2: string}>
     */
    private array $foreignKeys = [
        ['products', 'supplier_id', 'suppliers'],
        ['products', 'product_group_id', 'product_groups'],
        ['transactions', 'user_id', 'users'],
        ['transaction_items', 'product_id', 'products'],
        ['product_stock_histories', 'product_id', 'products'],
        ['product_stock_histories', 'user_id', 'users'],
    ];

    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('product_groups', function (Blueprint $table) {
            $table->softDeletes();
        });

        foreach ($this->foreignKeys as [$table, $column, $references]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $references) {
                $blueprint->dropForeign([$column]);
                $blueprint->foreign($column)->references('id')->on($references)
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->foreignKeys as [$table, $column, $references]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $references) {
                $blueprint->dropForeign([$column]);
                $blueprint->foreign($column)->references('id')->on($references)
                    ->cascadeOnDelete()
                    ->cascadeOnUpdate();
            });
        }

        Schema::table('product_groups', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
