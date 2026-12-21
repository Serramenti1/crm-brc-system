<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intervento_assistenza_uscite', function (Blueprint $table) {
            $table->string('tipo', 20)->default('intervento')->after('intervento_id');
            $table->unsignedSmallInteger('operai')->default(0)->after('nota');
            $table->decimal('ore', 5, 2)->default(0)->after('operai');
            $table->decimal('tariffa_oraria', 8, 2)->default(0)->after('ore');
            $table->decimal('diritto_chiamata', 10, 2)->default(0)->after('tariffa_oraria');
            $table->string('pdf_bollettino')->nullable()->after('diritto_chiamata');
        });

        Schema::create('intervento_assistenza_materiali', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('uscita_id')->index();
            $table->string('descrizione', 255);
            $table->decimal('quantita', 10, 2)->default(1);
            $table->decimal('prezzo_unitario', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('impostazioni_assistenza', function (Blueprint $table) {
            $table->id();
            $table->decimal('tariffa_oraria', 8, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impostazioni_assistenza');
        Schema::dropIfExists('intervento_assistenza_materiali');

        Schema::table('intervento_assistenza_uscite', function (Blueprint $table) {
            $table->dropColumn([
                'tipo',
                'operai',
                'ore',
                'tariffa_oraria',
                'diritto_chiamata',
                'pdf_bollettino',
            ]);
        });
    }
};
