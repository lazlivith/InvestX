<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('news', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('ticker')->index(); // Pour lier la news à une action (AAPL, TSLA, etc.)
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('url');
            $table->timestamp('published_at');

            // --- PARTIE DATA SCIENCE (Le Bonus) ---
            // Score NLP Classique (ex: TextBlob/VADER) : souvent entre -1 et 1
            $table->decimal('nlp_score', 5, 4)->nullable();

            // Score LLM (ex: Gemini/GPT) : pour comparer la précision
            $table->decimal('llm_score', 5, 4)->nullable();

            // Comparaison qualitative (Ex: "Positive", "Negative", "Neutral")
            $table->string('sentiment_label')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('news');
    }
};
