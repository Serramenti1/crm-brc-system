<?php

namespace App\Http\Controllers;

use App\Models\InterventoAssistenza;
use App\Models\InterventoAssistenzaUscita;
use App\Models\Ordine;
use Illuminate\Http\Request;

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

        $conteggi = InterventoAssistenza::selectRaw('stato, count(*) as n')
            ->groupBy('stato')
            ->pluck('n', 'stato');

        $interventi = InterventoAssistenza::with('ordine.commessa.cliente', 'righe', 'uscite')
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

        return view('assistenza.index', compact('interventi', 'stato', 'conteggi'));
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
            'righe.fornitore',
            'uscite'
        )->findOrFail($id);

        return view('assistenza.show', compact('intervento'));
    }

    // =====================================================
    // 1. VERIFICA RICAMBI (stato: aperto)
    // =====================================================
    public function verificaRicambi(Request $request, $id)
    {
        $request->validate(['note_ricambi' => 'nullable|string|max:255']);

        $intervento = InterventoAssistenza::findOrFail($id);

        if ($intervento->stato !== 'aperto') {
            return $this->errore($id, 'La verifica ricambi si fa solo su ticket aperti.');
        }

        $servono = $request->has('servono_ricambi');

        $intervento->ricambi_verificati = true;
        $intervento->servono_ricambi = $servono;
        $intervento->note_ricambi = ($servono && $request->filled('note_ricambi'))
            ? mb_substr(trim($request->note_ricambi), 0, 255)
            : null;
        $intervento->ricambi_arrivati = false;
        $intervento->save();
        $intervento->ricalcolaStato();

        return $this->ok($id, $servono
            ? 'Verifica salvata: servono ricambi, il ticket è in attesa ricambi.'
            : 'Verifica salvata: nessun ricambio necessario, il ticket è da programmare.');
    }

    // =====================================================
    // 2. RICAMBI ARRIVATI (spunta / togli spunta)
    // =====================================================
    public function ricambiArrivati(Request $request, $id)
    {
        $intervento = InterventoAssistenza::findOrFail($id);

        if (!in_array($intervento->stato, ['attesa_ricambi', 'da_programmare']) || !$intervento->servono_ricambi) {
            return $this->errore($id, 'Operazione non consentita in questo stato.');
        }

        $intervento->ricambi_arrivati = $request->has('ricambi_arrivati');
        $intervento->save();
        $intervento->ricalcolaStato();

        return $this->ok($id, 'Stato ricambi aggiornato.');
    }

    // Annulla la verifica ricambi e riporta il ticket in "aperto"
    public function rivediRicambi($id)
    {
        $intervento = InterventoAssistenza::findOrFail($id);

        if (!in_array($intervento->stato, ['attesa_ricambi', 'da_programmare'])) {
            return $this->errore($id, 'Operazione non consentita in questo stato.');
        }

        $intervento->ricambi_verificati = false;
        $intervento->servono_ricambi = false;
        $intervento->note_ricambi = null;
        $intervento->ricambi_arrivati = false;
        $intervento->save();
        $intervento->ricalcolaStato();

        return $this->ok($id, 'Verifica ricambi annullata: il ticket è tornato in aperto.');
    }

    // =====================================================
    // 3. USCITE
    // =====================================================
    public function aggiungiUscita(Request $request, $id)
    {
        $request->validate([
            'data_uscita' => 'required|date',
            'nota' => 'nullable|string|max:255',
        ], [
            'data_uscita.required' => 'Inserisci la data dell\'uscita.',
        ]);

        $intervento = InterventoAssistenza::findOrFail($id);

        if (!in_array($intervento->stato, ['da_programmare', 'programmato', 'attesa_saldo', 'chiuso'])) {
            return $this->errore($id, 'Prima completa la verifica ricambi.');
        }

        InterventoAssistenzaUscita::create([
            'intervento_id' => $intervento->id,
            'data_uscita' => $request->data_uscita,
            'nota' => $request->filled('nota') ? mb_substr(trim($request->nota), 0, 255) : null,
            'eseguita' => false,
        ]);

        $intervento->ricalcolaStato();

        return $this->ok($id, 'Uscita aggiunta.');
    }

    public function aggiornaUscite(Request $request, $id)
    {
        $intervento = InterventoAssistenza::with('uscite')->findOrFail($id);

        if (!in_array($intervento->stato, ['programmato', 'attesa_saldo'])) {
            return $this->errore($id, 'Operazione non consentita in questo stato.');
        }

        $eseguite = array_map('intval', (array) $request->input('eseguite', []));

        foreach ($intervento->uscite as $uscita) {
            $uscita->eseguita = in_array($uscita->id, $eseguite, true);
            $uscita->save();
        }

        $intervento->ricalcolaStato();

        return $this->ok($id, 'Uscite aggiornate.');
    }

    public function eliminaUscita($uscitaId)
    {
        $uscita = InterventoAssistenzaUscita::findOrFail($uscitaId);
        $intervento = InterventoAssistenza::findOrFail($uscita->intervento_id);

        if ($intervento->stato === 'chiuso') {
            return $this->errore($intervento->id, 'Il ticket è chiuso: riaprilo prima di modificarlo.');
        }

        $uscita->delete();
        $intervento->ricalcolaStato();

        return $this->ok($intervento->id, 'Uscita eliminata.');
    }

    // =====================================================
    // 4. PAGAMENTO (solo fuori garanzia)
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
            $ultima = $intervento->uscite->last();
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
        $intervento = InterventoAssistenza::findOrFail($id);

        $intervento->uscite()->delete();
        $intervento->righe()->detach();
        $intervento->delete();

        return redirect('/assistenza')->with('success', 'Ticket eliminato.');
    }

    // =====================================================
    // UTILITY
    // =====================================================
    private function ok($id, $messaggio)
    {
        return redirect('/assistenza/' . $id)->with('success', $messaggio);
    }

    private function errore($id, $messaggio)
    {
        return redirect('/assistenza/' . $id)->with('error', $messaggio);
    }
}
