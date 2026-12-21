@include('partials.menu')

<h1>Impostazioni assistenza</h1>

@if(session('success'))
    <p style="color:green;">{{ session('success') }}</p>
@endif

@if($errors->any())
    <div style="color:red;">
        @foreach($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<form method="POST" action="/impostazioni/assistenza">
    @csrf

    <p>
        Tariffa oraria manodopera (€ per ora, per ogni operaio)<br>
        <input type="number" name="tariffa_oraria" step="0.01" min="0" value="{{ $impostazioni->tariffa_oraria }}" required>
    </p>

    <p style="max-width:600px; color:#555;">
        La tariffa viene copiata su ogni uscita nel momento in cui la crei.
        Se la cambi qui, le uscite già registrate mantengono la tariffa di allora
        (puoi comunque correggerla a mano sulla singola uscita).
    </p>

    <p>
        Ricarico predefinito su ricambi e materiali (%)<br>
        <input type="number" name="ricarico_ricambi" step="0.01" min="0" value="{{ $impostazioni->ricarico_ricambi }}" required>
    </p>

    <p style="max-width:600px; color:#555;">
        Viene proposto ogni volta che aggiungi un ricambio o un materiale.
        Su ogni riga lo puoi cambiare (es. 50% oppure 60%).
    </p>

    <button type="submit">Salva</button>
</form>

<br>

<div style="margin-top:20px;">
    <a href="/impostazioni" class="btn btn-azione">
        ← Torna alle impostazioni
    </a>
</div>
