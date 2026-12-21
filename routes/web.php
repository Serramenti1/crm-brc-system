<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CommessaController;
use App\Http\Controllers\PreventivoController;
use App\Http\Controllers\RigaPreventivoProdottoController;
use App\Http\Controllers\RigaPreventivoServizioController;
use App\Http\Controllers\ProdottoFornitoreController;
use App\Http\Controllers\FornitoreController;
use App\Http\Controllers\OrdineController;
use App\Http\Controllers\ImpostazioneController;
use App\Models\Ordine;
use App\Http\Controllers\RigaOrdineController;
use App\Http\Controllers\RigaOrdineServizioController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ImportaClientiController;
use App\Http\Controllers\InterventoAssistenzaController;
use App\Http\Controllers\RigaDettaglioOrdineController;

Route::get('/', function () {
    $conteggiOrdini = [
        'in_lavorazione' => Ordine::where('stato', 'in_lavorazione')->count(),
        'completo_attesa_merce' => Ordine::where('stato', 'completo_attesa_merce')->count(),
        'attesa_saldo_merce' => Ordine::where('stato', 'attesa_saldo_merce')->count(),
        'programmare_posa' => Ordine::where('stato', 'programmare_posa')->count(),
    ];

    return view('dashboard', compact('conteggiOrdini'));
});

Route::get('/clienti/scegli-tipo', [ClienteController::class, 'sceglitipo'])->name('clienti.sceglitipo');
Route::get('/clienti/create-privato', [ClienteController::class, 'createPrivato'])->name('clienti.createPrivato');
Route::get('/clienti/create-azienda', [ClienteController::class, 'createAzienda'])->name('clienti.createAzienda');
Route::resource('clienti', ClienteController::class);
Route::resource('commesse', CommessaController::class);
Route::get('/preventivi/{id}/visualizza', [PreventivoController::class, 'visualizza']);
Route::resource('preventivi', PreventivoController::class);
Route::resource('righe-preventivo-prodotti', RigaPreventivoProdottoController::class);
Route::post('/preventivi/{id}/clona', [PreventivoController::class, 'clona']);
Route::post('/preventivi/{id}/aggiorna-descrizione', [PreventivoController::class, 'aggiornaDescrizione']);
Route::post('/righe-preventivo-prodotti/{id}/sposta', [RigaPreventivoProdottoController::class, 'sposta'])->name('righe-preventivo-prodotti.sposta');
Route::resource('prodotti-fornitore', ProdottoFornitoreController::class);
Route::resource('fornitori', FornitoreController::class);

Route::get('/ordini', [OrdineController::class, 'index']);
Route::get('/ordini-completi', [OrdineController::class, 'completi']);
Route::get('/ordini/archiviati', [OrdineController::class, 'archiviati']);
Route::get('/ordini/stato/{stato}', [OrdineController::class, 'perStato'])->name('ordini.perStato');
Route::get('/ordini/{id}/visualizza', [OrdineController::class, 'visualizza']);
Route::get('/ordini/{id}/copertina', [OrdineController::class, 'copertina']);
Route::get('/ordini/{id}/confronto-preventivo', [OrdineController::class, 'confronto']);
Route::get('/ordini/{id}', [OrdineController::class, 'show']);
Route::delete('/ordini/{id}', [OrdineController::class, 'destroy']);
Route::post('/ordini/{id}/toggle-documenti-stampati', [OrdineController::class, 'toggleDocumentiStampati']);

Route::post('/preventivi/{id}/crea-ordine', [OrdineController::class, 'creaDaPreventivo']);
Route::post('/righe-ordine/{id}/aggiorna', [OrdineController::class, 'aggiornaRiga']);
Route::post('/righe-ordine/{id}/elimina-pdf', [OrdineController::class, 'eliminaPdfRiga']);
Route::post('/righe-ordine/{id}/mancanza-risolta', [OrdineController::class, 'risolviMancanza']);
Route::post('/righe-ordine-prodotto/{id}/sposta', [RigaOrdineController::class, 'sposta']);
Route::post('/righe-ordine-prodotto/{rigaOrdineId}/dettaglio/crea', [RigaDettaglioOrdineController::class, 'creaTabella']);
Route::put('/righe-dettaglio-ordine/{id}', [RigaDettaglioOrdineController::class, 'aggiornaRiga']);
Route::post('/righe-ordine-prodotto/{rigaOrdineId}/dettaglio/aggiungi-riga', [RigaDettaglioOrdineController::class, 'aggiungiRiga']);
Route::delete('/righe-dettaglio-ordine/{id}', [RigaDettaglioOrdineController::class, 'eliminaRiga']);

Route::post('/ordini/{id}/documenti', [OrdineController::class, 'aggiornaDocumenti']);
Route::post('/ordini/{id}/documenti/elimina/{campo}', [OrdineController::class, 'eliminaDocumentoOrdine']);
Route::post('/ordini/{id}/toggle-richiesto-sal', [OrdineController::class, 'toggleRichiestoSal']);
Route::post('/preventivi/{id}/aggiungi-riga-prodotto', [PreventivoController::class, 'aggiungiRigaProdotto']);

Route::post('/righe-prodotti/{riga_prodotto_id}/servizi', [RigaPreventivoServizioController::class, 'store']);
Route::post('/ordini/{id}/aggiorna-stato-avanzato', [OrdineController::class, 'aggiornaStatoAvanzato'])
    ->name('ordini.aggiornaStatoAvanzato');

Route::put('/servizi-riga/{id}', [RigaPreventivoServizioController::class, 'update']);
Route::delete('/servizi-riga/{id}', [RigaPreventivoServizioController::class, 'destroy']);

// =====================================================
// IMPORTAZIONE CLIENTI DA EXCEL
// =====================================================
Route::get('/impostazioni/importa-clienti', [ImportaClientiController::class, 'index']);
Route::post('/impostazioni/importa-clienti/anteprima', [ImportaClientiController::class, 'anteprima']);
Route::post('/impostazioni/importa-clienti/importa', [ImportaClientiController::class, 'importa']);

Route::get('/impostazioni', [ImpostazioneController::class, 'index']);
Route::get('/impostazioni/iva', [ImpostazioneController::class, 'iva']);
Route::post('/impostazioni/iva', [ImpostazioneController::class, 'storeIva']);
Route::put('/impostazioni/iva/{id}', [ImpostazioneController::class, 'updateIva']);

Route::get('/impostazioni/detrazioni', [ImpostazioneController::class, 'detrazioni']);
Route::post('/impostazioni/detrazioni', [ImpostazioneController::class, 'storeDetrazione']);
Route::put('/impostazioni/detrazioni/{id}', [ImpostazioneController::class, 'updateDetrazione']);

Route::get('/impostazioni/servizi', [ImpostazioneController::class, 'servizi']);
Route::post('/impostazioni/servizi', [ImpostazioneController::class, 'storeServizio']);
Route::put('/impostazioni/servizi/{id}', [ImpostazioneController::class, 'updateServizio']);
Route::post('/ordini/{id}/stato-precedente', [OrdineController::class, 'tornaStatoPrecedente'])
    ->name('ordini.tornaStatoPrecedente');
Route::put('/righe-ordine-prodotto/{id}', [RigaOrdineController::class, 'update']);
Route::delete('/righe-ordine-prodotto/{id}', [RigaOrdineController::class, 'destroy']);
Route::post('/ordini/{ordineId}/righe-prodotti', [RigaOrdineController::class, 'store']);

Route::post('/righe-ordine/{rigaOrdineId}/servizi', [RigaOrdineServizioController::class, 'store']);
Route::put('/servizi-riga-ordine/{id}', [RigaOrdineServizioController::class, 'update']);
Route::delete('/servizi-riga-ordine/{id}', [RigaOrdineServizioController::class, 'destroy']);   
Route::get('/impostazioni/tipi-intervento', [ImpostazioneController::class, 'tipiIntervento']);
Route::post('/impostazioni/tipi-intervento', [ImpostazioneController::class, 'storeTipoIntervento']);
Route::put('/impostazioni/tipi-intervento/{id}', [ImpostazioneController::class, 'updateTipoIntervento']);

Route::get('/impostazioni/backup', [BackupController::class, 'index']);
Route::post('/impostazioni/backup/crea', [BackupController::class, 'creaBackupCompleto']);
Route::get('/impostazioni/margini', [ImpostazioneController::class, 'margini']);
Route::post('/impostazioni/margini', [ImpostazioneController::class, 'updateMargini']);
// =====================================================
// ASSISTENZA
// =====================================================
Route::get('/ordini/{id}/righe-assistenza', [InterventoAssistenzaController::class, 'righeOrdine'])->whereNumber('id');
Route::post('/ordini/{id}/assistenza', [InterventoAssistenzaController::class, 'store'])->whereNumber('id');

Route::get('/assistenza', [InterventoAssistenzaController::class, 'index']);
Route::get('/assistenza/stato/{stato}', [InterventoAssistenzaController::class, 'index']);
Route::get('/assistenza/{id}', [InterventoAssistenzaController::class, 'show'])->whereNumber('id');


Route::post('/assistenza/{id}/rivedi-ricambi', [InterventoAssistenzaController::class, 'rivediRicambi'])->whereNumber('id');
Route::post('/assistenza/{id}/uscite', [InterventoAssistenzaController::class, 'aggiungiUscita'])->whereNumber('id');

Route::post('/assistenza/uscite/{uscitaId}/elimina', [InterventoAssistenzaController::class, 'eliminaUscita'])->whereNumber('uscitaId');
Route::post('/assistenza/{id}/pagamento', [InterventoAssistenzaController::class, 'pagamento'])->whereNumber('id');
Route::post('/assistenza/{id}/riapri', [InterventoAssistenzaController::class, 'riapri'])->whereNumber('id');
Route::delete('/assistenza/{id}', [InterventoAssistenzaController::class, 'destroy'])->whereNumber('id');
Route::post('/assistenza/uscite/{uscitaId}/salva', [InterventoAssistenzaController::class, 'salvaUscita'])->whereNumber('uscitaId');
Route::post('/assistenza/uscite/{uscitaId}/elimina-pdf', [InterventoAssistenzaController::class, 'eliminaPdfUscita'])->whereNumber('uscitaId');
Route::post('/assistenza/uscite/{uscitaId}/materiali', [InterventoAssistenzaController::class, 'aggiungiMateriale'])->whereNumber('uscitaId');
Route::post('/assistenza/materiali/{id}/elimina', [InterventoAssistenzaController::class, 'eliminaMateriale'])->whereNumber('id');

Route::get('/impostazioni/assistenza', [InterventoAssistenzaController::class, 'impostazioni']);
Route::post('/impostazioni/assistenza', [InterventoAssistenzaController::class, 'salvaImpostazioni']);
Route::post('/assistenza/{id}/ricambi', [InterventoAssistenzaController::class, 'aggiungiRicambio'])->whereNumber('id');
Route::post('/assistenza/{id}/ricambi-salva', [InterventoAssistenzaController::class, 'salvaRicambi'])->whereNumber('id');
Route::post('/assistenza/{id}/nessun-ricambio', [InterventoAssistenzaController::class, 'nessunRicambio'])->whereNumber('id');
Route::post('/assistenza/ricambi/{ricambioId}/elimina', [InterventoAssistenzaController::class, 'eliminaRicambio'])->whereNumber('ricambioId');
Route::get('/assistenza/cliente/{id}/commesse', [InterventoAssistenzaController::class, 'commesseCliente'])->whereNumber('id');
Route::post('/assistenza', [InterventoAssistenzaController::class, 'storeDaCommessa']);