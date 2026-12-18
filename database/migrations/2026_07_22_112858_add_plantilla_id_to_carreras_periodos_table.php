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
    public function up(): void
    {
        Schema::table('carreras_periodos', function (Blueprint $table) {
            $table->unsignedBigInteger('plantilla_acta_word_id')->nullable()->after('director_id');
            $table->foreign('plantilla_acta_word_id')->references('id')->on('plantillas_acta_word')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('carreras_periodos', function (Blueprint $table) {
            $table->dropForeign(['plantilla_acta_word_id']);
            $table->dropColumn('plantilla_acta_word_id');
        });
    }
};
