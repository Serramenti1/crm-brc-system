<?php

namespace App\Http\Controllers;

use App\Services\CalcoloIvaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\Ordine;
use App\Models\RigaOrdine;
use App\Models\Preventivo;
use App\Models\Fornitore;
use App\Models\ProdottoFornitore;
use App\Models\Impostazione;
use App\Models\ServizioExtra;

class OrdineController extends Controller
{
    public function index()
    {
        $ordini = Ordine::with('commessa.cliente','commessa.tipoIntervento', 'righe')
            ->where('stato', 'preparazione_contratto')
            ->get();

        return view('ordini.index', compact('ordini'));
    }

    public function completi()
    {
        $ordini = Ordine::with('commessa.cliente','commessa.tipoIntervento', 'righe')
            ->where('stato', 'concluso')
            ->get();

        return view('ordini.completi', compact('ordini'));
    }

    public function perStato($stato)
    {
        $statiValidi = [
            'preparazione_contratto',
            'in_lavorazione',
            'completo_attesa_merce',
            'attesa_saldo_merce',
            'programmare_posa',
            'concluso',
            'archiviato',
        ];

        if (!in_array($stato, $statiValidi)) {
            abort(404);
        }

        $query = Ordine::with('commessa.cliente','commessa.tipoIntervento', 'righe')
            ->where('stato', $stato);

if ($stato === 'archiviato') {
    $query->where('archivio_saldo_ricevuto', 0);
}

$ordini = $query->get();

        return view('ordini.index', compact('ordini', 'stato'));
    }

    public function show($id)
{
    $ordine = Ordine::with(
        'commessa.cliente',
        'commessa.tipoIntervento',
        'preventivo',
        'righe.fornitore',
        'righe.servizi'
    )->findOrFail($id);

    if ($ordine->stato === 'preparazione_contratto') {
        $this->ricalcolaTotaliOrdine($ordine->id);

        $ordine = Ordine::with(
            'commessa.cliente',
            'commessa.tipoIntervento',
            'preventivo',
            'righe.fornitore',
            'righe.servizi'
        )->findOrFail($id);
    }

    $fornitori = \App\Models\Fornitore::orderBy('ragione_sociale')->get();

    $prodottiFornitore = \App\Models\ProdottoFornitore::with('fornitore')
        ->orderBy('descrizione')
        ->get();

    $impostazioni = \App\Models\Impostazione::first();

    $serviziExtra = ServizioExtra::where('attivo', 1)
        ->orderBy('nome')
        ->get();

    return view('ordini.show', compact(
        'ordine',
        'fornitori',
        'prodottiFornitore',
        'impostazioni',
        'serviziExtra'
    ));
}

private function ricalcolaTotaliOrdine($ordineId)
{
    $ordine = Ordine::with(
        'righe.servizi',
        'commessa.tipoIntervento.ivaPrincipale',
        'commessa.tipoIntervento.ivaSecondaria'
    )->findOrFail($ordineId);

    $serviziExtraDisponibili = \App\Models\ServizioExtra::where('attivo', 1)->get();

    foreach ($ordine->righe as $riga) {
        foreach ($riga->servizi as $servizio) {
            $servizioExtraCorrispondente = $serviziExtraDisponibili
                ->firstWhere('nome', $servizio->tipo_servizio);

            if ($servizioExtraCorrispondente && $servizio->categoria !== $servizioExtraCorrispondente->categoria) {
                $servizio->update([
                    'categoria' => $servizioExtraCorrispondente->categoria,
                ]);
            }
        }
    }

    $preventivoFake = new \stdClass();
    $preventivoFake->commessa = $ordine->commessa;
    $preventivoFake->righeProdotti = $ordine->righe->map(function ($riga) {
        $rigaFake = new \stdClass();
        $rigaFake->quantita = $riga->quantita;
        $rigaFake->totale_cliente = $riga->totale_cliente;
        $rigaFake->totale_costo = $riga->totale_costo;
        $rigaFake->bene_significativo = $riga->bene_significativo;
        $rigaFake->servizi = $riga->servizi;
        return $rigaFake;
    });

    $calcoloIvaService = new \App\Services\CalcoloIvaService();
    $calcoloIva = $calcoloIvaService->calcolaDaPreventivo($preventivoFake);

    $ordine->update([
        'imponibile'      => $calcoloIva['totale_cliente'],
        'imponibile_4'    => $calcoloIva['imponibile_4'],
        'imponibile_10'   => $calcoloIva['imponibile_10'],
        'imponibile_22'   => $calcoloIva['imponibile_22'],
        'iva_4'           => $calcoloIva['iva_4'],
        'iva_10'          => $calcoloIva['iva_10'],
        'iva_22'          => $calcoloIva['iva_22'],
        'totale_iva'      => $calcoloIva['totale_iva'],
        'totale_con_iva'  => $calcoloIva['totale_con_iva'],
    ]);
}

    public function creaDaPreventivo($preventivoId)
    {
        $preventivo = Preventivo::with(
            'commessa.cliente',
            'righeProdotti.servizi',
            'righeProdotti.fornitore'
        )->findOrFail($preventivoId);

        if ($preventivo->ordine) {
            return redirect('/ordini/' . $preventivo->ordine->id);
        }

        $calcoloIvaService = new CalcoloIvaService();
        $calcoloIva = $calcoloIvaService->calcolaDaPreventivo($preventivo);

        $prossimoNumero = Ordine::max('id') + 1;
        $numeroOrdine = 'ORD-' . date('Y') . '-' . str_pad($prossimoNumero, 4, '0', STR_PAD_LEFT);

        $ordine = Ordine::create([
            'preventivo_id' => $preventivo->id,
            'commessa_id' => $preventivo->commessa_id,
            'numero' => $numeroOrdine,

            'imponibile' => $calcoloIva['totale_cliente'],
            'imponibile_4' => $calcoloIva['imponibile_4'],
            'imponibile_10' => $calcoloIva['imponibile_10'],
            'imponibile_22' => $calcoloIva['imponibile_22'],

            'iva_percentuale' => 0,
            'iva_importo' => $calcoloIva['totale_iva'],
            'iva_4' => $calcoloIva['iva_4'],
            'iva_10' => $calcoloIva['iva_10'],
            'iva_22' => $calcoloIva['iva_22'],
            'totale_iva' => $calcoloIva['totale_iva'],
            'totale_con_iva' => $calcoloIva['totale_con_iva'],

            'stato' => 'preparazione_contratto',

            'rilievo_effettuato' => false,
            'contratto_firmato' => false,
            'acconto_versato' => false,

            'saldo_merce_ricevuto' => false,
            'posa_effettuata' => false,
            'fattura_saldo_posa_fatta' => false,

            'saldo_finale_ricevuto' => false,
            'invio_enea_effettuato' => false,

            'ultimo_avanzamento_tipo' => null,
            'ultimo_avanzamento_riga_id' => null,
        ]);

        foreach ($preventivo->righeProdotti as $riga) {
            $quantita = (float) ($riga->quantita ?? 1);

            $totaleServiziRiga = 0;

            foreach ($riga->servizi as $servizio) {
                $totaleServiziRiga += (float) $servizio->prezzo_cliente * $quantita;
            }

            $imponibileRiga = (float) $riga->totale_cliente + $totaleServiziRiga;

            $nuovaRigaOrdine = RigaOrdine::create([
    'ordine_id' => $ordine->id,
    'riga_preventivo_prodotto_id' => $riga->id,
    'fornitore_id' => $riga->fornitore_id,
    'descrizione' => $riga->descrizione,
    'quantita' => $riga->quantita,
    'imponibile' => $imponibileRiga,
    'modalita_calcolo' => $riga->modalita_calcolo,
'prezzo_listino' => $riga->prezzo_listino,
'costo_netto' => $riga->costo_netto,
'sconto_fornitore_1' => $riga->sconto_fornitore_1,
'sconto_fornitore_2' => $riga->sconto_fornitore_2,
'sconto_fornitore_3' => $riga->sconto_fornitore_3,
'ricarico_percentuale' => $riga->ricarico_percentuale,
'bene_significativo' => $riga->bene_significativo,
'prezzo_cliente_unitario' => $riga->prezzo_cliente_unitario,
'totale_cliente' => $riga->totale_cliente,
'totale_costo' => $riga->totale_costo,
'note' => $riga->note,
    'inviato' => false,
    'co_ricevuta' => false,
    'in_produzione' => false,
    'merce_arrivata' => false,
    'pdf_path' => null,
]);

foreach ($riga->servizi as $servizio) {

    \App\Models\RigaOrdineServizio::create([
        'riga_ordine_id' => $nuovaRigaOrdine->id,
        'tipo_servizio' => $servizio->tipo_servizio,
        'descrizione' => $servizio->descrizione,
        'costo_brc' => $servizio->costo_brc,
        'ricarico_percentuale' => $servizio->ricarico_percentuale,
        'prezzo_cliente' => $servizio->prezzo_cliente,
        'note' => $servizio->note,
    ]);

}
        }

        return redirect('/ordini/' . $ordine->id . '#top-ordine')
            ->with('success', 'Ordine creato correttamente. Stato: Preparazione contratto.');
    }

    public function aggiornaRiga(Request $request, $id)
    {
        $riga = RigaOrdine::findOrFail($id);
        $ordine = Ordine::with('righe')->findOrFail($riga->ordine_id);

        $ultimoTipo = null;
        $ultimoRigaId = null;

        if ($ordine->stato == 'in_lavorazione') {
            $primaInProduzione = $riga->in_produzione;

            $riga->inviato = $request->has('inviato') ? 1 : 0;
            $riga->co_ricevuta = $request->has('co_ricevuta') ? 1 : 0;
            $riga->in_produzione = $request->has('in_produzione') ? 1 : 0;

                        if (!$primaInProduzione && $riga->in_produzione) {
                $ultimoTipo = 'in_produzione';
                $ultimoRigaId = $riga->id;
            }

            // Merce arrivata in anticipo / parziale: solo se arriva dal form stati
            if ($request->has('gestione_merce')) {
                $riga->merce_arrivata = $request->has('merce_arrivata') ? 1 : 0;
                $riga->merce_parziale = $request->has('merce_parziale') ? 1 : 0;
                $riga->note_merce = ($riga->merce_parziale && $request->filled('note_merce'))
                    ? mb_substr(trim($request->note_merce), 0, 255)
                    : null;
            }
        }

                if ($ordine->stato == 'completo_attesa_merce') {
            $primaMerceArrivata = $riga->merce_arrivata;

            $riga->merce_arrivata = $request->has('merce_arrivata') ? 1 : 0;

            if ($request->has('gestione_merce')) {
                $riga->merce_parziale = $request->has('merce_parziale') ? 1 : 0;
                                $riga->note_merce = ($riga->merce_parziale && $request->filled('note_merce'))
                    ? mb_substr(trim($request->note_merce), 0, 255)
                    : null;
            }

            if (!$primaMerceArrivata && $riga->merce_arrivata) {
                $ultimoTipo = 'merce_arrivata';
                $ultimoRigaId = $riga->id;
            }
        }

        if ($request->hasFile('pdf')) {
            if ($riga->pdf_path && Storage::disk('public')->exists($riga->pdf_path)) {
                Storage::disk('public')->delete($riga->pdf_path);
            }

            // =====================================================//
            // INIZIO GENERAZIONE NOME PDF C.O. FORNITORE
           // =====================================================

$cliente = strtolower(
    str_replace(
        ' ',
        '-',
        $ordine->commessa->cliente->nome . '-' .
        $ordine->commessa->cliente->cognome
    )
);

$commessa = strtolower(
    str_replace(
        ' ',
        '-',
        $ordine->commessa->titolo
    )
);

// =====================================================
// CONTROLLO FORNITORE OBBLIGATORIO
// =====================================================

if (!$riga->fornitore) {

    return redirect('/ordini/' . $ordine->id)
        ->with(
            'error',
            'Impossibile caricare il PDF. La riga "' .
            $riga->descrizione .
            '" non ha un fornitore assegnato.'
        );
}

// =====================================================
// GENERAZIONE NOME FORNITORE
// =====================================================

$fornitore = strtolower(
    str_replace(
        ' ',
        '-',
        $riga->fornitore->ragione_sociale
    )
);

$nomeBase =
    $ordine->numero . '-' .
    $cliente . '-' .
    $commessa . '-' .
       $fornitore . '-co-' . time();

$nomeFile = $nomeBase . '.pdf';

$contatore = 1;

while (
    \Storage::disk('public')->exists('ordini_pdf/' . $nomeFile)
) {

    $nomeFile =
        $nomeBase . '-' .
        $contatore . '.pdf';

    $contatore++;
}

$path = $request->file('pdf')->storeAs(
    'ordini_pdf',
    $nomeFile,
    'public'
);

$riga->pdf_path = $path;
        }

        $riga->save();

        $ordine = Ordine::with('righe', 'commessa')->findOrFail($ordine->id);

        $messaggioCambioStato = $this->aggiornaStatoOrdine($ordine, $ultimoTipo, $ultimoRigaId);

        if ($messaggioCambioStato) {
            return redirect('/ordini/' . $ordine->id)
                ->with('success', $messaggioCambioStato);
        }

        return redirect('/ordini/' . $ordine->id)
            ->with('success', 'Riga ordine aggiornata correttamente.');
    }

    public function aggiornaStatoAvanzato(Request $request, $id)
    {
        $ordine = Ordine::with('righe', 'commessa')->findOrFail($id);

        $ultimoTipo = null;
        $ultimoRigaId = null;

        if ($ordine->stato == 'preparazione_contratto') {
            $primaRilievo = $ordine->rilievo_effettuato;
            $primaContratto = $ordine->contratto_firmato;
            $primaAcconto = $ordine->acconto_versato;

            $ordine->rilievo_effettuato = $request->has('rilievo_effettuato') ? 1 : 0;
            $ordine->contratto_firmato = $request->has('contratto_firmato') ? 1 : 0;
            $ordine->acconto_versato = $request->has('acconto_versato') ? 1 : 0;

            if (!$primaRilievo && $ordine->rilievo_effettuato) {
                $ultimoTipo = 'rilievo_effettuato';
            }

            if (!$primaContratto && $ordine->contratto_firmato) {
                $ultimoTipo = 'contratto_firmato';
            }

            if (!$primaAcconto && $ordine->acconto_versato) {
                $ultimoTipo = 'acconto_versato';
            }
        }

        if ($ordine->stato == 'attesa_saldo_merce') {
            $primaSaldo = $ordine->saldo_merce_ricevuto;

            $ordine->saldo_merce_ricevuto = $request->has('saldo_merce_ricevuto') ? 1 : 0;

            if (!$primaSaldo && $ordine->saldo_merce_ricevuto) {
                $ultimoTipo = 'saldo_merce_ricevuto';
            }
        }

        if ($ordine->stato == 'programmare_posa') {
    $primaPosa = $ordine->posa_effettuata;

    $ordine->posa_effettuata = $request->has('posa_effettuata') ? 1 : 0;

    if (!$primaPosa && $ordine->posa_effettuata) {
        $ultimoTipo = 'posa_effettuata';
    }
}

        if ($ordine->stato == 'concluso') {
    $primaSaldoFinale = $ordine->saldo_finale_ricevuto;

    $ordine->saldo_finale_ricevuto = $request->has('saldo_finale_ricevuto') ? 1 : 0;

    if (!$primaSaldoFinale && $ordine->saldo_finale_ricevuto) {
        $ultimoTipo = 'saldo_finale_ricevuto';
    }
}

        if ($ordine->stato == 'archiviato') {
    $ordine->archivio_saldo_ricevuto = $request->has('archivio_saldo_ricevuto') ? 1 : 0;

    if ($ordine->commessa && $ordine->commessa->pratica_enea) {
        $ordine->archivio_pratica_enea_inviata = $request->has('archivio_pratica_enea_inviata') ? 1 : 0;
    } else {
        $ordine->archivio_pratica_enea_inviata = 0;
    }
}

        $ordine->save();

        $ordine = Ordine::with('righe', 'commessa')->findOrFail($ordine->id);

        $messaggioCambioStato = $this->aggiornaStatoOrdine($ordine, $ultimoTipo, $ultimoRigaId);

        if ($messaggioCambioStato) {
            return redirect('/ordini/' . $ordine->id)
                ->with('success', $messaggioCambioStato);
        }

        return redirect('/ordini/' . $ordine->id . '#top-ordine')
            ->with('success', 'Stato ordine aggiornato correttamente.');
    }

    private function aggiornaStatoOrdine($ordine, $ultimoTipo = null, $ultimoRigaId = null)
    {
        if ($ordine->stato == 'preparazione_contratto') {
            if (
                $ordine->rilievo_effettuato &&
                $ordine->contratto_firmato &&
                $ordine->acconto_versato
            ) {
                $ordine->stato = 'in_lavorazione';
                $ordine->ultimo_avanzamento_tipo = $ultimoTipo;
                $ordine->ultimo_avanzamento_riga_id = null;
                $ordine->save();

                return 'Rilievo effettuato, contratto firmato e acconto versato. L’ordine è stato spostato in: In lavorazione.';
            }

            return null;
        }

        if ($ordine->stato == 'in_lavorazione') {
            $tuttePronte = true;

            foreach ($ordine->righe as $riga) {
                if (!$riga->inviato || !$riga->co_ricevuta || !$riga->in_produzione) {
                    $tuttePronte = false;
                    break;
                }
            }

            if ($tuttePronte) {
                $ordine->stato = 'completo_attesa_merce';
                $ordine->ultimo_avanzamento_tipo = $ultimoTipo;
                $ordine->ultimo_avanzamento_riga_id = $ultimoRigaId;
                $ordine->save();

                return 'Tutte le righe sono complete. L’ordine è stato spostato in: Completo - attesa merce.';
            }

            return null;
        }

        if ($ordine->stato == 'completo_attesa_merce') {
            $merceTuttaArrivata = true;

            foreach ($ordine->righe as $riga) {
                if (!$riga->merce_arrivata) {
                    $merceTuttaArrivata = false;
                    break;
                }
            }

            if ($merceTuttaArrivata) {
                $ordine->stato = 'attesa_saldo_merce';
                $ordine->ultimo_avanzamento_tipo = $ultimoTipo;
                $ordine->ultimo_avanzamento_riga_id = $ultimoRigaId;
                $ordine->save();

                return 'Tutta la merce è arrivata. L’ordine è stato spostato in: Attesa saldo merce.';
            }

            return null;
        }

        if ($ordine->stato == 'attesa_saldo_merce') {
            if ($ordine->saldo_merce_ricevuto) {
                $ordine->stato = 'programmare_posa';
                $ordine->ultimo_avanzamento_tipo = $ultimoTipo;
                $ordine->ultimo_avanzamento_riga_id = null;
                $ordine->save();

                return 'Saldo merce ricevuto. L’ordine è stato spostato in: Programmare posa.';
            }

            return null;
        }

        if ($ordine->stato == 'programmare_posa') {
    if ($ordine->posa_effettuata) {
        $ordine->stato = 'concluso';
        $ordine->ultimo_avanzamento_tipo = $ultimoTipo;
        $ordine->ultimo_avanzamento_riga_id = null;
        $ordine->save();

        return 'Posa programmata. L’ordine è stato spostato in: Concluso.';
    }

    return null;
}

        if ($ordine->stato == 'concluso') {
    if ($ordine->saldo_finale_ricevuto) {
        $ordine->stato = 'archiviato';
        $ordine->ultimo_avanzamento_tipo = $ultimoTipo;
        $ordine->ultimo_avanzamento_riga_id = null;
        $ordine->save();

        return 'Chiusura cantiere eseguita. L’ordine è stato spostato in: Conclusi / Archiviati.';
    }

    return null;
}

        return null;
    }

    public function tornaStatoPrecedente($id)
    {
        $ordine = Ordine::with('righe', 'commessa')->findOrFail($id);

        if ($ordine->stato == 'in_lavorazione') {

            if ($ordine->ultimo_avanzamento_tipo == 'rilievo_effettuato') {
                $ordine->rilievo_effettuato = 0;
            }

            if ($ordine->ultimo_avanzamento_tipo == 'contratto_firmato') {
                $ordine->contratto_firmato = 0;
            }

            if ($ordine->ultimo_avanzamento_tipo == 'acconto_versato') {
                $ordine->acconto_versato = 0;
            }

            $ordine->stato = 'preparazione_contratto';
            $messaggio = 'Ordine riportato in preparazione contratto. Rimossa la spunta che aveva causato l’avanzamento.';

        } elseif ($ordine->stato == 'completo_attesa_merce') {

            if ($ordine->ultimo_avanzamento_tipo == 'in_produzione' && $ordine->ultimo_avanzamento_riga_id) {
                $riga = RigaOrdine::find($ordine->ultimo_avanzamento_riga_id);

                if ($riga) {
                    $riga->in_produzione = 0;
                    $riga->save();
                }
            }

            $ordine->stato = 'in_lavorazione';
            $messaggio = 'Ordine riportato in lavorazione. Rimossa solo la spunta che aveva causato l’avanzamento.';

        } elseif ($ordine->stato == 'attesa_saldo_merce') {

            if ($ordine->ultimo_avanzamento_tipo == 'merce_arrivata' && $ordine->ultimo_avanzamento_riga_id) {
                $riga = RigaOrdine::find($ordine->ultimo_avanzamento_riga_id);

                if ($riga) {
                    $riga->merce_arrivata = 0;
                    $riga->save();
                }
            }

            $ordine->stato = 'completo_attesa_merce';
            $messaggio = 'Ordine riportato in attesa merce. Rimossa solo la spunta che aveva causato l’avanzamento.';

        } elseif ($ordine->stato == 'programmare_posa') {

            if ($ordine->ultimo_avanzamento_tipo == 'saldo_merce_ricevuto') {
                $ordine->saldo_merce_ricevuto = 0;
            }

            $ordine->stato = 'attesa_saldo_merce';
            $messaggio = 'Ordine riportato in attesa saldo merce. Rimossa la spunta saldo merce ricevuto.';

        } elseif ($ordine->stato == 'concluso') {

    if ($ordine->ultimo_avanzamento_tipo == 'posa_effettuata') {
        $ordine->posa_effettuata = 0;
    }

    $ordine->stato = 'programmare_posa';
    $messaggio = 'Ordine riportato in programmare posa. Rimossa la spunta posa programmata.';

        } elseif ($ordine->stato == 'archiviato') {

    if ($ordine->archivio_saldo_ricevuto) {
        // Era in "Archiviati" → torna a "Conclusi attesa saldo"
        $ordine->archivio_saldo_ricevuto = 0;
        $ordine->archivio_pratica_enea_inviata = 0;
        $messaggio = 'Ordine riportato in Conclusi attesa saldo.';
    } else {
        // Era in "Conclusi attesa saldo" → torna a "Posa in corso"
        $ordine->saldo_finale_ricevuto = 0;
        $ordine->invio_enea_effettuato = 0;
        $ordine->stato = 'concluso';
        $messaggio = 'Ordine riportato in Posa in corso.';
    }
    } else {
            return redirect('/ordini/' . $ordine->id)
                ->with('error', 'Questo ordine non può tornare a uno stato precedente.');
        }

        $ordine->ultimo_avanzamento_tipo = null;
        $ordine->ultimo_avanzamento_riga_id = null;
        $ordine->save();

        return redirect('/ordini/' . $ordine->id)
            ->with('success', $messaggio);
    }

    public function aggiornaDocumenti(Request $request, $id)
{
    $ordine = Ordine::findOrFail($id);

    $request->validate([
        'pdf_foglio_smaltimento' => 'nullable|mimes:pdf|max:10240',
        'pdf_contratto_posatori' => 'nullable|mimes:pdf|max:10240',
        'pdf_contratto_vendita' => 'nullable|mimes:pdf|max:10240',
    ]);

    $campi = [
        'pdf_foglio_smaltimento',
        'pdf_contratto_posatori',
        'pdf_contratto_vendita',
    ];

    foreach ($campi as $campo) {

        if ($request->hasFile($campo)) {

            if (
                $ordine->$campo &&
                Storage::disk('public')->exists($ordine->$campo)
            ) {
                Storage::disk('public')->delete($ordine->$campo);
            }

            // =====================================================
// INIZIO GENERAZIONE NOME DOCUMENTO ORDINE
// =====================================================

$cliente = strtolower(
    str_replace(
        ' ',
        '-',
        $ordine->commessa->cliente->nome . '-' .
        $ordine->commessa->cliente->cognome
    )
);

$commessa = strtolower(
    str_replace(
        ' ',
        '-',
        $ordine->commessa->titolo
    )
);

// =====================================================
// DEFINIZIONE TIPO DOCUMENTO
// =====================================================

$tipoDocumento = 'documento';

if ($campo == 'pdf_foglio_smaltimento') {
    $tipoDocumento = 'foglio-smaltimento';
}

if ($campo == 'pdf_contratto_posatori') {
    $tipoDocumento = 'contratto-posatori';
}

if ($campo == 'pdf_contratto_vendita') {
    $tipoDocumento = 'contratto-vendita';
}

// =====================================================
// GENERAZIONE NOME FILE
// =====================================================

$nomeBase =
    $ordine->numero . '-' .
    $cliente . '-' .
    $commessa . '-' .
    $tipoDocumento . '-' . time();

$nomeFile = $nomeBase . '.pdf';

$contatore = 1;

while (
    Storage::disk('public')->exists(
        'ordini_documenti/' . $nomeFile
    )
) {

    $nomeFile =
        $nomeBase . '-' .
        $contatore . '.pdf';

    $contatore++;
}

// =====================================================
// SALVATAGGIO FILE
// =====================================================

$path = $request
    ->file($campo)
    ->storeAs(
        'ordini_documenti',
        $nomeFile,
        'public'
    );

$ordine->$campo = $path;

// =====================================================
// FINE GENERAZIONE NOME DOCUMENTO ORDINE
// =====================================================
        }
    }

    $ordine->save();

    return redirect('/ordini/' . $ordine->id)
        ->with('success', 'Documenti ordine aggiornati correttamente.')
        ->with('apri_documenti', true);
}
public function eliminaDocumentoOrdine($id, $campo)
{
    $ordine = Ordine::findOrFail($id);

    $campiConsentiti = [
        'pdf_foglio_smaltimento',
        'pdf_contratto_posatori',
        'pdf_contratto_vendita',
    ];

    if (!in_array($campo, $campiConsentiti)) {
        abort(404);
    }

    if ($ordine->$campo && Storage::disk('public')->exists($ordine->$campo)) {
        Storage::disk('public')->delete($ordine->$campo);
    }

    $ordine->$campo = null;
    $ordine->save();

    return redirect('/ordini/' . $ordine->id)
        ->with('success', 'Documento eliminato correttamente.')
        ->with('apri_documenti', true);
}

public function eliminaPdfRiga($id)
{
    $riga = RigaOrdine::findOrFail($id);

    if ($riga->pdf_path && Storage::disk('public')->exists($riga->pdf_path)) {
        Storage::disk('public')->delete($riga->pdf_path);
    }

    $riga->pdf_path = null;
    $riga->save();

    return redirect('/ordini/' . $riga->ordine_id)
        ->with('success', 'PDF eliminato correttamente.');
}

    public function destroy($id)
    {
        $ordine = Ordine::with('righe')->findOrFail($id);

        foreach ($ordine->righe as $riga) {
            if ($riga->pdf_path && Storage::disk('public')->exists($riga->pdf_path)) {
                Storage::disk('public')->delete($riga->pdf_path);
            }
        }

        $ordine->righe()->delete();
        $ordine->delete();

        return redirect('/ordini/stato/preparazione_contratto')
            ->with('success', 'Ordine eliminato correttamente.');
    }
    
    public function visualizza($id)
{
    $ordine = Ordine::with(
        'commessa.cliente',
        'commessa.tipoIntervento',
        'preventivo',
        'righe.fornitore',
        'righe.servizi'
    )->findOrFail($id);

    $impostazioni = \App\Models\Impostazione::first();

    return view('ordini.visualizza', compact('ordine', 'impostazioni'));
}

public function confronto($id)
{
    $ordine = Ordine::with(
        'commessa.cliente',
        'righe.fornitore',
        'righe.servizi'
    )->findOrFail($id);

    $preventivo = Preventivo::with(
        'righeProdotti.servizi',
        'righeProdotti.fornitore'
    )->findOrFail($ordine->preventivo_id);

    $righePreventivoPerId = $preventivo->righeProdotti->keyBy('id');

    $idRigheUsate = [];
    $confronto = [];

    $totalePreventivo = 0;
    $totaleOrdine = 0;

    foreach ($ordine->righe as $rigaOrdine) {

        $totaliOrdine = $this->calcolaTotaliRigaConfronto($rigaOrdine);
        $totaleOrdine += $totaliOrdine['totale'];

        $rigaPreventivo = null;

        if ($rigaOrdine->riga_preventivo_prodotto_id) {
            $rigaPreventivo = $righePreventivoPerId->get($rigaOrdine->riga_preventivo_prodotto_id);
        }

        if ($rigaPreventivo) {

            $idRigheUsate[] = $rigaPreventivo->id;

            $totaliPreventivo = $this->calcolaTotaliRigaConfronto($rigaPreventivo);
            $totalePreventivo += $totaliPreventivo['totale'];

            $confronto[] = [
                'tipo'                  => 'confrontata',
                'descrizione'           => $rigaOrdine->descrizione,
                'fornitore'             => $rigaOrdine->fornitore ? $rigaOrdine->fornitore->ragione_sociale : '-',
                'quantita_preventivo'   => (float) ($rigaPreventivo->quantita ?? 0),
                'prodotto_preventivo'   => $totaliPreventivo['prodotto'],
                'servizi_preventivo'    => $totaliPreventivo['servizi'],
                'totale_preventivo'     => $totaliPreventivo['totale'],
                'prodotto_ordine'       => $totaliOrdine['prodotto'],
                'servizi_ordine'        => $totaliOrdine['servizi'],
                'totale_ordine'         => $totaliOrdine['totale'],
                'diff_prodotto'         => $totaliOrdine['prodotto'] - $totaliPreventivo['prodotto'],
                'diff_servizi'          => $totaliOrdine['servizi'] - $totaliPreventivo['servizi'],
                'differenza'            => $totaliOrdine['totale'] - $totaliPreventivo['totale'],
            ];

        } else {

            $confronto[] = [
                'tipo'                  => 'aggiunta',
                'descrizione'           => $rigaOrdine->descrizione,
                'fornitore'             => $rigaOrdine->fornitore ? $rigaOrdine->fornitore->ragione_sociale : '-',
                'quantita_preventivo'   => null,
                'prodotto_preventivo'   => null,
                'servizi_preventivo'    => null,
                'totale_preventivo'     => null,
                'prodotto_ordine'       => $totaliOrdine['prodotto'],
                'servizi_ordine'        => $totaliOrdine['servizi'],
                'totale_ordine'         => $totaliOrdine['totale'],
                'diff_prodotto'         => $totaliOrdine['prodotto'],
                'diff_servizi'          => $totaliOrdine['servizi'],
                'differenza'            => $totaliOrdine['totale'],
            ];
        }
    }

    foreach ($preventivo->righeProdotti as $rigaPreventivo) {

        if (in_array($rigaPreventivo->id, $idRigheUsate)) {
            continue;
        }

        $totaliPreventivo = $this->calcolaTotaliRigaConfronto($rigaPreventivo);
        $totalePreventivo += $totaliPreventivo['totale'];

        $confronto[] = [
            'tipo'                  => 'rimossa',
            'descrizione'           => $rigaPreventivo->descrizione,
            'fornitore'             => $rigaPreventivo->fornitore ? $rigaPreventivo->fornitore->ragione_sociale : '-',
            'quantita_preventivo'   => (float) ($rigaPreventivo->quantita ?? 0),
            'prodotto_preventivo'   => $totaliPreventivo['prodotto'],
            'servizi_preventivo'    => $totaliPreventivo['servizi'],
            'totale_preventivo'     => $totaliPreventivo['totale'],
            'prodotto_ordine'       => null,
            'servizi_ordine'        => null,
            'totale_ordine'         => null,
            'diff_prodotto'         => -$totaliPreventivo['prodotto'],
            'diff_servizi'          => -$totaliPreventivo['servizi'],
            'differenza'            => -$totaliPreventivo['totale'],
        ];
    }

    $differenzaTotale = $totaleOrdine - $totalePreventivo;

    return view('ordini.confronto', compact(
        'ordine',
        'preventivo',
        'confronto',
        'totalePreventivo',
        'totaleOrdine',
        'differenzaTotale'
    ));
}

private function calcolaTotaliRigaConfronto($riga)
{
    $quantita = (float) ($riga->quantita ?? 0);

    // Se quantità è 0 la riga è una variante disattivata:
    // prodotto e servizi valgono entrambi 0
    if ($quantita == 0) {
        return [
            'prodotto' => 0,
            'servizi'  => 0,
            'totale'   => 0,
        ];
    }

    $totaleProdotto = (float) ($riga->totale_cliente ?? 0);

    $totaleServizi = 0;

    foreach ($riga->servizi as $servizio) {
        $totaleServizi += (float) $servizio->prezzo_cliente * $quantita;
    }

    return [
        'prodotto' => $totaleProdotto,
        'servizi'  => $totaleServizi,
        'totale'   => $totaleProdotto + $totaleServizi,
    ];
}

public function archiviati(Request $request)
{
    $query = Ordine::with('commessa.cliente', 'commessa.tipoIntervento', 'righe')
        ->where('stato', 'archiviato')
        ->where('archivio_saldo_ricevuto', 1);

    if ($request->filled('q')) {
        $parole = explode(' ', trim($request->q));

        $query->where(function ($q) use ($parole) {
            foreach ($parole as $parola) {
                $q->where(function ($sub) use ($parola) {
                    $sub->where('numero', 'like', '%' . $parola . '%')
                        ->orWhereHas('commessa', function ($c) use ($parola) {
                            $c->where('titolo', 'like', '%' . $parola . '%')
                              ->orWhere('indirizzo_lavoro', 'like', '%' . $parola . '%')
                              ->orWhere('citta_lavoro', 'like', '%' . $parola . '%');
                        })
                        ->orWhereHas('commessa.cliente', function ($c) use ($parola) {
                            $c->where('nome', 'like', '%' . $parola . '%')
                              ->orWhere('cognome', 'like', '%' . $parola . '%');
                        });
                });
            }
        });
    }

    $ordini = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();
    $stato = 'archiviato';

    return view('ordini.archiviati', compact('ordini', 'stato'));
}

public function copertina($id)
{
    $ordine = Ordine::with(
        'commessa.cliente',
        'commessa.tipoIntervento',
        'righe.fornitore'
    )->findOrFail($id);

    return view('ordini.copertina', compact('ordine'));
}

public function toggleDocumentiStampati($id)
{
    $ordine = Ordine::findOrFail($id);
    $ordine->documenti_stampati = !$ordine->documenti_stampati;
    $ordine->save();

    return redirect()->back()
        ->with('success', 'Flag stampa documentazione aggiornato.');
}

public function toggleRichiestoSal($id)
{
    $ordine = Ordine::findOrFail($id);
    $ordine->richiesto_sal = !$ordine->richiesto_sal;
    $ordine->save();

    return redirect()->back()
        ->with('success', 'Flag richiesto SAL aggiornato.');
}

public function risolviMancanza($id)
{
    $riga = RigaOrdine::findOrFail($id);
    $ordine = Ordine::findOrFail($riga->ordine_id);

    if ($ordine->stato != 'attesa_saldo_merce') {
        return redirect('/ordini/' . $ordine->id)
            ->with('error', 'La mancanza si gestisce solo in Saldo a merce pronta.');
    }

    $riga->merce_parziale = 0;
    $riga->note_merce = null;
    $riga->save();

    return redirect('/ordini/' . $ordine->id)
        ->with('success', 'Mancanza segnata come arrivata.');
}

}