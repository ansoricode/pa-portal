<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_report_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('documents', function (Blueprint $table): void {
            $table->foreignId('financial_report_category_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
        });

        $categoryIds = [];

        DB::table('documents')
            ->where('category', 'keuangan')
            ->orderBy('id')
            ->chunkById(100, function ($documents) use (&$categoryIds): void {
                foreach ($documents as $document) {
                    $name = trim((string) $document->title);

                    if ($name === '') {
                        continue;
                    }

                    $key = Str::lower($name);
                    $categoryId = $categoryIds[$key] ?? null;

                    if ($categoryId === null) {
                        $categoryId = DB::table('financial_report_categories')->insertGetId([
                            'name' => $name,
                            'sort_order' => $document->sort_order,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $categoryIds[$key] = $categoryId;
                    }

                    DB::table('documents')
                        ->where('id', $document->id)
                        ->update(['financial_report_category_id' => $categoryId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropForeign(['financial_report_category_id']);
            $table->dropColumn('financial_report_category_id');
        });

        Schema::dropIfExists('financial_report_categories');
    }
};
