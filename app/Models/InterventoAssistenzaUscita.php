<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterventoAssistenzaUscita extends Model
{
    protected $table = 'intervento_assistenza_uscite';

    protected $fillable = [
        'intervento_id',
        'tipo',
        'data_uscita',
        'nota',
        'eseguita',
        'operai',
        'ore',
        'tariffa_oraria',
        'diritto_chiamata',
        'pdf_bollettino',
    ];

    protected $casts = [
        'data_uscita' => 'date',
        'eseguita' => 'boolean',
        'operai' => 'integer',
        'ore' => 'decimal:2',
        'tariffa_oraria' => 'decimal:2',
        'diritto_chiamata' => 'decimal:2',
    ];

    public function intervento()
    {
        return $this->belongsTo(InterventoAssistenza::class, 'intervento_id');
    }

    public function materiali()
    {
        return $this->hasMany(InterventoAssistenzaMateriale::class, 'uscita_id')->orderBy('id');
    }

    public function isSopralluogo(): bool
    {
        return $this->tipo === 'sopralluogo';
    }

    // Ore totali = operai x ore per operaio (es. 2 operai x 2 ore = 4)
    public function oreTotali(): float
    {
        return round((int) $this->operai * (float) $this->ore, 2);
    }

    public function costoManodopera(): float
    {
        return round($this->oreTotali() * (float) $this->tariffa_oraria, 2);
    }

    public function totaleMateriali(): float
    {
        return round((float) $this->materiali->sum(fn ($m) => $m->totale()), 2);
    }

    public function totale(): float
    {
        return round(
            $this->costoManodopera() + (float) $this->diritto_chiamata + $this->totaleMateriali(),
            2
        );
    }
}
