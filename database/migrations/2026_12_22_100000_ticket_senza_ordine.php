<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interventi_assistenza', function (Blueprint $table) {
            // Il ticket può nascere anche su una commessa senza ordine
            $table->unsignedBigInteger('ordine_id')->nullable()->change();
            $table->unsignedBigInteger('commessa_id')->nullable()->index()->after('ordine_id');
            $table->text('prodotti_testo')->nullable()->after('descrizione');
        });

        // Ticket già esistenti: copia la commessa dall'ordine
        DB::statement('UPDATE interventi_assistenza SET commessa_id = (SELECT commessa_id FROM ordini WHERE ordini.id = interventi_assistenza.ordine_id) WHERE ordine_id IS NOT NULL AND commessa_id IS NULL');
    }

    public function down(): void
    {
        Schema::table('interventi_assistenza', function (Blueprint $table) {
            $table->dropColumn(['commessa_id', 'prodotti_testo']);
        });
    }
};
