<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterventoAssistenzaMateriale extends Model
{
    protected $table = 'intervento_assistenza_materiali';

    // prezzo_unitario = prezzo al cliente (costo netto + ricarico), calcolato al salvataggio
    protected $fillable = [
        'uscita_id',
        'descrizione',
        'quantita',
        'costo_netto',
        'ricarico_percentuale',
        'prezzo_unitario',
    ];

    protected $casts = [
        'quantita' => 'decimal:2',
        'costo_netto' => 'decimal:2',
        'ricarico_percentuale' => 'decimal:2',
        'prezzo_unitario' => 'decimal:2',
    ];

    public function uscita()
    {
        return $this->belongsTo(InterventoAssistenzaUscita::class, 'uscita_id');
    }

    public function totale(): float
    {
        return round((float) $this->quantita * (float) $this->prezzo_unitario, 2);
    }
}
