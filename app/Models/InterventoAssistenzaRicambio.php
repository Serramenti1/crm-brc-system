<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterventoAssistenzaRicambio extends Model
{
    protected $table = 'intervento_assistenza_ricambi';

    protected $fillable = [
        'intervento_id',
        'codice',
        'descrizione',
        'quantita',
        'costo_netto',
        'ricarico_percentuale',
        'prezzo_cliente',
        'ordinato',
        'arrivato',
    ];

    protected $casts = [
        'quantita' => 'decimal:2',
        'costo_netto' => 'decimal:2',
        'ricarico_percentuale' => 'decimal:2',
        'prezzo_cliente' => 'decimal:2',
        'ordinato' => 'boolean',
        'arrivato' => 'boolean',
    ];

    public function intervento()
    {
        return $this->belongsTo(InterventoAssistenza::class, 'intervento_id');
    }

    // Prezzo unitario al cliente = costo netto + ricarico %
    public static function calcolaPrezzoCliente($costoNetto, $ricarico): float
    {
        return round((float) $costoNetto * (1 + ((float) $ricarico / 100)), 2);
    }

    public function totaleCliente(): float
    {
        return round((float) $this->quantita * (float) $this->prezzo_cliente, 2);
    }

    public function totaleCosto(): float
    {
        return round((float) $this->quantita * (float) $this->costo_netto, 2);
    }
}
