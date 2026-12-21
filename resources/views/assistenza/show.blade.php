@include('partials.menu')

@php
    $ordine = $intervento->ordine;
    $commessa = $intervento->commessaTicket();
    $cliente = optional($commessa)->cliente;
    $nomeCliente = $cliente ? trim($cliente->cognome . ' ' . $cliente->nome) : '-';
    $stato = $intervento->stato;
    $chiuso = $stato == 'chiuso';
    $ricambi = $intervento->ricambi;
    $ricambiOk = $intervento->ricambiOk();
    $haInterventi = $intervento->uscite->where('tipo', 'intervento')->isNotEmpty();
    $tuttiOrdinati = $ricambi->isNotEmpty() && $ricambi->every(fn ($r) => $r->ordinato);
    $mostraImporti = !$intervento->in_garanzia;

    $eur = fn ($v) => number_format((float) $v, 2, ',', '.') . ' €';
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
    // ore decimali -> "2 h 40 min"
    $fmtOre = function ($dec) {
        $min = (int) round((float) $dec * 60);
        $h = intdiv($min, 60);
        $m = $min % 60;
        if ($min === 0) { return '0'; }
        return ($h ? $h . ' h' : '') . ($h && $m ? ' ' : '') . ($m ? $m . ' min' : '');
    };

    $cardStyle = 'border:1px solid #ddd; border-radius:8px; padding:14px 16px; margin-bottom:16px; background:#fff;';
    $inputPiccolo = 'width:90px;';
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
        @if($intervento->righe->isEmpty() && $intervento->prodotti_testo)
            <div style="white-space:pre-line; margin-top:4px;">{{ $intervento->prodotti_testo }}</div>
            <div style="color:#999; margin-top:2px;">(commessa senza ordine: C.O. fornitore non disponibile)</div>
        @endif
        <ul style="margin:4px 0 0 18px;">
            @foreach($intervento->righe as $riga)
                <li style="margin-bottom:4px;">
                    {{ $riga->descrizione }}
                    @if($riga->quantita) (q.tà {{ $num($riga->quantita) }}) @endif
                    @if($riga->fornitore) - {{ $riga->fornitore->ragione_sociale }} @endif

                    @if($riga->pdf_path)
                        <a href="{{ asset('storage/' . $riga->pdf_path) }}"
                           target="_blank"
                           style="margin-left:10px; font-weight:bold; text-decoration:none;">
                            📄 C.O. fornitore
                        </a>
                    @else
                        <span style="margin-left:10px; color:#999;">(C.O. non presente)</span>
                    @endif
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

        @if($ricambi->isEmpty() && !$intervento->nessun_ricambio)
            <p style="margin-top:0; color:#555;">
                Aggiungi i ricambi necessari, oppure conferma che non ne servono.
                Se per deciderlo serve vedere il difetto, aggiungi prima un sopralluogo nelle uscite qui sotto.
            </p>
        @elseif($ricambi->isEmpty() && $intervento->nessun_ricambio)
            <div style="margin-bottom:8px;">✔ Nessun ricambio necessario.</div>
        @endif

        @if($ricambi->isNotEmpty())
            <form id="form_ricambi" method="POST" action="/assistenza/{{ $intervento->id }}/ricambi-salva">
                @csrf

                @if($tuttiOrdinati)
                    <input type="hidden" name="gestione_arrivati" value="1">
                @endif

                <fieldset {{ $haInterventi ? 'disabled' : '' }} style="border:0; padding:0; margin:0;">
                    <table class="tabella-lista">
                        <thead>
                            <tr>
                                <th>Codice</th>
                                <th>Descrizione</th>
                                <th>Q.tà</th>
                                <th>Costo netto €</th>
                                <th>Ricarico %</th>
                                @if($mostraImporti)
                                    <th>Prezzo cliente</th>
                                    <th>Totale</th>
                                @endif
                                <th>Ordinato</th>
                                @if($tuttiOrdinati)
                                    <th>Arrivato</th>
                                @endif
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($ricambi as $r)
                            <tr>
                                <td>
                                    <input type="text" name="ricambi[{{ $r->id }}][codice]" maxlength="100"
                                           value="{{ $r->codice }}" style="width:110px;">
                                </td>
                                <td>
                                    <input type="text" name="ricambi[{{ $r->id }}][descrizione]" maxlength="255"
                                           value="{{ $r->descrizione }}" required style="width:220px;">
                                </td>
                                <td>
                                    <input type="number" name="ricambi[{{ $r->id }}][quantita]" min="0" step="0.01"
                                           value="{{ $num($r->quantita) }}" style="width:70px;">
                                </td>
                                <td>
                                    <input type="number" name="ricambi[{{ $r->id }}][costo_netto]" min="0" step="0.01"
                                           value="{{ (float) $r->costo_netto ? $num($r->costo_netto) : '' }}" style="width:90px;">
                                </td>
                                <td>
                                    <input type="number" name="ricambi[{{ $r->id }}][ricarico_percentuale]" min="0" step="0.01"
                                           value="{{ $num($r->ricarico_percentuale) ?: '0' }}" style="width:70px;">
                                </td>
                                @if($mostraImporti)
                                    <td>{{ $eur($r->prezzo_cliente) }}</td>
                                    <td><strong>{{ $eur($r->totaleCliente()) }}</strong></td>
                                @endif
                                <td style="text-align:center;">
                                    <input type="checkbox" name="ricambi[{{ $r->id }}][ordinato]" value="1"
                                           {{ $r->ordinato ? 'checked' : '' }}>
                                </td>
                                @if($tuttiOrdinati)
                                    <td style="text-align:center;">
                                        <input type="checkbox" name="ricambi[{{ $r->id }}][arrivato]" value="1"
                                               {{ $r->arrivato ? 'checked' : '' }}>
                                    </td>
                                @endif
                                <td>
                                    @if(!$haInterventi)
                                        <button type="submit" form="form_elimina_ricambio_{{ $r->id }}"
                                                class="btn btn-elimina"
                                                onclick="return confirm('Eliminare questo ricambio?')">🗑️</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </fieldset>

                @if($mostraImporti)
                    <div style="margin-top:8px;">
                        Totale ricambi al cliente: <strong>{{ $eur($intervento->totaleRicambi()) }}</strong>
                        <span style="font-size:12px; color:#666;">(si aggiorna dopo "Salva ricambi")</span>
                    </div>
                @endif

                @if(!$haInterventi)
                    <div style="margin-top:10px;">
                        <button type="submit" class="btn btn-azione">Salva ricambi</button>
                    </div>
                @endif
            </form>

            <div style="margin-top:8px; color:#555;">
                @if(!$tuttiOrdinati)
                    Quando tutti i ricambi risultano ordinati il ticket passa in "Attesa ricambi" e compare la colonna "Arrivato".
                @elseif(!$ricambiOk)
                    Spunta "Arrivato" su ogni ricambio: quando sono tutti arrivati il ticket passa in "Da programmare".
                @else
                    ✔ Tutti i ricambi sono arrivati.
                @endif
            </div>
        @endif

        @if(!$haInterventi)

            <div style="margin-top:12px; display:flex; gap:10px; flex-wrap:wrap;">
                <button type="button" class="btn btn-azione" onclick="toggleNuovoRicambio()">+ Aggiungi ricambio</button>

                @if($ricambi->isEmpty() && !$intervento->nessun_ricambio)
                    <form method="POST" action="/assistenza/{{ $intervento->id }}/nessun-ricambio" style="margin:0;"
                          onsubmit="return confirm('Confermi che non servono ricambi? Il ticket passerà in Da programmare.')">
                        @csrf
                        <button type="submit" class="btn btn-azione">Nessun ricambio necessario</button>
                    </form>
                @endif

                @if($ricambi->isEmpty() && $intervento->nessun_ricambio)
                    <form method="POST" action="/assistenza/{{ $intervento->id }}/rivedi-ricambi" style="margin:0;"
                          onsubmit="return confirm('Annullare \"nessun ricambio necessario\"? Il ticket tornerà in Aperto.')">
                        @csrf
                        <button type="submit" class="btn btn-azione">Annulla "nessun ricambio"</button>
                    </form>
                @endif
            </div>

            <form id="box_nuovo_ricambio" method="POST" action="/assistenza/{{ $intervento->id }}/ricambi"
                  style="display:none; margin-top:10px; padding:10px 12px; background:#f5f7fb; border-radius:6px;">
                @csrf
                <strong>Nuovo ricambio</strong><br>
                <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; margin-top:6px;">
                    <div>Codice<br>
                        <input type="text" name="codice" maxlength="100" style="width:110px;">
                    </div>
                    <div>Descrizione<br>
                        <input type="text" name="descrizione" maxlength="255" required style="width:230px;">
                    </div>
                    <div>Q.tà<br>
                        <input type="number" name="quantita" min="0" step="0.01" value="1" style="width:70px;">
                    </div>
                    <div>Costo netto (€)<br>
                        <input type="number" name="costo_netto" min="0" step="0.01" style="width:100px;">
                    </div>
                    <div>Ricarico %<br>
                        <input type="number" name="ricarico_percentuale" min="0" step="0.01"
                               value="{{ $num($ricaricoDefault) }}" style="width:80px;">
                    </div>
                    <button type="submit" class="btn btn-azione">Aggiungi</button>
                </div>
            </form>

            {{-- FORM NASCOSTI PER ELIMINARE I RICAMBI --}}
            @foreach($ricambi as $r)
                <form id="form_elimina_ricambio_{{ $r->id }}" method="POST"
                      action="/assistenza/ricambi/{{ $r->id }}/elimina" style="display:none;">
                    @csrf
                </form>
            @endforeach

        @else
            <p style="color:#777; margin-bottom:0;">
                Elenco ricambi bloccato: ci sono uscite di intervento.
                Eventuali ricambi in più si inseriscono nei materiali dell'uscita.
            </p>
        @endif
    </div>

    {{-- ===================================================== --}}
    {{-- 2. USCITE --}}
    {{-- ===================================================== --}}
    <div style="{{ $cardStyle }}">
        <h3 style="margin-top:0;">2. Uscite</h3>

        @if($intervento->uscite->isEmpty())
            <p>Nessuna uscita registrata.</p>
        @endif

        @foreach($intervento->uscite as $u)
            @php $sop = $u->isSopralluogo(); @endphp

            <div id="uscita-{{ $u->id }}"
                 style="border:1px solid #cfd6e6; border-radius:8px; padding:12px 14px; margin-bottom:14px; background:#fafbff;">

                <form id="form_uscita_{{ $u->id }}" method="POST"
                      action="/assistenza/uscite/{{ $u->id }}/salva"
                      enctype="multipart/form-data">
                    @csrf

                    <fieldset {{ $chiuso ? 'disabled' : '' }} style="border:0; padding:0; margin:0;">

                        <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; padding-bottom:12px; border-bottom:1px solid #dde3f0;">
                            <span style="background:{{ $sop ? '#fd7e14' : '#0d6efd' }}; color:#fff; padding:3px 10px; border-radius:12px; font-size:13px; font-weight:bold;">
                                {{ $sop ? 'Sopralluogo' : 'Intervento' }}
                            </span>

                            <input type="date" name="data_uscita" value="{{ $u->data_uscita->format('Y-m-d') }}" required>

                            <input type="text" name="nota" maxlength="255" value="{{ $u->nota }}"
                                   placeholder="Nota" style="width:260px;">

                            <label>
                                <input type="checkbox" name="eseguita" value="1" {{ $u->eseguita ? 'checked' : '' }}>
                                Eseguita
                            </label>

                            @if($u->eseguita && !$u->pdf_bollettino)
                                <span style="color:#dc3545; font-weight:bold;">⚠ manca bollettino</span>
                            @endif
                        </div>

                        {{-- MANODOPERA E COSTI --}}
                        <div style="margin-top:14px;">
                            <div style="font-size:12px; font-weight:bold; letter-spacing:.5px; text-transform:uppercase; color:#6b7a99; margin-bottom:8px;">Manodopera e costi</div>
                            <div style="display:flex; flex-wrap:wrap; gap:18px; align-items:flex-end;">
                                <div>
                                    <div style="font-size:13px; color:#555; margin-bottom:3px;">Operai</div>
                                    <input type="number" name="operai" min="0" max="50" step="1"
                                           value="{{ $u->operai ?: '' }}" style="{{ $inputPiccolo }}"
                                           class="calc-ore" data-uscita="{{ $u->id }}">
                                </div>
                                <div style="padding-bottom:8px; color:#888;">×</div>
                                @php
                                    $minTot = (int) round((float) $u->ore * 60);
                                    $oreH = intdiv($minTot, 60);
                                    $oreM = (int) (round(($minTot % 60) / 5) * 5);
                                    if ($oreM === 60) { $oreH++; $oreM = 0; }
                                @endphp
                                <div>
                                    <div style="font-size:13px; color:#555; margin-bottom:3px;">Tempo per operaio</div>
                                    <div style="display:flex; align-items:center; gap:6px;">
                                        <input type="number" name="ore_h" min="0" max="99" step="1"
                                               value="{{ $oreH ?: '' }}" placeholder="0" style="width:70px;"
                                               class="calc-ore" data-uscita="{{ $u->id }}">
                                        <span>h</span>
                                        <select name="ore_m" class="calc-ore" data-uscita="{{ $u->id }}" style="width:80px;">
                                            @for($m = 0; $m < 60; $m += 5)
                                                <option value="{{ $m }}" {{ $oreM === $m ? 'selected' : '' }}>{{ $m }}</option>
                                            @endfor
                                        </select>
                                        <span>min</span>
                                    </div>
                                </div>
                                <div style="padding-bottom:8px; color:#888;">=</div>
                                <div>
                                    <div style="font-size:13px; color:#555; margin-bottom:3px;">Ore totali</div>
                                    <strong id="ore_tot_{{ $u->id }}" style="font-size:18px; display:inline-block; padding:6px 0;">{{ $fmtOre($u->oreTotali()) }}</strong>
                                </div>
                                <div style="border-left:1px solid #dde3f0; height:40px; margin:0 4px;"></div>
                                <div>
                                    <div style="font-size:13px; color:#555; margin-bottom:3px;">Tariffa oraria (€)</div>
                                    <input type="number" name="tariffa_oraria" min="0" step="0.01"
                                           value="{{ (float) $u->tariffa_oraria ? $num($u->tariffa_oraria) : '' }}" style="{{ $inputPiccolo }}">
                                </div>
                                <div>
                                    <div style="font-size:13px; color:#555; margin-bottom:3px;">Diritto di chiamata (€)</div>
                                    <input type="number" name="diritto_chiamata" min="0" step="0.01"
                                           value="{{ (float) $u->diritto_chiamata ? $num($u->diritto_chiamata) : '' }}" style="{{ $inputPiccolo }}">
                                </div>
                            </div>
                        </div>

                        {{-- BOLLETTINO --}}
                        @if(!$u->pdf_bollettino)
                            <div style="margin-top:16px;">
                                <div style="font-size:12px; font-weight:bold; letter-spacing:.5px; text-transform:uppercase; color:#6b7a99; margin-bottom:8px;">Bollettino uscita (PDF)</div>
                                <input type="file" name="pdf" accept="application/pdf">
                            </div>
                        @endif

                    </fieldset>

                    @if(!$chiuso)
                        <div style="margin-top:16px; padding-top:12px; border-top:1px solid #dde3f0; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                            <button type="submit" class="btn btn-azione"
                                    style="width:auto; white-space:nowrap;">Salva uscita</button>
                            <button type="submit" form="form_elimina_uscita_{{ $u->id }}"
                                    class="btn btn-elimina"
                                    style="width:auto; height:auto; white-space:nowrap; padding:8px 14px;"
                                    onclick="return confirm('Eliminare questa uscita?')">🗑️ Elimina uscita</button>
                        </div>
                    @endif
                </form>

                {{-- BOLLETTINO PRESENTE --}}
                @if($u->pdf_bollettino)
                    <div style="margin-top:10px; display:flex; gap:12px; align-items:center;">
                        <a href="{{ asset('storage/' . $u->pdf_bollettino) }}" target="_blank"
                           style="font-weight:bold; text-decoration:none;">📄 Bollettino uscita</a>

                        @if(!$chiuso)
                            <form method="POST" action="/assistenza/uscite/{{ $u->id }}/elimina-pdf"
                                  style="display:inline; margin:0;"
                                  onsubmit="return confirm('Eliminare il bollettino?')">
                                @csrf
                                <button type="submit" class="btn btn-elimina">🗑️</button>
                            </form>
                        @endif
                    </div>
                @endif

                {{-- MATERIALI --}}
                <div style="margin-top:16px; padding-top:14px; border-top:2px solid #dde3f0;">
                    <div style="font-size:12px; font-weight:bold; letter-spacing:.5px; text-transform:uppercase; color:#6b7a99; margin-bottom:8px;">Materiali e ricambi utilizzati</div>

                    @if($u->materiali->isNotEmpty())
                        <table class="tabella-lista" style="margin-top:6px;">
                            <thead>
                                <tr>
                                    <th>Descrizione</th>
                                    <th>Q.tà</th>
                                    <th>Costo netto</th>
                                    <th>Ricarico</th>
                                    @if($mostraImporti)
                                        <th>Prezzo cliente</th>
                                        <th>Totale</th>
                                    @endif
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($u->materiali as $m)
                                <tr>
                                    <td>{{ $m->descrizione }}</td>
                                    <td>{{ $num($m->quantita) }}</td>
                                    <td>{{ $eur($m->costo_netto) }}</td>
                                    <td>{{ $num($m->ricarico_percentuale) ?: '0' }}%</td>
                                    @if($mostraImporti)
                                        <td>{{ $eur($m->prezzo_unitario) }}</td>
                                        <td>{{ $eur($m->totale()) }}</td>
                                    @endif
                                    <td>
                                        @if(!$chiuso)
                                            <form method="POST" action="/assistenza/materiali/{{ $m->id }}/elimina"
                                                  style="margin:0;"
                                                  onsubmit="return confirm('Eliminare questo materiale?')">
                                                @csrf
                                                <button type="submit" class="btn btn-elimina">🗑️</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @else
                        <div style="color:#777; margin-top:4px;">Nessun materiale registrato.</div>
                    @endif

                    @if(!$chiuso)
                        <form method="POST" action="/assistenza/uscite/{{ $u->id }}/materiali"
                              style="margin-top:10px; padding:10px 12px; background:#f0f3fa; border-radius:6px; display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end;">
                            @csrf
                            <div>
                                <div style="font-size:13px; color:#555; margin-bottom:3px;">Descrizione</div>
                                <input type="text" name="descrizione" maxlength="255" placeholder="Es. cerniera, guarnizione"
                                       required style="width:240px;">
                            </div>
                            <div>
                                <div style="font-size:13px; color:#555; margin-bottom:3px;">Q.tà</div>
                                <input type="number" name="quantita" min="0" step="0.01" value="1" style="width:70px;">
                            </div>
                            <div>
                                <div style="font-size:13px; color:#555; margin-bottom:3px;">Costo netto (€)</div>
                                <input type="number" name="costo_netto" min="0" step="0.01" style="width:110px;">
                            </div>
                            <div>
                                <div style="font-size:13px; color:#555; margin-bottom:3px;">Ricarico %</div>
                                <input type="number" name="ricarico_percentuale" min="0" step="0.01"
                                       value="{{ $num($ricaricoDefault) }}" style="width:80px;">
                            </div>
                            <button type="submit" class="btn btn-azione" style="width:auto; white-space:nowrap;">+ Aggiungi materiale</button>
                        </form>
                    @endif
                </div>

                {{-- TOTALI USCITA (solo fuori garanzia) --}}
                @if($mostraImporti)
                    <div style="margin-top:12px; padding:8px 12px; background:#eef3ff; border-radius:6px;">
                        Manodopera ({{ $fmtOre($u->oreTotali()) }} x {{ $eur($u->tariffa_oraria) }}/h):
                        <strong>{{ $eur($u->costoManodopera()) }}</strong>
                        &nbsp;+&nbsp; Diritto di chiamata: <strong>{{ $eur($u->diritto_chiamata) }}</strong>
                        &nbsp;+&nbsp; Materiali: <strong>{{ $eur($u->totaleMateriali()) }}</strong>
                        &nbsp;=&nbsp; <strong style="font-size:16px;">{{ $eur($u->totale()) }}</strong>
                        <div style="font-size:12px; color:#666;">
                            I totali si aggiornano dopo aver premuto "Salva uscita".
                        </div>
                    </div>
                @else
                    <div style="margin-top:12px; color:#555;">
                        Tempo totale: <strong>{{ $fmtOre($u->oreTotali()) }}</strong>
                        (in garanzia: nessun importo da fatturare)
                    </div>
                @endif

            </div>
        @endforeach

        {{-- FORM NASCOSTI PER ELIMINARE LE USCITE --}}
        @if(!$chiuso)
            @foreach($intervento->uscite as $u)
                <form id="form_elimina_uscita_{{ $u->id }}" method="POST"
                      action="/assistenza/uscite/{{ $u->id }}/elimina" style="display:none;">
                    @csrf
                </form>
            @endforeach
        @endif

        {{-- AGGIUNGI USCITA --}}
        <form method="POST" action="/assistenza/{{ $intervento->id }}/uscite" style="margin-top:12px;">
            @csrf
            <strong>
                @if(!$ricambiOk)
                    Aggiungi sopralluogo (per decidere i ricambi)
                @elseif($chiuso)
                    Nuova uscita (riapre il ticket)
                @else
                    Aggiungi uscita
                @endif
            </strong><br>

            @if($ricambiOk)
                <select name="tipo">
                    <option value="intervento">Intervento</option>
                    <option value="sopralluogo">Sopralluogo</option>
                </select>
            @else
                <input type="hidden" name="tipo" value="sopralluogo">
            @endif

            <input type="date" name="data_uscita" required>
            <input type="text" name="nota" maxlength="255" placeholder="Nota (facoltativa)" style="width:260px;">
            <button type="submit" class="btn btn-azione">Aggiungi</button>
        </form>
    </div>

    {{-- ===================================================== --}}
    {{-- 3. PAGAMENTO --}}
    {{-- ===================================================== --}}
    @if(in_array($stato, ['attesa_saldo', 'chiuso']))
        <div style="{{ $cardStyle }}">
            <h3 style="margin-top:0;">3. Pagamento</h3>

            @if($intervento->in_garanzia)
                <p>Prodotto in garanzia: nessun pagamento da tracciare.</p>
            @else
                <div style="margin-bottom:10px; padding:8px 12px; background:#fff7e6; border:1px solid #ffd591; border-radius:6px;">
                    <div>
                        <strong>Importo da fatturare (calcolato):</strong>
                        <span style="font-size:20px; font-weight:bold;">{{ $eur($intervento->importoTotale()) }}</span>
                    </div>
                    <div style="font-size:13px; color:#555; margin-top:4px;">
                        @if($ricambi->isNotEmpty())
                            Ricambi: {{ $eur($intervento->totaleRicambi()) }} &nbsp;|&nbsp;
                        @endif
                        @foreach($intervento->uscite as $u)
                            {{ $u->isSopralluogo() ? 'Sopralluogo' : 'Intervento' }}
                            {{ $u->data_uscita->format('d/m/Y') }}: {{ $eur($u->totale()) }}@if(!$loop->last) &nbsp;|&nbsp; @endif
                        @endforeach
                    </div>
                    <div style="font-size:12px; color:#777; margin-top:4px;">
                        Importo indicativo, senza IVA. La fattura si emette fuori dal CRM.
                    </div>
                </div>

                @if($stato == 'attesa_saldo')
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
            @endif
        </div>
    @endif

    {{-- ELIMINA TICKET --}}
    <form method="POST" action="/assistenza/{{ $intervento->id }}" style="margin-top:10px;"
          onsubmit="return confirm('Eliminare definitivamente questo ticket, con uscite, materiali e bollettini?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-elimina"
                style="width:auto; height:auto; white-space:nowrap; padding:8px 14px;">🗑️ Elimina ticket</button>
    </form>

</div>

<script>
function toggleNuovoRicambio() {
    let box = document.getElementById('box_nuovo_ricambio');
    box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'block' : 'none';
    if (box.style.display === 'block') {
        box.querySelector('input[name="codice"]').focus();
    }
}

// Tempo totale = operai x (ore + minuti per operaio), aggiornato mentre scrivi
document.addEventListener('input', function (e) {
    if (!e.target.classList.contains('calc-ore')) {
        return;
    }

    let id = e.target.dataset.uscita;
    let form = document.getElementById('form_uscita_' + id);
    let operai = parseFloat(form.querySelector('input[name="operai"]').value) || 0;
    let h = parseFloat(form.querySelector('input[name="ore_h"]').value) || 0;
    let m = parseFloat(form.querySelector('select[name="ore_m"]').value) || 0;
    let minTot = Math.round(operai * (h * 60 + m));
    let oreTot = Math.floor(minTot / 60);
    let minRes = minTot % 60;
    let testo = '0';

    if (minTot > 0) {
        testo = (oreTot ? oreTot + ' h' : '') + (oreTot && minRes ? ' ' : '') + (minRes ? minRes + ' min' : '');
    }

    document.getElementById('ore_tot_' + id).textContent = testo;
});
</script>
