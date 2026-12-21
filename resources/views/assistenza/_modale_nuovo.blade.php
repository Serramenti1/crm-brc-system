{{-- ===================================================== --}}
{{-- MODALE: NUOVO TICKET DALLA PAGINA ASSISTENZA --}}
{{-- Cliente -> Commessa -> (prodotti dell'ordine oppure testo libero) --}}
{{-- ===================================================== --}}

<div id="modalNuovoTicket"
     style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">

    <div style="background:#fff; border-radius:10px; padding:20px 24px; width:900px; max-width:96vw; min-height:80vh; max-height:95vh; font-size:16px; overflow:auto;">

        <h2 style="margin-top:0;">Nuovo ticket di assistenza</h2>

        @if($errors->any())
            <div style="background:#f8d7da; color:#721c24; padding:8px 12px; border-radius:6px; margin-bottom:10px;">
                @foreach($errors->all() as $e)
                    <div>{{ $e }}</div>
                @endforeach
            </div>
        @endif

        <form id="formNuovoTicket" method="POST" action="/assistenza" onsubmit="return controllaNuovoTicket()">
            @csrf
            <input type="hidden" name="commessa_id" id="nt_commessa_id">
            <input type="hidden" name="ordine_id" id="nt_ordine_id">

            {{-- 1. CLIENTE --}}
            <div style="margin-bottom:12px; position:relative;">
                <div style="font-weight:bold; margin-bottom:4px;">1. Cliente</div>
                <input type="text" id="nt_cliente_cerca" autocomplete="off" style="width:100%; font-size:16px; padding:8px 10px;"
                       placeholder="Cerca per cognome o nome..."
                       oninput="ntCercaCliente()" onfocus="ntCercaCliente()">
                <div id="nt_cliente_lista" style="display:none; position:absolute; left:0; right:0; z-index:5; background:#fff; border:1px solid #ccc; border-radius:6px; max-height:420px; overflow:auto; font-size:16px; box-shadow:0 4px 10px rgba(0,0,0,.15);"></div>
            </div>

            {{-- 2. COMMESSA --}}
            <div id="nt_box_commessa" style="margin-bottom:12px; display:none; position:relative;">
                <div style="font-weight:bold; margin-bottom:4px;">2. Commessa</div>
                <input type="text" id="nt_commessa_cerca" autocomplete="off" style="width:100%; font-size:16px; padding:8px 10px;"
                       placeholder="Cerca per titolo, indirizzo o numero..."
                       oninput="ntCercaCommessa()" onfocus="ntCercaCommessa()">
                <div id="nt_commessa_lista" style="display:none; position:absolute; left:0; right:0; z-index:5; background:#fff; border:1px solid #ccc; border-radius:6px; max-height:420px; overflow:auto; font-size:16px; box-shadow:0 4px 10px rgba(0,0,0,.15);"></div>
            </div>

            {{-- 3. PRODOTTI --}}
            <div id="nt_box_prodotti" style="margin-bottom:12px; display:none;">
                <div style="font-weight:bold; margin-bottom:4px;">3. Prodotti interessati</div>

                <div id="nt_box_ordine" style="display:none;">
                    <div id="nt_scelta_ordine" style="margin-bottom:6px;"></div>
                    <div id="nt_righe" style="max-height:200px; overflow:auto;"></div>
                </div>

                <div id="nt_box_testo" style="display:none;">
                    <div style="color:#555; margin-bottom:4px;">Questa commessa non ha un ordine archiviato: scrivi a mano i prodotti.</div>
                    <textarea name="prodotti_testo" id="nt_testo" rows="2" maxlength="1000"
                              style="width:100%;" placeholder="Es. finestra cucina, portoncino ingresso"></textarea>
                </div>
            </div>

            {{-- 4. PROBLEMA E GARANZIA --}}
            <div id="nt_box_problema" style="display:none;">
                <div style="font-weight:bold; margin-bottom:4px;">4. Problema segnalato</div>
                <textarea name="descrizione" rows="3" maxlength="2000" required
                          style="width:100%;" placeholder="Es. la finestra del bagno non chiude bene"></textarea>

                <div style="margin-top:12px;">
                    <div style="font-weight:bold; margin-bottom:4px;">Garanzia</div>
                    <label style="display:inline-flex; align-items:center; gap:6px; width:auto; margin:0 14px 0 0; font-weight:normal;">
                        <input type="radio" name="in_garanzia" value="0" checked style="width:auto; margin:0;"> A pagamento
                    </label>
                    <label style="display:inline-flex; align-items:center; gap:6px; width:auto; margin:0; font-weight:normal;">
                        <input type="radio" name="in_garanzia" value="1" style="width:auto; margin:0;"> In garanzia
                    </label>
                </div>
            </div>

            <div style="margin-top:16px; text-align:right;">
                <button type="button" class="btn" style="width:auto; white-space:nowrap; background:#6c757d; color:#fff;"
                        onclick="chiudiNuovoTicket()">Annulla</button>
                <button type="submit" id="nt_salva" class="btn btn-azione" style="width:auto; white-space:nowrap; display:none;">Crea ticket</button>
            </div>
        </form>
    </div>
</div>

<script>
let ntCommesse = [];

function apriNuovoTicket() {
    document.getElementById('modalNuovoTicket').style.display = 'flex';
}

function chiudiNuovoTicket() {
    document.getElementById('modalNuovoTicket').style.display = 'none';
}

function ntNascondi(ids) {
    ids.forEach(function (id) { document.getElementById(id).style.display = 'none'; });
}

const ntClienti = @json($clienti->map(fn ($c) => ['id' => $c->id, 'nome' => trim($c->cognome . ' ' . $c->nome)])->values());

// Mostra sotto il campo l'elenco filtrato; items = [{label, value}]
function ntMostraLista(boxId, items, alClick, vuoto) {
    let box = document.getElementById(boxId);
    box.textContent = '';

    if (!items.length) {
        let n = document.createElement('div');
        n.style.cssText = 'padding:8px 10px; color:#777;';
        n.textContent = vuoto;
        box.appendChild(n);
    }

    items.slice(0, 50).forEach(function (it) {
        let d = document.createElement('div');
        d.style.cssText = 'padding:10px 12px; cursor:pointer; border-bottom:1px solid #eee;';
        d.textContent = it.label;
        d.onmouseover = function () { d.style.background = '#eef3ff'; };
        d.onmouseout = function () { d.style.background = ''; };
        d.onmousedown = function (e) { e.preventDefault(); alClick(it); box.style.display = 'none'; };
        box.appendChild(d);
    });

    box.style.display = 'block';
}

function ntNorm(t) { return (t || '').toLowerCase(); }

function ntCercaCliente() {
    let q = ntNorm(document.getElementById('nt_cliente_cerca').value).trim();

    // se si modifica il testo, la scelta precedente non vale più
    ntNascondi(['nt_box_commessa', 'nt_box_prodotti', 'nt_box_problema', 'nt_salva']);
    document.getElementById('nt_commessa_id').value = '';
    document.getElementById('nt_ordine_id').value = '';

    let trovati = ntClienti
        .filter(function (c) { return ntNorm(c.nome).indexOf(q) !== -1; })
        .map(function (c) { return { label: c.nome, value: c.id }; });

    ntMostraLista('nt_cliente_lista', trovati, function (it) {
        document.getElementById('nt_cliente_cerca').value = it.label;
        caricaCommesseTicket(it.value);
    }, 'Nessun cliente trovato');
}

function caricaCommesseTicket(clienteId) {
    ntNascondi(['nt_box_commessa', 'nt_box_prodotti', 'nt_box_problema', 'nt_salva']);
    document.getElementById('nt_commessa_id').value = '';
    document.getElementById('nt_ordine_id').value = '';
    document.getElementById('nt_commessa_cerca').value = '';

    fetch('/assistenza/cliente/' + clienteId + '/commesse', { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (commesse) {
            ntCommesse = commesse;
            document.getElementById('nt_box_commessa').style.display = 'block';
            document.getElementById('nt_commessa_cerca').focus();
        });
}

function ntEtichettaCommessa(c) {
    return '#' + c.id + (c.titolo ? ' ' + c.titolo : '') + (c.indirizzo ? ' (' + c.indirizzo + ')' : '')
        + (c.ordini.length ? ' - con ordine' : ' - senza ordine');
}

function ntCercaCommessa() {
    let q = ntNorm(document.getElementById('nt_commessa_cerca').value).trim();

    ntNascondi(['nt_box_prodotti', 'nt_box_ordine', 'nt_box_testo', 'nt_box_problema', 'nt_salva']);
    document.getElementById('nt_commessa_id').value = '';
    document.getElementById('nt_ordine_id').value = '';

    let trovate = ntCommesse
        .filter(function (c) { return ntNorm(ntEtichettaCommessa(c)).indexOf(q) !== -1; })
        .map(function (c) { return { label: ntEtichettaCommessa(c), value: c.id }; });

    ntMostraLista('nt_commessa_lista', trovate, function (it) {
        document.getElementById('nt_commessa_cerca').value = it.label;
        scegliCommessaTicket(it.value);
    }, ntCommesse.length ? 'Nessuna commessa trovata' : 'Questo cliente non ha commesse');
}

// chiude gli elenchi cliccando fuori
document.addEventListener('click', function (e) {
    ['nt_cliente', 'nt_commessa'].forEach(function (p) {
        let campo = document.getElementById(p + '_cerca');
        let lista = document.getElementById(p + '_lista');
        if (campo && lista && e.target !== campo) { lista.style.display = 'none'; }
    });
});

function scegliCommessaTicket(commessaId) {
    ntNascondi(['nt_box_prodotti', 'nt_box_ordine', 'nt_box_testo', 'nt_box_problema', 'nt_salva']);
    document.getElementById('nt_commessa_id').value = commessaId;
    document.getElementById('nt_ordine_id').value = '';

    if (!commessaId) { return; }

    let commessa = ntCommesse.find(function (c) { return String(c.id) === String(commessaId); });
    if (!commessa) { return; }

    document.getElementById('nt_box_prodotti').style.display = 'block';

    if (commessa.ordini.length) {
        document.getElementById('nt_box_ordine').style.display = 'block';
        document.getElementById('nt_testo').disabled = true;
        mostraOrdiniTicket(commessa);
    } else {
        document.getElementById('nt_box_testo').style.display = 'block';
        document.getElementById('nt_testo').disabled = false;
    }

    document.getElementById('nt_box_problema').style.display = 'block';
    document.getElementById('nt_salva').style.display = 'inline-block';
}

function mostraOrdiniTicket(commessa) {
    let scelta = document.getElementById('nt_scelta_ordine');
    scelta.textContent = '';

    if (commessa.ordini.length > 1) {
        let sel = document.createElement('select');
        sel.style.width = '100%';
        commessa.ordini.forEach(function (o) {
            let opt = document.createElement('option');
            opt.value = o.id;
            opt.textContent = 'Ordine ' + o.numero;
            sel.appendChild(opt);
        });
        sel.onchange = function () { mostraRigheTicket(commessa, sel.value); };
        scelta.appendChild(sel);
    } else {
        scelta.textContent = 'Ordine ' + commessa.ordini[0].numero;
    }

    mostraRigheTicket(commessa, commessa.ordini[0].id);
}

function mostraRigheTicket(commessa, ordineId) {
    document.getElementById('nt_ordine_id').value = ordineId;

    let ordine = commessa.ordini.find(function (o) { return String(o.id) === String(ordineId); });
    let box = document.getElementById('nt_righe');
    box.textContent = '';

    if (!ordine || !ordine.righe.length) {
        box.textContent = 'Questo ordine non ha righe prodotto.';
        return;
    }

    ordine.righe.forEach(function (riga) {
        let label = document.createElement('label');
        label.style.cssText = 'display:flex; align-items:center; gap:8px; width:auto; margin:0; padding:4px 0; font-weight:normal;';

        let cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.name = 'righe[]';
        cb.value = riga.id;
        cb.style.cssText = 'width:auto; margin:0;';

        label.appendChild(cb);
        label.appendChild(document.createTextNode(riga.descrizione + (riga.quantita ? ' (q.tà ' + riga.quantita + ')' : '')));
        box.appendChild(label);
    });
}

function controllaNuovoTicket() {
    if (!document.getElementById('nt_commessa_id').value) {
        alert('Seleziona cliente e commessa.');
        return false;
    }

    if (document.getElementById('nt_ordine_id').value) {
        if (!document.querySelector('#nt_righe input[type=checkbox]:checked')) {
            alert('Seleziona almeno un prodotto.');
            return false;
        }
    } else if (!document.getElementById('nt_testo').value.trim()) {
        alert('Scrivi a quali prodotti si riferisce il ticket.');
        return false;
    }

    return true;
}

@if($errors->any() || session('error'))
    apriNuovoTicket();
@endif
</script>
