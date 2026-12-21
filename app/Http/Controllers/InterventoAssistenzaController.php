<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Commessa;
use App\Models\ImpostazioneAssistenza;
use App\Models\InterventoAssistenza;
use App\Models\InterventoAssistenzaMateriale;
use App\Models\InterventoAssistenzaRicambio;
use App\Models\InterventoAssistenzaUscita;
use App\Models\Ordine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class InterventoAssistenzaController extends Controller
{
    // =====================================================
    // LISTA PER STATO
    // =====================================================
    public function index($stato = 'aperto')
    {
        if (!array_key_exists($stato, InterventoAssistenza::STATI)) {
            abort(404);
        }

        $interventi = InterventoAssistenza::with('ordine.commessa.cliente', 'commessaDiretta.cliente', 'righe', 'ricambi', 'uscite.materiali')
            ->where('stato', $stato)
            ->orderBy($stato === 'chiuso' ? 'updated_at' : 'data_segnalazione', $stato === 'chiuso' ? 'desc' : 'asc')
            ->orderBy('id')
            ->get();

        // Programmati: prima quelli con la prossima uscita più vicina
        if ($stato === 'programmato') {
            $interventi = $interventi->sortBy(function ($i) {
                $prossima = $i->uscite->where('eseguita', false)->first();

                return $prossima ? $prossima->data_uscita->timestamp : PHP_INT_MAX;
            })->values();
        }

        $clienti = Cliente::orderBy('cognome')->orderBy('nome')->get(['id', 'nome', 'cognome']);

        return view('assistenza.index', compact('interventi', 'stato', 'clienti'));
    }

    // =====================================================
    // RIGHE PRODOTTO DELL'ORDINE (per la finestra di creazione)
    // =====================================================
    public function righeOrdine($id)
    {
        $ordine = Ordine::with('righe.fornitore')->findOrFail($id);

        return response()->json(
            $ordine->righe->map(function ($riga) {
                return [
                    'id' => $riga->id,
                    'descrizione' => $riga->descrizione,
                    'quantita' => $riga->quantita,
                    'fornitore' => optional($riga->fornitore)->ragione_sociale,
                ];
            })->values()
        );
    }

    // =====================================================
    // COMMESSE DI UN CLIENTE (per la finestra "Nuovo ticket")
    // =====================================================
    public function commesseCliente($id)
    {
        $commesse = Commessa::where('cliente_id', $id)->orderByDesc('id')->get();

        $ordini = Ordine::with('righe')
            ->whereIn('commessa_id', $commesse->pluck('id'))
            ->where('stato', 'archiviato')
            ->where('archivio_saldo_ricevuto', 1)
            ->orderBy('id')
            ->get()
            ->groupBy('commessa_id');

        return response()->json(
            $commesse->map(function ($c) use ($ordini) {
                return [
                    'id' => $c->id,
                    'titolo' => $c->titolo,
                    'indirizzo' => trim(($c->indirizzo_lavoro ?? '') . (empty($c->citta_lavoro) ? '' : ' - ' . $c->citta_lavoro)),
                    'ordini' => ($ordini[$c->id] ?? collect())->map(function ($o) {
                        return [
                            'id' => $o->id,
                            'numero' => $o->numero,
                            'righe' => $o->righe->map(fn ($r) => [
                                'id' => $r->id,
                                'descrizione' => $r->descrizione,
                                'quantita' => $r->quantita,
                            ])->values(),
                        ];
                    })->values(),
                ];
            })->values()
        );
    }

    // =====================================================
    // CREAZIONE TICKET DALLA PAGINA ASSISTENZA (cliente -> commessa)
    // =====================================================
    public function storeDaCommessa(Request $request)
    {
        $request->validate([
            'commessa_id' => 'required|integer|exists:commesse,id',
            'descrizione' => 'required|string|max:2000',
            'in_garanzia' => 'required|in:0,1',
            'ordine_id' => 'nullable|integer',
            'righe' => 'nullable|array',
            'righe.*' => 'integer',
            'prodotti_testo' => 'nullable|string|max:1000',
        ], [
            'commessa_id.required' => 'Seleziona cliente e commessa.',
            'descrizione.required' => 'Scrivi una descrizione del problema.',
        ]);

        $commessa = Commessa::findOrFail($request->commessa_id);
        $righe = [];
        $ordineId = null;

        if ($request->filled('ordine_id')) {
            $ordine = Ordine::with('righe')->findOrFail($request->ordine_id);

            if ((int) $ordine->commessa_id !== (int) $commessa->id
                || $ordine->stato !== 'archiviato'
                || !$ordine->archivio_saldo_ricevuto) {
                return redirect()->back()->withInput()->with('error', 'Ordine non valido per questa commessa.');
            }

            $idsValidi = $ordine->righe->pluck('id')->map(fn ($v) => (int) $v)->all();
            $righe = array_values(array_intersect(array_map('intval', (array) $request->righe), $idsValidi));

            if (empty($righe)) {
                return redirect()->back()->withInput()->with('error', 'Seleziona almeno un prodotto dell\'ordine.');
            }

            $ordineId = $ordine->id;
        } elseif (!trim((string) $request->prodotti_testo)) {
            return redirect()->back()->withInput()->with('error', 'Scrivi a quali prodotti si riferisce il ticket.');
        }

        $intervento = InterventoAssistenza::create([
            'ordine_id' => $ordineId,
            'commessa_id' => $commessa->id,
            'descrizione' => trim($request->descrizione),
            'prodotti_testo' => $ordineId ? null : trim($request->prodotti_testo),
            'in_garanzia' => (int) $request->in_garanzia === 1,
            'data_segnalazione' => now()->toDateString(),
            'stato' => 'aperto',
        ]);

        if ($righe) {
            $intervento->righe()->sync($righe);
        }

        return redirect('/assistenza/' . $intervento->id)
            ->with('success', 'Ticket di assistenza creato.');
    }

    // =====================================================
    // CREAZIONE TICKET (solo da ordini archiviati con saldo ricevuto)
    // =====================================================
    public function store(Request $request, $id)
    {
        $request->validate([
            'descrizione' => 'required|string|max:2000',
            'in_garanzia' => 'required|in:0,1',
            'righe' => 'required|array|min:1',
            'righe.*' => 'integer',
        ], [
            'descrizione.required' => 'Scrivi una descrizione del problema.',
            'righe.required' => 'Seleziona almeno un prodotto.',
            'righe.min' => 'Seleziona almeno un prodotto.',
        ]);

        $ordine = Ordine::with('righe')->findOrFail($id);

        if ($ordine->stato !== 'archiviato' || !$ordine->archivio_saldo_ricevuto) {
            return redirect()->back()->with('error', 'L\'assistenza si apre solo da ordini archiviati.');
        }

        $idsValidi = $ordine->righe->pluck('id')->map(fn ($v) => (int) $v)->all();
        $righe = array_values(array_intersect(array_map('intval', $request->righe), $idsValidi));

        if (empty($righe)) {
            return redirect()->back()->with('error', 'Seleziona almeno un prodotto dell\'ordine.');
        }

        $intervento = InterventoAssistenza::create([
            'ordine_id' => $ordine->id,
            'commessa_id' => $ordine->commessa_id,
            'descrizione' => trim($request->descrizione),
            'in_garanzia' => (int) $request->in_garanzia === 1,
            'data_segnalazione' => now()->toDateString(),
            'stato' => 'aperto',
        ]);

        $intervento->righe()->sync($righe);

        return redirect('/assistenza/' . $intervento->id)
            ->with('success', 'Ticket di assistenza creato.');
    }

    // =====================================================
    // DETTAGLIO
    // =====================================================
    public function show($id)
    {
        $intervento = InterventoAssistenza::with(
            'ordine.commessa.cliente',
            'commessaDiretta.cliente',
            'righe.fornitore',
            'ricambi',
            'uscite.materiali'
        )->findOrFail($id);

        $ricaricoDefault = ImpostazioneAssistenza::ricarico();

        return view('assistenza.show', compact('intervento', 'ricaricoDefault'));
    }

    // =====================================================
    // 1. RICAMBI
    // =====================================================

    // "Nessun ricambio necessario": il ticket passa in Da programmare
    public function nessunRicambio($id)
    {
        $intervento = InterventoAssistenza::findOrFail($id);

        if ($intervento->ricambi()->exists()) {
            return $this->errore($id, 'Ci sono già dei ricambi in elenco: eliminali prima.');
        }

        $intervento->nessun_ricambio = true;
        $intervento->save();
        $intervento->ricalcolaStato();

        return $this->ok($id, 'Nessun ricambio necessario: il ticket è da programmare.');
    }

    // Annulla "nessun ricambio" e riapre l'elenco
    public function rivediRicambi($id)
    {
        $intervento = InterventoAssistenza::findOrFail($id);

        if ($intervento->haInterventi()) {
            return $this->errore($id, 'Ci sono uscite di intervento: i ricambi non si modificano più.');
        }

        $intervento->nessun_ricambio = false;
        $intervento->save();
        $intervento->ricalcolaStato();

        return $this->ok($id, 'Ricambi riaperti: il ticket è tornato in aperto.');
    }

    public function aggiungiRicambio(Request $request, $id)
    {
        $request->validate([
            'codice' => 'nullable|string|max:100',
            'descrizione' => 'required|string|max:255',
            'quantita' => 'nullable|numeric|min:0|max:99999',
            'costo_netto' => 'nullable|numeric|min:0|max:999999',
            'ricarico_percentuale' => 'nullable|numeric|min:0|max:1000',
        ], [
            'descrizione.required' => 'Scrivi la descrizione del ricambio.',
        ]);

        $intervento = InterventoAssistenza::findOrFail($id);

        if ($intervento->haInterventi()) {
            return $this->errore($id, 'Ci sono uscite di intervento: i ricambi in più vanno nei materiali dell\'uscita.');
        }

        $costo = (float) ($request->costo_netto ?? 0);
        $ricarico = $request->filled('ricarico_percentuale')
            ? (float) $request->ricarico_percentuale
            : ImpostazioneAssistenza::ricarico();

        InterventoAssistenzaRicambio::create([
            'intervento_id' => $intervento->id,
            'codice' => $request->filled('codice') ? trim($request->codice) : null,
            'descrizione' => trim($request->descrizione),
            'quantita' => $request->filled('quantita') ? (float) $request->quantita : 1,
            'costo_netto' => $costo,
            'ricarico_percentuale' => $ricarico,
            'prezzo_cliente' => InterventoAssistenzaRicambio::calcolaPrezzoCliente($costo, $ricarico),
            'ordinato' => false,
            'arrivato' => false,
        ]);

        // Con almeno un ricambio in elenco "nessun ricambio" non ha piu' senso
        $intervento->nessun_ricambio = false;
        $intervento->save();
        $intervento->ricalcolaStato();

        return $this->ok($id, 'Ricambio aggiunto.');
    }

    // Salva tutto l'elenco ricambi: dati + flag ordinato / arrivato
    public function salvaRicambi(Request $request, $id)
    {
        $request->validate([
            'ricambi' => 'nullable|array',
            'ricambi.*.codice' => 'nullable|string|max:100',
            'ricambi.*.descrizione' => 'required|string|max:255',
            'ricambi.*.quantita' => 'nullable|numeric|min:0|max:99999',
            'ricambi.*.costo_netto' => 'nullable|numeric|min:0|max:999999',
            'ricambi.*.ricarico_percentuale' => 'nullable|numeric|min:0|max:1000',
        ], [
            'ricambi.*.descrizione.required' => 'Ogni ricambio deve avere una descrizione.',
        ]);

        $intervento = InterventoAssistenza::with('ricambi')->findOrFail($id);

        if ($intervento->haInterventi()) {
            return $this->errore($id, 'Ci sono uscite di intervento: i ricambi non si modificano più.');
        }

        $gestioneArrivati = $request->has('gestione_arrivati');

        foreach ($intervento->ricambi as $ricambio) {
            $dati = $request->input('ricambi.' . $ricambio->id);

            if (!is_array($dati)) {
                continue;
            }

            $costo = (float) ($dati['costo_netto'] ?? 0);
            $ricarico = (float) ($dati['ricarico_percentuale'] ?? 0);

            $ricambio->codice = !empty($dati['codice']) ? trim($dati['codice']) : null;
            $ricambio->descrizione = trim($dati['descrizione']);
            $ricambio->quantita = isset($dati['quantita']) && $dati['quantita'] !== '' ? (float) $dati['quantita'] : 1;
            $ricambio->costo_netto = $costo;
            $ricambio->ricarico_percentuale = $ricarico;
            $ricambio->prezzo_cliente = InterventoAssistenzaRicambio::calcolaPrezzoCliente($costo, $ricarico);

            $ricambio->ordinato = isset($dati['ordinato']);

            // "Arrivato" si tocca solo quando la colonna e' visibile, e solo se ordinato
            if ($gestioneArrivati) {
                $ricambio->arrivato = $ricambio->ordinato && isset($dati['arrivato']);
            } elseif (!$ricambio->ordinato) {
                $ricambio->arrivato = false;
            }

            $ricambio->save();
        }

        $intervento->ricalcolaStato();

        return $this->ok($id, 'Ricambi salvati.');
    }

    public function eliminaRicambio($ricambioId)
    {
        $ricambio = InterventoAssistenzaRicambio::findOrFail($ricambioId);
        $intervento = InterventoAssistenza::findOrFail($ricambio->intervento_id);

        if ($intervento->haInterventi()) {
            return $this->errore($intervento->id, 'Ci sono uscite di intervento: i ricambi non si modificano più.');
        }

        $ricambio->delete();
        $intervento->ricalcolaStato();

        return $this->ok($intervento->id, 'Ricambio eliminato.');
    }

    // =====================================================
    // 2. USCITE (sopralluogo / intervento)
    // =====================================================
    public function aggiungiUscita(Request $request, $id)
    {
        $request->validate([
            'tipo' => 'required|in:sopralluogo,intervento',
            'data_uscita' => 'required|date',
            'nota' => 'nullable|string|max:255',
        ], [
            'data_uscita.required' => 'Inserisci la data dell\'uscita.',
        ]);

        $intervento = InterventoAssistenza::findOrFail($id);

        // Il sopralluogo si può fare in qualunque momento.
        // L'intervento vero e proprio solo con i ricambi completi (o non necessari).
        if ($request->tipo === 'intervento' && !$intervento->ricambiOk()) {
            return $this->errore($id, 'Prima completa i ricambi (ordinati e arrivati) oppure conferma che non servono.');
        }

        $uscita = InterventoAssistenzaUscita::create([
            'intervento_id' => $intervento->id,
            'tipo' => $request->tipo,
            'data_uscita' => $request->data_uscita,
            'nota' => $request->filled('nota') ? mb_substr(trim($request->nota), 0, 255) : null,
            'eseguita' => false,
            'tariffa_oraria' => ImpostazioneAssistenza::tariffa(),
        ]);

        $intervento->ricalcolaStato();

        return $this->ok($id, $request->tipo === 'sopralluogo' ? 'Sopralluogo aggiunto.' : 'Intervento aggiunto.', $uscita->id);
    }

    // Salva tutti i dati di una singola uscita (data, nota, eseguita, operai, ore, tariffa, diritto, bollettino)
    public function salvaUscita(Request $request, $uscitaId)
    {
        $request->validate([
            'data_uscita' => 'required|date',
            'nota' => 'nullable|string|max:255',
            'operai' => 'nullable|integer|min:0|max:50',
            'ore_h' => 'nullable|integer|min:0|max:99',
            'ore_m' => 'nullable|integer|min:0|max:55',
            'tariffa_oraria' => 'nullable|numeric|min:0|max:9999',
            'diritto_chiamata' => 'nullable|numeric|min:0|max:99999',
            'pdf' => 'nullable|file|mimes:pdf|max:10240',
        ], [
            'pdf.mimes' => 'Il bollettino deve essere un file PDF.',
            'pdf.max' => 'Il bollettino supera i 10 MB.',
        ]);

        $uscita = InterventoAssistenzaUscita::findOrFail($uscitaId);
        $intervento = InterventoAssistenza::findOrFail($uscita->intervento_id);

        if ($intervento->stato === 'chiuso') {
            return $this->errore($intervento->id, 'Il ticket è chiuso: riaprilo prima di modificarlo.');
        }

        $uscita->data_uscita = $request->data_uscita;
        $uscita->nota = $request->filled('nota') ? mb_substr(trim($request->nota), 0, 255) : null;
        $uscita->eseguita = $request->has('eseguita');
        $uscita->operai = (int) ($request->operai ?? 0);
        // tempo per operaio: ore + minuti, salvato in ore decimali
        $uscita->ore = round(((int) ($request->ore_h ?? 0)) + ((int) ($request->ore_m ?? 0)) / 60, 2);
        $uscita->tariffa_oraria = (float) ($request->tariffa_oraria ?? 0);
        $uscita->diritto_chiamata = (float) ($request->diritto_chiamata ?? 0);

        if ($request->hasFile('pdf')) {
            if ($uscita->pdf_bollettino && Storage::disk('public')->exists($uscita->pdf_bollettino)) {
                Storage::disk('public')->delete($uscita->pdf_bollettino);
            }

            // Nome univoco (time) per evitare il vecchio PDF in cache del browser
            $nomeFile = 'assistenza-' . $intervento->id . '-uscita-' . $uscita->id . '-bollettino-' . time() . '.pdf';

            $uscita->pdf_bollettino = $request->file('pdf')->storeAs('assistenza_bollettini', $nomeFile, 'public');
        }

        $uscita->save();
        $intervento->ricalcolaStato();

        return $this->ok($intervento->id, 'Uscita salvata.', $uscita->id);
    }

    public function eliminaPdfUscita($uscitaId)
    {
        $uscita = InterventoAssistenzaUscita::findOrFail($uscitaId);
        $intervento = InterventoAssistenza::findOrFail($uscita->intervento_id);

        if ($intervento->stato === 'chiuso') {
            return $this->errore($intervento->id, 'Il ticket è chiuso: riaprilo prima di modificarlo.');
        }

        if ($uscita->pdf_bollettino && Storage::disk('public')->exists($uscita->pdf_bollettino)) {
            Storage::disk('public')->delete($uscita->pdf_bollettino);
        }

        $uscita->pdf_bollettino = null;
        $uscita->save();

        return $this->ok($intervento->id, 'Bollettino eliminato.', $uscita->id);
    }

    public function eliminaUscita($uscitaId)
    {
        $uscita = InterventoAssistenzaUscita::findOrFail($uscitaId);
        $intervento = InterventoAssistenza::findOrFail($uscita->intervento_id);

        if ($intervento->stato === 'chiuso') {
            return $this->errore($intervento->id, 'Il ticket è chiuso: riaprilo prima di modificarlo.');
        }

        $this->cancellaUscita($uscita);
        $intervento->ricalcolaStato();

        return $this->ok($intervento->id, 'Uscita eliminata.');
    }

    // =====================================================
    // MATERIALI / RICAMBI AGGIUNTIVI USATI NELL'USCITA
    // =====================================================
    public function aggiungiMateriale(Request $request, $uscitaId)
    {
        $request->validate([
            'descrizione' => 'required|string|max:255',
            'quantita' => 'nullable|numeric|min:0|max:99999',
            'costo_netto' => 'nullable|numeric|min:0|max:999999',
            'ricarico_percentuale' => 'nullable|numeric|min:0|max:1000',
        ], [
            'descrizione.required' => 'Scrivi la descrizione del materiale.',
        ]);

        $uscita = InterventoAssistenzaUscita::findOrFail($uscitaId);
        $intervento = InterventoAssistenza::findOrFail($uscita->intervento_id);

        if ($intervento->stato === 'chiuso') {
            return $this->errore($intervento->id, 'Il ticket è chiuso: riaprilo prima di modificarlo.');
        }

        $costo = (float) ($request->costo_netto ?? 0);
        $ricarico = $request->filled('ricarico_percentuale')
            ? (float) $request->ricarico_percentuale
            : ImpostazioneAssistenza::ricarico();

        InterventoAssistenzaMateriale::create([
            'uscita_id' => $uscita->id,
            'descrizione' => trim($request->descrizione),
            'quantita' => $request->filled('quantita') ? (float) $request->quantita : 1,
            'costo_netto' => $costo,
            'ricarico_percentuale' => $ricarico,
            'prezzo_unitario' => InterventoAssistenzaRicambio::calcolaPrezzoCliente($costo, $ricarico),
        ]);

        return $this->ok($intervento->id, 'Materiale aggiunto.', $uscita->id);
    }

    public function eliminaMateriale($id)
    {
        $materiale = InterventoAssistenzaMateriale::findOrFail($id);
        $uscita = InterventoAssistenzaUscita::findOrFail($materiale->uscita_id);
        $intervento = InterventoAssistenza::findOrFail($uscita->intervento_id);

        if ($intervento->stato === 'chiuso') {
            return $this->errore($intervento->id, 'Il ticket è chiuso: riaprilo prima di modificarlo.');
        }

        $materiale->delete();

        return $this->ok($intervento->id, 'Materiale eliminato.', $uscita->id);
    }

    // =====================================================
    // 3. PAGAMENTO (solo fuori garanzia)
    // =====================================================
    public function pagamento(Request $request, $id)
    {
        $intervento = InterventoAssistenza::findOrFail($id);

        if ($intervento->in_garanzia || $intervento->stato !== 'attesa_saldo') {
            return $this->errore($id, 'Operazione non consentita in questo stato.');
        }

        $fattura = $request->has('fattura_emessa');
        $saldo = $request->has('saldo_ricevuto');

        if ($saldo && !$fattura) {
            return $this->errore($id, 'Spunta prima "Fattura emessa", poi "Saldo ricevuto".');
        }

        $intervento->fattura_emessa = $fattura;
        $intervento->saldo_ricevuto = $saldo;
        $intervento->save();
        $intervento->ricalcolaStato();

        return $this->ok($id, $intervento->stato === 'chiuso'
            ? 'Saldo ricevuto: il ticket è chiuso.'
            : 'Pagamento aggiornato.');
    }

    // =====================================================
    // RIAPRI TICKET CHIUSO
    // =====================================================
    public function riapri($id)
    {
        $intervento = InterventoAssistenza::with('uscite')->findOrFail($id);

        if ($intervento->stato !== 'chiuso') {
            return $this->errore($id, 'Il ticket non è chiuso.');
        }

        if ($intervento->in_garanzia) {
            $ultima = $intervento->uscite->where('tipo', 'intervento')->last()
                ?? $intervento->uscite->last();

            if ($ultima) {
                $ultima->eseguita = false;
                $ultima->save();
            }
        } else {
            $intervento->saldo_ricevuto = false;
            $intervento->save();
        }

        $intervento->ricalcolaStato();

        return $this->ok($id, 'Ticket riaperto.');
    }

    // =====================================================
    // ELIMINA TICKET (es. aperto per errore)
    // =====================================================
    public function destroy($id)
    {
        $intervento = InterventoAssistenza::with('uscite')->findOrFail($id);

        foreach ($intervento->uscite as $uscita) {
            $this->cancellaUscita($uscita);
        }

        $intervento->ricambi()->delete();
        $intervento->righe()->detach();
        $intervento->delete();

        return redirect('/assistenza')->with('success', 'Ticket eliminato.');
    }

    // =====================================================
    // IMPOSTAZIONI ASSISTENZA (tariffa oraria, ricarico predefinito)
    // =====================================================
    public function impostazioni()
    {
        $impostazioni = ImpostazioneAssistenza::corrente();

        return view('impostazioni.assistenza', compact('impostazioni'));
    }

    public function salvaImpostazioni(Request $request)
    {
        $request->validate([
            'tariffa_oraria' => 'required|numeric|min:0|max:9999',
            'ricarico_ricambi' => 'required|numeric|min:0|max:1000',
        ]);

        $impostazioni = ImpostazioneAssistenza::corrente();
        $impostazioni->tariffa_oraria = $request->tariffa_oraria;
        $impostazioni->ricarico_ricambi = $request->ricarico_ricambi;
        $impostazioni->save();

        return redirect('/impostazioni/assistenza')->with('success', 'Impostazioni assistenza aggiornate');
    }

    // =====================================================
    // UTILITY
    // =====================================================
    private function cancellaUscita(InterventoAssistenzaUscita $uscita): void
    {
        if ($uscita->pdf_bollettino && Storage::disk('public')->exists($uscita->pdf_bollettino)) {
            Storage::disk('public')->delete($uscita->pdf_bollettino);
        }

        $uscita->materiali()->delete();
        $uscita->delete();
    }

    private function ok($id, $messaggio, $uscitaId = null)
    {
        $url = '/assistenza/' . $id . ($uscitaId ? '#uscita-' . $uscitaId : '');

        return redirect($url)->with('success', $messaggio);
    }

    private function errore($id, $messaggio)
    {
        return redirect('/assistenza/' . $id)->with('error', $messaggio);
    }
}
