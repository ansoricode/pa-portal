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
        Schema::create('sakip_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('documents', function (Blueprint $table): void {
            $table->foreignId('sakip_category_id')->nullable()->constrained()->nullOnDelete();
        });

        $categoryIds = [];
        DB::table('documents')->where('category', 'sakip')->orderBy('id')
            ->chunkById(100, function ($documents) use (&$categoryIds): void {
                foreach ($documents as $document) {
                    $name = trim((string) $document->title);
                    if ($name === '') {
                        continue;
                    }

                    $key = Str::lower($name);
                    if (! isset($categoryIds[$key])) {
                        $categoryIds[$key] = DB::table('sakip_categories')->where('name', $name)->value('id')
                            ?? DB::table('sakip_categories')->insertGetId([
                                'name' => $name,
                                'sort_order' => $document->sort_order,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                    }

                    DB::table('documents')->where('id', $document->id)
                        ->update(['sakip_category_id' => $categoryIds[$key]]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropForeign(['sakip_category_id']);
            $table->dropColumn('sakip_category_id');
        });

        Schema::dropIfExists('sakip_categories');
    }
};
