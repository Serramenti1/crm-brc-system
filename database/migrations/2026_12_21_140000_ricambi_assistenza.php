<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ticket: "nessun ricambio necessario" confermato
        Schema::table('interventi_assistenza', function (Blueprint $table) {
            $table->boolean('nessun_ricambio')->default(false)->after('data_segnalazione');
        });

        // Ticket gia' verificati senza ricambi nel vecchio sistema
        DB::table('interventi_assistenza')
            ->where('ricambi_verificati', 1)
            ->where('servono_ricambi', 0)
            ->update(['nessun_ricambio' => 1]);

        // Elenco ricambi del ticket
        Schema::create('intervento_assistenza_ricambi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('intervento_id')->index();
            $table->string('codice', 100)->nullable();
            $table->string('descrizione', 255);
            $table->decimal('quantita', 10, 2)->default(1);
            $table->decimal('costo_netto', 10, 2)->default(0);
            $table->decimal('ricarico_percentuale', 6, 2)->default(0);
            $table->decimal('prezzo_cliente', 10, 2)->default(0);
            $table->boolean('ordinato')->default(false);
            $table->boolean('arrivato')->default(false);
            $table->timestamps();
        });

        // Materiali dell'uscita: anche qui costo netto + ricarico
        Schema::table('intervento_assistenza_materiali', function (Blueprint $table) {
            $table->decimal('costo_netto', 10, 2)->default(0)->after('quantita');
            $table->decimal('ricarico_percentuale', 6, 2)->default(0)->after('costo_netto');
        });

        // I materiali gia' inseriti: il vecchio prezzo diventa il costo, ricarico 0
        DB::table('intervento_assistenza_materiali')->update([
            'costo_netto' => DB::raw('prezzo_unitario'),
        ]);

        // Ricarico predefinito per ricambi e materiali
        Schema::table('impostazioni_assistenza', function (Blueprint $table) {
            $table->decimal('ricarico_ricambi', 6, 2)->default(50)->after('tariffa_oraria');
        });
    }

    public function down(): void
    {
        Schema::table('impostazioni_assistenza', function (Blueprint $table) {
            $table->dropColumn('ricarico_ricambi');
        });

        Schema::table('intervento_assistenza_materiali', function (Blueprint $table) {
            $table->dropColumn(['costo_netto', 'ricarico_percentuale']);
        });

        Schema::dropIfExists('intervento_assistenza_ricambi');

        Schema::table('interventi_assistenza', function (Blueprint $table) {
            $table->dropColumn('nessun_ricambio');
        });
    }
};
