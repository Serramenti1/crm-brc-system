{{-- ===================================================== --}}
{{-- MODALE: CREA INTERVENTO ASSISTENZA --}}
{{-- Incluso nella lista Archiviati: @include('assistenza._modale_crea') --}}
{{-- ===================================================== --}}

<div id="modalAssistenza"
     style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">

    <div style="background:#fff; border-radius:10px; padding:20px 24px; width:560px; max-width:94vw; max-height:90vh; overflow:auto;">

        <h2 style="margin-top:0;">Nuovo intervento assistenza</h2>
        <div id="assistenzaTitolo" style="color:#555; margin-bottom:12px;"></div>

        @if($errors->any())
            <div style="background:#f8d7da; color:#721c24; padding:8px 12px; border-radius:6px; margin-bottom:10px;">
                @foreach($errors->all() as $e)
                    <div>{{ $e }}</div>
                @endforeach
            </div>
        @endif

        <form id="formAssistenza" method="POST" action="" onsubmit="return controllaAssistenza()">
            @csrf

            <label><strong>Problema segnalato</strong></label><br>
            <textarea name="descrizione" rows="3" maxlength="2000" required
                      style="width:100%;" placeholder="Es. la finestra del bagno non chiude bene"></textarea>

                        <div style="margin-top:12px;">
                <strong>Garanzia</strong>
                <div style="display:flex; gap:24px; margin-top:6px;">
                                        <label style="display:inline-flex; align-items:center; gap:6px; width:auto; margin:0; font-weight:normal; cursor:pointer;">
                        <input type="radio" name="in_garanzia" value="0" checked style="width:auto; margin:0;">
                        A pagamento
                    </label>
                    <label style="display:inline-flex; align-items:center; gap:6px; width:auto; margin:0; font-weight:normal; cursor:pointer;">
                        <input type="radio" name="in_garanzia" value="1" style="width:auto; margin:0;">
                        In garanzia
                    </label>
                </div>
            </div>
            <div style="margin-top:12px;">
                <strong>A quali prodotti si riferisce?</strong>
                <div id="assistenzaRighe" style="margin-top:6px; max-height:240px; overflow:auto;">
                    Caricamento...
                </div>
            </div>

            <div style="margin-top:16px; text-align:right;">
                <button type="button" class="btn" onclick="chiudiAssistenza()">Annulla</button>
                <button type="submit" class="btn btn-azione">Crea ticket</button>
            </div>
        </form>
    </div>
</div>

<script>
function apriAssistenza(ordineId, numeroOrdine) {
    let modale = document.getElementById('modalAssistenza');
    let form = document.getElementById('formAssistenza');
    let contenitore = document.getElementById('assistenzaRighe');

    form.action = '/ordini/' + ordineId + '/assistenza';
    document.getElementById('assistenzaTitolo').textContent = 'Ordine ' + numeroOrdine;
    contenitore.textContent = 'Caricamento...';
    modale.style.display = 'flex';

    fetch('/ordini/' + ordineId + '/righe-assistenza', { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (righe) {
            contenitore.textContent = '';

            if (!righe.length) {
                contenitore.textContent = 'Questo ordine non ha righe prodotto.';
                return;
            }

            righe.forEach(function (riga) {
                                let label = document.createElement('label');
                label.style.display = 'flex';
                label.style.alignItems = 'center';
                label.style.gap = '8px';
                label.style.padding = '4px 0';
                label.style.width = 'auto';
                label.style.fontWeight = 'normal';
                label.style.cursor = 'pointer';

                let chk = document.createElement('input');
                chk.type = 'checkbox';
                chk.name = 'righe[]';
                chk.value = riga.id;
                chk.style.width = 'auto';
                chk.style.margin = '0';

                let testo = ' ' + riga.descrizione;
                if (riga.quantita) {
                    testo += ' (q.tà ' + parseFloat(riga.quantita) + ')';
                }
                if (riga.fornitore) {
                    testo += ' - ' + riga.fornitore;
                }

                label.appendChild(chk);
                label.appendChild(document.createTextNode(testo));
                contenitore.appendChild(label);
            });
        })
        .catch(function () {
            contenitore.textContent = 'Errore nel caricamento dei prodotti.';
        });
}

function chiudiAssistenza() {
    document.getElementById('modalAssistenza').style.display = 'none';
}

function controllaAssistenza() {
    let selezionati = document.querySelectorAll('#assistenzaRighe input[type="checkbox"]:checked');

    if (selezionati.length === 0) {
        alert('Seleziona almeno un prodotto.');
        return false;
    }

    return true;
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        chiudiAssistenza();
    }
});
</script>
