@include('partials.menu')

@php
    $ordine = $intervento->ordine;
    $commessa = optional($ordine)->commessa;
    $cliente = optional($commessa)->cliente;
    $nomeCliente = $cliente ? trim($cliente->cognome . ' ' . $cliente->nome) : '-';
    $stato = $intervento->stato;
    $chiuso = $stato == 'chiuso';
    $ricambiOk = $intervento->ricambi_verificati
        && (!$intervento->servono_ricambi || $intervento->ricambi_arrivati);

    $cardStyle = 'border:1px solid #ddd; border-radius:8px; padding:14px 16px; margin-bottom:16px; background:#fff;';
@endphp

<div class="container">

    <h1>
        Assistenza #{{ $intervento->id }}
        <span style="font-size:16px; color:#555;">
            - {{ \App\Models\InterventoAssistenza::STATI[$stato] }}
        </span>
    </h1>

    <p><a href="/assistenza/stato/{{ $stato }}">&larr; Torna alla lista</a></p>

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

    @if($errors->any())
        <div style="background:#f8d7da; color:#721c24; padding:10px 14px; border-radius:6px; margin-bottom:12px;">
            @foreach($errors->all() as $e)
                <div>{{ $e }}</div>
            @endforeach
        </div>
    @endif

    {{-- ===================================================== --}}
    {{-- DATI TICKET --}}
    {{-- ===================================================== --}}
    <div style="{{ $cardStyle }}">
        <div><strong>Cliente:</strong> {{ $nomeCliente }}
            @if($cliente && $cliente->telefono) - {{ $cliente->telefono }} @endif
        </div>
        <div>
            <strong>Cantiere:</strong>
            {{ $commessa->indirizzo_lavoro ?? '-' }}
            {{ !empty($commessa->citta_lavoro) ? '- ' . $commessa->citta_lavoro : '' }}
        </div>
        <div>
            <strong>Ordine:</strong>
            @if($ordine) <a href="/ordini/{{ $ordine->id }}">{{ $ordine->numero }}</a> @else - @endif
        </div>
        <div><strong>Segnalato il:</strong> {{ $intervento->data_segnalazione->format('d/m/Y') }}</div>
        <div>
            <strong>Garanzia:</strong>
            @if($intervento->in_garanzia)
                <span style="color:#198754; font-weight:bold;">In garanzia (nessun pagamento)</span>
            @else
                <span style="color:#dc3545; font-weight:bold;">A pagamento</span>
            @endif
        </div>

        <div style="margin-top:10px;"><strong>Problema segnalato:</strong></div>
        <div style="white-space:pre-line;">{{ $intervento->descrizione }}</div>

        <div style="margin-top:10px;"><strong>Prodotti interessati:</strong></div>
        <ul style="margin:4px 0 0 18px;">
            @foreach($intervento->righe as $riga)
                <li>
                    {{ $riga->descrizione }}
                    @if($riga->quantita) (q.tà {{ rtrim(rtrim(number_format($riga->quantita, 2, ',', ''), '0'), ',') }}) @endif
                    @if($riga->fornitore) - {{ $riga->fornitore->ragione_sociale }} @endif
                </li>
            @endforeach
        </ul>
    </div>

    {{-- ===================================================== --}}
    {{-- CHIUSO --}}
    {{-- ===================================================== --}}
    @if($chiuso)
        <div style="{{ $cardStyle }} background:#e9f7ef; border-color:#b7e1c6;">
            <strong>✔ Ticket chiuso.</strong>
            <form method="POST" action="/assistenza/{{ $intervento->id }}/riapri"
                  style="display:inline; margin-left:12px;"
                  onsubmit="return confirm('Riaprire questo ticket?')">
                @csrf
                <button type="submit" class="btn btn-azione">Riapri ticket</button>
            </form>
        </div>
    @endif

    {{-- ===================================================== --}}
    {{-- 1. RICAMBI --}}
    {{-- ===================================================== --}}
    <div style="{{ $cardStyle }}">
        <h3 style="margin-top:0;">1. Ricambi</h3>

        @if(!$intervento->ricambi_verificati)

            <form method="POST" action="/assistenza/{{ $intervento->id }}/ricambi">
                @csrf

                <label id="label_servono">
                    <input type="checkbox" name="servono_ricambi" value="1"
                           onchange="toggleRicambi(this)">
                    Servono ricambi
                </label>

                <div id="box_note_ricambi" style="display:none; margin-top:6px;">
                    <input type="text" name="note_ricambi" maxlength="255"
                           placeholder="Es. cerniera sinistra, guarnizione" style="width:320px;">
                </div>

                <br>

                <button type="submit" class="btn btn-azione">Conferma verifica ricambi</button>
            </form>

        @else

            @if($intervento->servono_ricambi)
                <div>
                    <strong>Servono ricambi:</strong>
                    {{ $intervento->note_ricambi ?: 'nessuna nota' }}
                </div>

                @if(in_array($stato, ['attesa_ricambi', 'da_programmare']))
                    <form method="POST" action="/assistenza/{{ $intervento->id }}/ricambi-arrivati"
                          style="margin-top:8px;">
                        @csrf
                        <label>
                            <input type="checkbox" name="ricambi_arrivati" value="1"
                                   {{ $intervento->ricambi_arrivati ? 'checked' : '' }}>
                            Ricambi arrivati
                        </label>
                        <button type="submit" class="btn btn-azione" style="margin-left:10px;">Salva</button>
                    </form>
                @else
                    <div>Ricambi arrivati: {{ $intervento->ricambi_arrivati ? 'sì' : 'no' }}</div>
                @endif
            @else
                <div>Nessun ricambio necessario.</div>
            @endif

            @if(in_array($stato, ['attesa_ricambi', 'da_programmare']))
                <form method="POST" action="/assistenza/{{ $intervento->id }}/rivedi-ricambi"
                      style="margin-top:8px;"
                      onsubmit="return confirm('Annullare la verifica ricambi e tornare in Aperto?')">
                    @csrf
                    <button type="submit" class="btn btn-azione">Rivedi verifica ricambi</button>
                </form>
            @endif

        @endif
    </div>

    {{-- ===================================================== --}}
    {{-- 2. USCITE --}}
    {{-- ===================================================== --}}
    @if($ricambiOk)
        <div style="{{ $cardStyle }}">
            <h3 style="margin-top:0;">2. Uscite</h3>

            @if($intervento->uscite->isEmpty())
                <p>Nessuna uscita programmata.</p>
            @else
                @php $modificabili = in_array($stato, ['programmato', 'attesa_saldo']); @endphp

                <form id="form_uscite" method="POST" action="/assistenza/{{ $intervento->id }}/uscite/aggiorna">
                    @csrf

                    <table class="tabella-lista" style="margin-bottom:10px;">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Nota</th>
                                <th>Eseguita</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($intervento->uscite as $u)
                            <tr>
                                <td>{{ $u->data_uscita->format('d/m/Y') }}</td>
                                <td>{{ $u->nota ?: '-' }}</td>
                                <td>
                                    @if($modificabili)
                                        <input type="checkbox" name="eseguite[]" value="{{ $u->id }}"
                                               {{ $u->eseguita ? 'checked' : '' }}>
                                    @else
                                        {{ $u->eseguita ? '✔' : '-' }}
                                    @endif
                                </td>
                                <td>
                                    @if(!$chiuso)
                                        <button type="submit" form="form_elimina_uscita_{{ $u->id }}"
                                                class="btn btn-elimina"
                                                onclick="return confirm('Eliminare questa uscita?')">🗑️</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>

                    @if($modificabili)
                        <button type="submit" class="btn btn-azione">Salva uscite</button>
                    @endif
                </form>

                @foreach($intervento->uscite as $u)
                    @if(!$chiuso)
                        <form id="form_elimina_uscita_{{ $u->id }}" method="POST"
                              action="/assistenza/uscite/{{ $u->id }}/elimina"
                              style="display:none;">
                            @csrf
                        </form>
                    @endif
                @endforeach
            @endif

            {{-- AGGIUNGI USCITA --}}
            <form method="POST" action="/assistenza/{{ $intervento->id }}/uscite" style="margin-top:12px;">
                @csrf
                <strong>{{ $chiuso ? 'Nuova uscita (riapre il ticket)' : 'Aggiungi uscita' }}</strong><br>
                <input type="date" name="data_uscita" required>
                <input type="text" name="nota" maxlength="255" placeholder="Nota (facoltativa)" style="width:260px;">
                <button type="submit" class="btn btn-azione">Aggiungi uscita</button>
            </form>
        </div>
    @endif

    {{-- ===================================================== --}}
    {{-- 3. PAGAMENTO --}}
    {{-- ===================================================== --}}
    @if($ricambiOk && $intervento->uscite->isNotEmpty() && !$intervento->uscite->contains(fn($u) => !$u->eseguita))
        <div style="{{ $cardStyle }}">
            <h3 style="margin-top:0;">3. Pagamento</h3>

            @if($intervento->in_garanzia)
                <p>Prodotto in garanzia: nessun pagamento da tracciare.</p>
            @elseif($stato == 'attesa_saldo')
                <form method="POST" action="/assistenza/{{ $intervento->id }}/pagamento">
                    @csrf
                    <label>
                        <input type="checkbox" name="fattura_emessa" value="1"
                               {{ $intervento->fattura_emessa ? 'checked' : '' }}>
                        Fattura emessa
                    </label>
                    <br>
                    <label>
                        <input type="checkbox" name="saldo_ricevuto" value="1"
                               {{ $intervento->saldo_ricevuto ? 'checked' : '' }}>
                        Saldo ricevuto
                    </label>
                    <br><br>
                    <button type="submit" class="btn btn-azione">Salva pagamento</button>
                </form>
            @else
                <div>Fattura emessa: {{ $intervento->fattura_emessa ? 'sì' : 'no' }}</div>
                <div>Saldo ricevuto: {{ $intervento->saldo_ricevuto ? 'sì' : 'no' }}</div>
            @endif
        </div>
    @endif

    {{-- ELIMINA TICKET --}}
    <form method="POST" action="/assistenza/{{ $intervento->id }}"
          onsubmit="return confirm('Eliminare definitivamente questo ticket?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-elimina">Elimina ticket</button>
    </form>

</div>

<script>
function toggleRicambi(checkbox) {
    let box = document.getElementById('box_note_ricambi');
    box.style.display = checkbox.checked ? 'block' : 'none';
    if (checkbox.checked) {
        box.querySelector('input').focus();
    }
}
</script>
