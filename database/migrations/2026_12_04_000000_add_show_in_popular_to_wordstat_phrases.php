<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wordstat_phrases', function (Blueprint $table) {
            $table->boolean('show_in_popular')->default(false);
        });

        $currentPopularPhraseIds = DB::table('wordstat_phrases')
            ->leftJoin('wordstat_phrase_stats', function ($join) {
                $join->on('wordstat_phrase_stats.phrase_id', '=', 'wordstat_phrases.id')
                    ->where('wordstat_phrase_stats.type', '=', 'monthly');
            })
            ->groupBy('wordstat_phrases.id')
            ->orderByRaw('MAX(wordstat_phrase_stats.value) DESC')
            ->limit(10)
            ->pluck('wordstat_phrases.id');

        DB::table('wordstat_phrases')
            ->whereIn('id', $currentPopularPhraseIds)
            ->update(['show_in_popular' => true]);
    }

    public function down(): void
    {
        Schema::table('wordstat_phrases', function (Blueprint $table) {
            $table->dropColumn('show_in_popular');
        });
    }
};
