<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterventoAssistenza extends Model
{
    protected $table = 'interventi_assistenza';

    protected $fillable = [
        'ordine_id',
        'descrizione',
        'in_garanzia',
        'data_segnalazione',
        'ricambi_verificati',
        'servono_ricambi',
        'note_ricambi',
        'ricambi_arrivati',
        'fattura_emessa',
        'saldo_ricevuto',
        'stato',
    ];

    protected $casts = [
        'in_garanzia' => 'boolean',
        'data_segnalazione' => 'date',
        'ricambi_verificati' => 'boolean',
        'servono_ricambi' => 'boolean',
        'ricambi_arrivati' => 'boolean',
        'fattura_emessa' => 'boolean',
        'saldo_ricevuto' => 'boolean',
    ];

    public const STATI = [
        'aperto' => 'Aperti',
        'attesa_ricambi' => 'Attesa ricambi',
        'da_programmare' => 'Da programmare',
        'programmato' => 'Programmati',
        'attesa_saldo' => 'Attesa saldo',
        'chiuso' => 'Chiusi',
    ];

    public function ordine()
    {
        return $this->belongsTo(Ordine::class, 'ordine_id');
    }

    public function righe()
    {
        return $this->belongsToMany(
            RigaOrdine::class,
            'intervento_assistenza_righe',
            'intervento_id',
            'riga_ordine_id'
        );
    }

    public function uscite()
    {
        return $this->hasMany(InterventoAssistenzaUscita::class, 'intervento_id')
            ->orderBy('data_uscita')
            ->orderBy('id');
    }

    /**
     * Lo stato deriva sempre dai flag e dalle uscite:
     * togliendo una spunta o eliminando un'uscita il ticket torna indietro da solo.
     */
    public function ricalcolaStato(): void
    {
        $uscite = $this->uscite()->get();

        if (!$this->ricambi_verificati) {
            $stato = 'aperto';
        } elseif ($this->servono_ricambi && !$this->ricambi_arrivati) {
            $stato = 'attesa_ricambi';
        } elseif ($uscite->isEmpty()) {
            $stato = 'da_programmare';
        } elseif ($uscite->contains(fn ($u) => !$u->eseguita)) {
            $stato = 'programmato';
        } elseif ($this->in_garanzia) {
            $stato = 'chiuso';
        } else {
            $stato = $this->saldo_ricevuto ? 'chiuso' : 'attesa_saldo';
        }

        $this->stato = $stato;
        $this->save();
    }
}
