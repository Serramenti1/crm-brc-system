@include('partials.menu')

@php
    $titoliStato = [
        'preparazione_contratto' => 'Preparazione contratto',
        'in_lavorazione' => 'Ordini in lavorazione',
        'completo_attesa_merce' => 'Ordini in attesa merce',
        'attesa_saldo_merce' => 'Ordini in attesa saldo merce',
        'programmare_posa' => 'Ordini da programmare posa',
        'concluso' => 'Posa in corso',
        'archiviato' => 'Conclusi attesa saldo',
    ];

    $statoCorrente = $stato ?? 'preparazione_contratto';

    // Attesa merce: in cima gli ordini con piu' righe arrivate
    if ($statoCorrente == 'completo_attesa_merce' && $ordini instanceof \Illuminate\Support\Collection) {
        $ordini = $ordini->sortBy(function ($o) {
            $totali = $o->righe->count();

            $percentuale = $totali > 0
                ? $o->righe->where('merce_arrivata', 1)->count() / $totali
                : 0;

            return [-$percentuale, $o->id];
        })->values();
    }
@endphp

<div class="container">

    <h1>{{ $titoliStato[$statoCorrente] ?? 'Lista Ordini' }}</h1>

    @if(session('success'))
        <p style="color:green;">{{ session('success') }}</p>
    @endif

    @if(session('error'))
        <p style="color:red;">{{ session('error') }}</p>
    @endif

    <table class="tabella-lista">

        <tr>
            <th>Numero</th>
            <th>Cliente</th>

            @if($statoCorrente == 'completo_attesa_merce')
                <th>Stampa doc.</th>
            @endif

            <th>Commessa</th>
            <th>Tipo intervento</th>

            {{-- ===================================================== --}}
            {{-- INIZIO COLONNA VARIABILE LISTA ORDINI --}}
            {{-- ===================================================== --}}

            @if($statoCorrente == 'programmare_posa')

                <th>Autoscala</th>

            {{-- NASCONDI TOTALE IVATO --}}
            @elseif(
                $statoCorrente == 'in_lavorazione' ||
                $statoCorrente == 'completo_attesa_merce'
            )

            @else

                <th>Totale Cliente Ivato</th>

            @endif

            {{-- ===================================================== --}}
            {{-- FINE COLONNA VARIABILE LISTA ORDINI --}}
            {{-- ===================================================== --}}

            <th>Stato</th>

            @if($statoCorrente == 'attesa_saldo_merce')
                <th>Richiesto sal</th>
            @endif

            <th>Azioni</th>
        </tr>

        @forelse($ordini as $ordine)

            <tr>

                <td>
                    <strong>{{ $ordine->numero }}</strong>
                </td>

                <td>
                    {{ $ordine->commessa && $ordine->commessa->cliente
                        ? $ordine->commessa->cliente->nomeVisualizzato()
                        : '' }}
                </td>

                @if($statoCorrente == 'completo_attesa_merce')
                    <td style="text-align:center;">
                        <form method="POST" action="/ordini/{{ $ordine->id }}/toggle-documenti-stampati" onsubmit="event.preventDefault(); this.submit();">
                            @csrf
                            <input type="checkbox"
                                   onchange="this.form.submit()"
                                   {{ $ordine->documenti_stampati ? 'checked' : '' }}>
                        </form>
                    </td>
                @endif

                <td>
                    @if($ordine->commessa)

                        {{ $ordine->commessa->titolo }}

                        <br>

                        <small>
                            {{ $ordine->commessa->indirizzo_lavoro }}

                            @if($ordine->commessa->citta_lavoro)
                                - {{ $ordine->commessa->citta_lavoro }}
                            @endif
                        </small>

                    @endif
                </td>

                <td>
                    {{ $ordine->commessa?->tipoIntervento?->nome }}
                </td>

                {{-- ===================================================== --}}
                {{-- INIZIO CELLA VARIABILE LISTA ORDINI --}}
                {{-- ===================================================== --}}

                @if($statoCorrente == 'programmare_posa')

                    <td>

                        @if($ordine->commessa && $ordine->commessa->autoscala)

                            <span style="color:red; font-weight:bold;">
                                SI
                            </span>

                        @else

                            <span style="color:green; font-weight:bold;">
                                NO
                            </span>

                        @endif

                    </td>

                {{-- NASCONDI TOTALE IVATO --}}
                @elseif(
                    $statoCorrente == 'in_lavorazione' ||
                    $statoCorrente == 'completo_attesa_merce'
                )

                @else

                    <td>
                        {{ number_format($ordine->totale_con_iva ?? 0, 2, ',', '.') }} €
                    </td>

                @endif

                {{-- ===================================================== --}}
                {{-- FINE CELLA VARIABILE LISTA ORDINI --}}
                {{-- ===================================================== --}}

                <td>
                    @if($ordine->stato == 'preparazione_contratto')
                        Preparazione contratto
                    @elseif($ordine->stato == 'in_lavorazione')
                        In lavorazione
                    @elseif($ordine->stato == 'completo_attesa_merce')
                        @php
                            $righeTotali = $ordine->righe->count();
                            $righeArrivate = $ordine->righe->where('merce_arrivata', 1)->count();

                            $percentualeArrivate = $righeTotali > 0
                                ? round(($righeArrivate / $righeTotali) * 100)
                                : 0;

                            if ($righeArrivate == 0) {
                                $coloreAvanzamento = '#6b7280';
                            } elseif ($righeArrivate < $righeTotali) {
                                $coloreAvanzamento = '#fd7e14';
                            } else {
                                $coloreAvanzamento = '#28a745';
                            }
                        @endphp
                        Attesa merce
                        <br>
                        <small style="color:{{ $coloreAvanzamento }}; font-weight:bold;">
                            Arrivate: {{ $righeArrivate }} di {{ $righeTotali }} ({{ $percentualeArrivate }}%)
                        </small>
                        <div style="width:130px; height:8px; background:#e5e7eb; border-radius:4px; margin-top:4px; overflow:hidden;">
                            <div style="width:{{ $percentualeArrivate }}%; height:100%; background:{{ $coloreAvanzamento }};"></div>
                        </div>
                    @elseif($ordine->stato == 'attesa_saldo_merce')
                        Attesa saldo merce

                        @php
                            $righeMancanti = $ordine->righe->where('merce_parziale', 1)->count();
                        @endphp

                        @if($righeMancanti > 0)
                            <br>
                            <small style="color:#fd7e14; font-weight:bold;">
                                ⚠ Manca merce ({{ $righeMancanti }} {{ $righeMancanti == 1 ? 'riga' : 'righe' }})
                            </small>
                        @endif
                    @elseif($ordine->stato == 'programmare_posa')
                        Programmare posa
                    @elseif($ordine->stato == 'concluso')
                        Posa in corso
                    @elseif($ordine->stato == 'archiviato')
                        Conclusi attesa saldo
                    @else
                        {{ $ordine->stato }}
                    @endif

                    @if($ordine->stato == 'preparazione_contratto')

                        <br>

                        <div style="display:flex; flex-direction:column; gap:4px; margin-top:6px;">

                            <small style="color:{{ $ordine->rilievo_effettuato ? 'green' : 'red' }}; font-weight:bold;">
                                RILIEVO EFFETTUATO:
                                {{ $ordine->rilievo_effettuato ? 'Sì' : 'No' }}
                            </small>

                            <small style="color:{{ $ordine->contratto_firmato ? 'green' : 'red' }}; font-weight:bold;">
                                CONTRATTO FIRMATO :
                                {{ $ordine->contratto_firmato ? 'Sì' : 'No' }}
                            </small>

                            <small style="color:{{ $ordine->acconto_versato ? 'green' : 'red' }}; font-weight:bold;">
                                ACCONTO VERSATO:
                                {{ $ordine->acconto_versato ? 'Sì' : 'No' }}
                            </small>

                        </div>

                    @endif
                </td>

                @if($statoCorrente == 'attesa_saldo_merce')
                    <td style="text-align:center;">
                        <form method="POST" action="/ordini/{{ $ordine->id }}/toggle-richiesto-sal" onsubmit="event.preventDefault(); this.submit();">
                            @csrf
                            <input type="checkbox"
                                   onchange="this.form.submit()"
                                   {{ $ordine->richiesto_sal ? 'checked' : '' }}>
                        </form>
                    </td>
                @endif

                <td class="azioni">

                    <div class="azioni-bottoni">

                        <a href="/ordini/{{ $ordine->id }}" class="btn btn-azione">
                            Apri
                        </a>

                        <a href="/ordini/{{ $ordine->id }}/visualizza"
                           class="btn btn-azione">
                            Visualizza
                        </a>

                        <form
                            action="/ordini/{{ $ordine->id }}"
                            method="POST"
                            class="form-elimina"
                        >
                            @csrf
                            @method('DELETE')

                            <button
                                type="submit"
                                class="btn btn-elimina"
                                onclick="return confirm('Eliminare questo ordine?')"
                            >
                                🗑️
                            </button>
                        </form>

                    </div>

                </td>

            </tr>

        @empty

            <tr>
                <td colspan="7">
                    Nessun ordine in questa sezione.
                </td>
            </tr>

        @endforelse

    </table>

</div>