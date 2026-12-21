@include('partials.menu')

<div class="container">

    <h1>Assistenza</h1>

    @if(session('success'))
        <div style="background:#d4edda; color:#155724; padding:10px 14px; border-radius:6px; margin-bottom:12px;">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div style="background:#f8d7da; color:#721c24; padding:10px 14px; border-radius:6px; margin-bottom:12px;">
            {{ session('error') }}
        </div>
    @endif

    <div style="display:flex; align-items:center; gap:16px; margin-bottom:10px; flex-wrap:wrap;">
        <h2 style="margin:0;">{{ \App\Models\InterventoAssistenza::STATI[$stato] }}</h2>
        <button type="button" class="btn btn-azione" style="width:auto; white-space:nowrap;"
                onclick="apriNuovoTicket()">+ Nuovo ticket</button>
    </div>

    <table class="tabella-lista">
        <thead>
            <tr>
                <th>Ticket</th>
                <th>Ordine</th>
                <th>Cliente</th>
                <th>Cantiere</th>
                <th>Prodotti</th>
                <th>Garanzia</th>
                <th>Segnalato</th>
                <th>Dettaglio</th>
                <th>Azioni</th>
            </tr>
        </thead>
        <tbody>
        @forelse($interventi as $i)
            @php
                $commessa = $i->commessaTicket();
                $cliente = optional($commessa)->cliente;
                $prossima = $i->uscite->where('eseguita', false)->first();
            @endphp
            <tr>
                <td>#{{ $i->id }}</td>
                <td>
                    @if($i->ordine)
                        <a href="/ordini/{{ $i->ordine->id }}">{{ $i->ordine->numero }}</a>
                    @else
                        -
                    @endif
                </td>
                <td>{{ $cliente ? trim($cliente->cognome . ' ' . $cliente->nome) : '-' }}</td>
                <td>
                    {{ $commessa->indirizzo_lavoro ?? '' }}
                    {{ !empty($commessa->citta_lavoro) ? '- ' . $commessa->citta_lavoro : '' }}
                </td>
                <td>
                    @foreach($i->righe as $riga)
                        <div>{{ $riga->descrizione }}</div>
                    @endforeach
                    @if($i->righe->isEmpty() && $i->prodotti_testo)
                        <div>{{ \Illuminate\Support\Str::limit($i->prodotti_testo, 60) }}</div>
                    @endif
                </td>
                <td>
                    @if($i->in_garanzia)
                        <span style="color:#198754; font-weight:bold;">In garanzia</span>
                    @else
                        <span style="color:#dc3545; font-weight:bold;">A pagamento</span>
                    @endif
                </td>
                <td>{{ $i->data_segnalazione->format('d/m/Y') }}</td>
                <td>
                    @if($i->stato == 'aperto' && $i->ricambi->isNotEmpty())
                        Ricambi ordinati: {{ $i->ricambi->where('ordinato', true)->count() }} di {{ $i->ricambi->count() }}
                    @elseif($i->stato == 'aperto' && $i->uscite->where('tipo', 'sopralluogo')->where('eseguita', false)->isNotEmpty())
                        <strong>Sopralluogo: {{ $i->uscite->where('tipo', 'sopralluogo')->where('eseguita', false)->first()->data_uscita->format('d/m/Y') }}</strong>
                    @elseif($i->stato == 'attesa_ricambi')
                        Ricambi arrivati: {{ $i->ricambi->where('arrivato', true)->count() }} di {{ $i->ricambi->count() }}
                    @elseif($i->stato == 'programmato' && $prossima)
                        <strong>Uscita: {{ $prossima->data_uscita->format('d/m/Y') }}</strong>
                    @elseif($i->stato == 'attesa_saldo')
                        {{ $i->fattura_emessa ? 'Fattura emessa, saldo da ricevere' : 'Fattura da emettere' }}
                        - {{ number_format($i->importoTotale(), 2, ',', '.') }} €
                    @else
                        {{ \Illuminate\Support\Str::limit($i->descrizione, 60) }}
                    @endif
                </td>
                <td class="azioni">
                    <div class="azioni-bottoni">
                        <a href="/assistenza/{{ $i->id }}" class="btn btn-azione">Apri</a>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="9" style="text-align:center; padding:20px;">
                    Nessun intervento in questo stato.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>

</div>

@include('assistenza._modale_nuovo')
