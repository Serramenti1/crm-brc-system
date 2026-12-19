<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interventi_assistenza', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ordine_id')->index();
            $table->text('descrizione');
            $table->boolean('in_garanzia')->default(true);
            $table->date('data_segnalazione');

            // Ricambi
            $table->boolean('ricambi_verificati')->default(false);
            $table->boolean('servono_ricambi')->default(false);
            $table->string('note_ricambi', 255)->nullable();
            $table->boolean('ricambi_arrivati')->default(false);

            // Pagamento (solo fuori garanzia)
            $table->boolean('fattura_emessa')->default(false);
            $table->boolean('saldo_ricevuto')->default(false);

            $table->string('stato', 30)->default('aperto')->index();
            $table->timestamps();
        });

        Schema::create('intervento_assistenza_righe', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('intervento_id')->index();
            $table->unsignedBigInteger('riga_ordine_id')->index();
        });

        Schema::create('intervento_assistenza_uscite', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('intervento_id')->index();
            $table->date('data_uscita');
            $table->string('nota', 255)->nullable();
            $table->boolean('eseguita')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intervento_assistenza_uscite');
        Schema::dropIfExists('intervento_assistenza_righe');
        Schema::dropIfExists('interventi_assistenza');
    }
};
