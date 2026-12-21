<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImpostazioneAssistenza extends Model
{
    protected $table = 'impostazioni_assistenza';

    protected $fillable = ['tariffa_oraria', 'ricarico_ricambi'];

    protected $casts = [
        'tariffa_oraria' => 'decimal:2',
        'ricarico_ricambi' => 'decimal:2',
    ];

    /**
     * Riga unica delle impostazioni assistenza (la crea se manca).
     */
    public static function corrente(): self
    {
        return static::first() ?? static::create(['tariffa_oraria' => 0, 'ricarico_ricambi' => 50]);
    }

    public static function tariffa(): float
    {
        return (float) static::corrente()->tariffa_oraria;
    }

    public static function ricarico(): float
    {
        return (float) static::corrente()->ricarico_ricambi;
    }
}
