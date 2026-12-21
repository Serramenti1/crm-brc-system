<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterventoAssistenza extends Model
{
    protected $table = 'interventi_assistenza';

    protected $fillable = [
        'ordine_id',
        'commessa_id',
        'prodotti_testo',
        'descrizione',
        'in_garanzia',
        'data_segnalazione',
        'nessun_ricambio',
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
        'nessun_ricambio' => 'boolean',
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

    public function commessaDiretta()
    {
        return $this->belongsTo(Commessa::class, 'commessa_id');
    }

    // Commessa del ticket: quella dell'ordine se c'è, altrimenti quella scelta a mano
    public function commessaTicket()
    {
        return optional($this->ordine)->commessa ?? $this->commessaDiretta;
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

    public function ricambi()
    {
        return $this->hasMany(InterventoAssistenzaRicambio::class, 'intervento_id')->orderBy('id');
    }

    public function uscite()
    {
        return $this->hasMany(InterventoAssistenzaUscita::class, 'intervento_id')
            ->orderBy('data_uscita')
            ->orderBy('id');
    }

    // Esiste almeno un'uscita di tipo intervento (da qui l'elenco ricambi e' bloccato)
    public function haInterventi(): bool
    {
        return $this->uscite()->where('tipo', 'intervento')->exists();
    }

    /**
     * Fase ricambi, calcolata dall'elenco:
     *  - 'da_ordinare'  : nessun ricambio e nessuna conferma, oppure qualche ricambio non ordinato
     *  - 'in_attesa'    : tutti ordinati, qualcuno non arrivato
     *  - 'completa'     : nessun ricambio necessario, oppure tutti arrivati
     */
    public function faseRicambi(): string
    {
        $ricambi = $this->ricambi()->get();

        if ($ricambi->isEmpty()) {
            return $this->nessun_ricambio ? 'completa' : 'da_ordinare';
        }

        if ($ricambi->contains(fn ($r) => !$r->ordinato)) {
            return 'da_ordinare';
        }

        if ($ricambi->contains(fn ($r) => !$r->arrivato)) {
            return 'in_attesa';
        }

        return 'completa';
    }

    public function ricambiOk(): bool
    {
        return $this->faseRicambi() === 'completa';
    }

    public function totaleRicambi(): float
    {
        return round((float) $this->ricambi->sum(fn ($r) => $r->totaleCliente()), 2);
    }

    // Importo calcolato = ricambi + somma delle uscite. Richiede ricambi e uscite.materiali caricati.
    public function importoTotale(): float
    {
        return round(
            $this->totaleRicambi() + (float) $this->uscite->sum(fn ($u) => $u->totale()),
            2
        );
    }

    /**
     * Lo stato deriva sempre dall'elenco ricambi, dai flag e dalle uscite:
     * togliendo una spunta o eliminando un'uscita il ticket torna indietro da solo.
     * I sopralluoghi non contano come "intervento": servono solo a decidere i ricambi.
     */
    public function ricalcolaStato(): void
    {
        $uscite = $this->uscite()->get();
        $interventi = $uscite->where('tipo', 'intervento');
        $fase = $this->faseRicambi();

        if ($fase === 'da_ordinare') {
            $stato = 'aperto';
        } elseif ($fase === 'in_attesa') {
            $stato = 'attesa_ricambi';
        } elseif ($interventi->isEmpty()) {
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
