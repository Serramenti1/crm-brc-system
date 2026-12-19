<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterventoAssistenzaUscita extends Model
{
    protected $table = 'intervento_assistenza_uscite';

    protected $fillable = [
        'intervento_id',
        'data_uscita',
        'nota',
        'eseguita',
    ];

    protected $casts = [
        'data_uscita' => 'date',
        'eseguita' => 'boolean',
    ];

    public function intervento()
    {
        return $this->belongsTo(InterventoAssistenza::class, 'intervento_id');
    }
}
