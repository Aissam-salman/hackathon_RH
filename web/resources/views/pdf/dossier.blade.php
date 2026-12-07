<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $content['dossier']['template'] }} — {{ $dossier->reference }}</title>
    <style>
        * { box-sizing: border-box; }
        @page { margin: 14mm 13mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; color: #282933; font-size: 9.5pt; line-height: 1.4; margin: 0; }
        header { background: #282933; border-bottom: 5px solid #ffea27; color: #fff; padding: 14px 18px; border-radius: 6px; }
        header table { width: 100%; border-collapse: collapse; }
        header td { vertical-align: middle; }
        header img { height: 34px; }
        header .kind { font-size: 8pt; letter-spacing: .2em; text-transform: uppercase; color: #ffea27; font-weight: 600; text-align: right; }
        h1 { font-size: 17pt; margin: 22px 0 4px; }
        .meta { color: #646d70; font-size: 9pt; margin-bottom: 18px; }
        .meta span + span::before { content: " · "; }
        h2 { font-size: 10.5pt; text-transform: uppercase; letter-spacing: .08em; margin: 16px 0 6px; padding-bottom: 4px; border-bottom: 2px solid #ffea27; }
        table { width: 100%; border-collapse: collapse; }
        .answers td { padding: 4px 8px; border-bottom: 1px solid #e3e5e8; vertical-align: top; }
        .answers td.label { width: 38%; color: #646d70; }
        .answers td.value { font-weight: 500; }
        .answers .text { white-space: pre-line; }
        .signer-note { display: block; font-size: 8pt; font-style: italic; color: #646d70; font-weight: 400; }
        .grid th, .grid td { border: 1px solid #d5d8dc; padding: 4px 6px; font-size: 9pt; text-align: left; }
        .grid th { background: #f0f0f0; }
        .signatures th, .signatures td { border: 1px solid #d5d8dc; padding: 7px 8px; font-size: 9.5pt; text-align: left; vertical-align: top; }
        .signatures th { background: #282933; color: #fff; font-weight: 600; }
        .ok { color: #067647; font-weight: 600; }
        .ko { color: #b42318; font-weight: 600; }
        .proof { margin-top: 22px; padding: 12px 14px; background: #f4f5f6; border-left: 4px solid #282933; font-size: 8.5pt; color: #3a3c47; page-break-inside: avoid; }
        .proof code { font-family: 'DejaVu Sans Mono', monospace; font-size: 8pt; word-break: break-all; }
        tr, .section { page-break-inside: avoid; }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td><img src="{{ $logo }}" alt="Stelogy" style="height: 30px"></td>
                <td class="kind">Document signé<br>{{ $dossier->reference }}</td>
            </tr>
        </table>
    </header>

    <h1>{{ $content['schema']['title'] }}</h1>
    <div class="meta">
        <span>Rempli par {{ $content['dossier']['requester']['name'] }}</span>
        @if ($dossier->employee)<span>Concerne {{ $dossier->employee->name }}</span>@endif
        @if ($content['dossier']['submitted_at'])<span>Soumis le {{ \Carbon\Carbon::parse($content['dossier']['submitted_at'])->timezone('Europe/Paris')->locale('fr')->isoFormat('LL [à] HH:mm') }}</span>@endif
        <span>Modèle « {{ $content['dossier']['template'] }} », version {{ $content['dossier']['template_version'] }}</span>
    </div>

    @foreach ($sections as $section)
        <div class="section">
            <h2>{{ $section['title'] }}</h2>
            <table class="answers">
                @foreach ($section['rows'] as $row)
                    <tr>
                        <td class="label">{{ $row['field']['label'] }}</td>
                        <td class="value">
                            @if ($row['field']['type'] === 'table' && is_array($row['value']))
                                <table class="grid">
                                    <tr>
                                        @if (! empty($row['field']['rows']))<th></th>@endif
                                        @foreach ($row['field']['columns'] as $column)<th>{{ $column['label'] }}</th>@endforeach
                                    </tr>
                                    @foreach ($row['value'] as $i => $line)
                                        <tr>
                                            @if (! empty($row['field']['rows']))<th>{{ $row['field']['rows'][$i] ?? '' }}</th>@endif
                                            @foreach ($row['field']['columns'] as $column)
                                                <td>{{ \App\Pdf\ValueFormatter::format($column + ['type' => 'text'], $line[$column['id']] ?? null) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </table>
                            @else
                                <span class="text">{{ $row['text'] }}</span>
                            @endif
                            @if ($row['signer'])<span class="signer-note">complété par {{ $row['signer'] }} à la signature</span>@endif
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach

    <div class="section">
        <h2>Signatures</h2>
        <table class="signatures">
            <tr><th>Étape</th><th>Signataire</th><th>Décision</th><th>Date</th></tr>
            @foreach ($steps as $step)
                <tr>
                    <td>{{ $step->position }}. {{ $step->role_label }}</td>
                    <td>{{ $step->signer_name }}<br><span style="color:#646d70;font-size:8.5pt">{{ $step->signer_email }}</span></td>
                    <td class="{{ $step->status === $signed ? 'ok' : 'ko' }}">
                        {{ $step->status === $signed ? ($step->kind->value === 'approval' ? 'Validé' : 'Signé') : ucfirst($step->status->value) }}
                    </td>
                    <td>{{ $step->decided_at?->timezone('Europe/Paris')->locale('fr')->isoFormat('LL [à] HH:mm') ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
    </div>

    <div class="proof">
        <strong>Attestation.</strong>
        Le contenu ci-dessus est la version validée par {{ $content['validation']['validator']['name'] }}
        le {{ \Carbon\Carbon::parse($content['validation']['validated_at'])->timezone('Europe/Paris')->locale('fr')->isoFormat('LL [à] HH:mm') }},
        figée avant la première signature ; chaque signataire a signé cette même version, au moyen d'un lien personnel à usage unique
        (ou, pour la personne ayant rempli et validé le formulaire, au moment de sa soumission).
        Contrôle d'intégrité au moment de l'export : <strong class="{{ $intact ? 'ok' : 'ko' }}">{{ $intact ? 'document intact' : 'document modifié' }}</strong>.<br>
        Empreinte SHA-256 de la version signée : <code>{{ $snapshot->sha256 }}</code><br>
        Document généré le {{ now()->timezone('Europe/Paris')->locale('fr')->isoFormat('LL [à] HH:mm') }}. Les pièces jointes sont conservées séparément dans le dossier.
    </div>
</body>
</html>
