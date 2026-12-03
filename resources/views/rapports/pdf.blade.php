<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Rapport SupAccess du {{ $r['du'] }} au {{ $r['au'] }}</title>
<style>
    @page { margin: 22mm 16mm 18mm 16mm; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10.5px; color: #0e1b3d; margin: 0; }
    h1 { font-size: 21px; margin: 0 0 2px; color: #0c2152; }
    h2 { font-size: 13px; margin: 22px 0 7px; color: #1565d8; border-bottom: 2px solid #f6c21c; padding-bottom: 4px; }
    .muted { color: #5d6c8c; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #0c2152; color: #fff; text-align: left; padding: 6px 7px; font-size: 9.5px; }
    td { padding: 6px 7px; border-bottom: 1px solid #e2e8f4; vertical-align: middle; }
    tr:nth-child(even) td { background: #f5f8ff; }
    .kpi td { border: 0; background: #f5f8ff !important; padding: 10px 12px; width: 25%; }
    .kpi b { display: block; font-size: 20px; color: #0c2152; }
    .barre { background: #e8eefb; height: 8px; width: 100%; }
    .barre div { height: 8px; background: #1565d8; }
    .barre.rouge div { background: #e5283b; }
    .num { text-align: right; }
    .barre-impression { background: #fff8dc; border: 1px solid #f0d97a; padding: 10px 14px; margin-bottom: 16px; }
    @media print { .barre-impression { display: none; } }
</style>
</head>
<body>
@if($impression)
    <div class="barre-impression">
        Pour obtenir un PDF : <b>Imprimer</b> puis choisir « Enregistrer au format PDF ».
        <button onclick="window.print()" style="margin-left:10px">Imprimer / Enregistrer en PDF</button>
    </div>
@endif

<h1>Rapport d'utilisation SupAccess</h1>
<div class="muted">Du {{ \Carbon\Carbon::parse($r['du'])->format('d/m/Y') }} au {{ \Carbon\Carbon::parse($r['au'])->format('d/m/Y') }} ({{ $r['jours'] }} jour(s)) — édité le {{ now()->format('d/m/Y à H:i') }}</div>

<h2>Vue d'ensemble</h2>
<table class="kpi"><tr>
    <td><b>{{ $r['resume']['demandes'] }}</b>demandes</td>
    <td><b>{{ $r['resume']['acceptees'] }}</b>acceptées ({{ $r['resume']['taux_acceptation'] }} %)</td>
    <td><b>{{ $r['resume']['refusees'] }}</b>refusées</td>
    <td><b>{{ $r['retards']['taux_retard'] }} %</b>de retours en retard ({{ $r['retards']['retards'] }} sur {{ $r['retards']['retours'] }})</td>
</tr></table>

<h2>Utilisation par équipement</h2>
<table>
    <tr><th>Équipement</th><th>Catégorie</th><th class="num">Réservations</th><th class="num">Jours réservés</th><th style="width:28%">Taux d'utilisation</th></tr>
    @forelse(array_slice($r['equipements'], 0, 15) as $e)
        <tr>
            <td><b>{{ $e['nom'] }}</b></td><td>{{ $e['categorie'] }}</td><td class="num">{{ $e['reservations'] }}</td><td class="num">{{ $e['jours_reserves'] }}</td>
            <td><div class="barre {{ $e['taux_utilisation'] >= 70 ? 'rouge' : '' }}"><div style="width: {{ max(1, $e['taux_utilisation']) }}%"></div></div>{{ $e['taux_utilisation'] }} %</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">Aucune donnée sur la période.</td></tr>
    @endforelse
</table>

<h2>Taux de retard par équipement</h2>
<table>
    <tr><th>Équipement</th><th class="num">Retours</th><th class="num">En retard</th><th style="width:34%">Taux de retard</th></tr>
    @forelse($r['retards']['equipements'] as $e)
        <tr>
            <td><b>{{ $e['nom'] }}</b></td><td class="num">{{ $e['retours'] }}</td><td class="num">{{ $e['retards'] }}</td>
            <td><div class="barre rouge"><div style="width: {{ max(1, $e['taux_retard']) }}%"></div></div>{{ $e['taux_retard'] }} %</td>
        </tr>
    @empty
        <tr><td colspan="4" class="muted">Aucun retour sur la période.</td></tr>
    @endforelse
</table>

<h2>Évolution sur la période</h2>
<table>
    <tr><th>À partir du</th><th class="num">Réservations</th><th class="num">Retours</th><th class="num">En retard</th><th style="width:30%">Taux de retard</th></tr>
    @foreach($r['retards']['tendance'] as $t)
        <tr>
            <td>{{ $t['label'] }}</td><td class="num">{{ $t['reservations'] }}</td><td class="num">{{ $t['retours'] }}</td><td class="num">{{ $t['retards'] }}</td>
            <td><div class="barre rouge"><div style="width: {{ max(1, $t['taux_retard']) }}%"></div></div>{{ $t['taux_retard'] }} %</td>
        </tr>
    @endforeach
</table>

<h2>Par catégorie</h2>
<table>
    <tr><th>Catégorie</th><th class="num">Jours réservés</th><th style="width:40%">Taux d'utilisation</th></tr>
    @foreach($r['categories'] as $c)
        <tr><td><b>{{ $c['nom'] }}</b></td><td class="num">{{ $c['jours_reserves'] }}</td><td><div class="barre"><div style="width: {{ max(1, $c['taux_utilisation']) }}%"></div></div>{{ $c['taux_utilisation'] }} %</td></tr>
    @endforeach
</table>

<h2>Par service</h2>
<table>
    <tr><th>Service</th><th class="num">Réservations</th><th class="num">Jours réservés</th></tr>
    @forelse($r['services'] as $s)
        <tr><td><b>{{ $s['nom'] }}</b></td><td class="num">{{ $s['reservations'] }}</td><td class="num">{{ $s['jours_reserves'] }}</td></tr>
    @empty
        <tr><td colspan="3" class="muted">Aucune réservation sur la période.</td></tr>
    @endforelse
</table>

<h2>État du matériel au retour et prolongations</h2>
<table>
    <tr><th>Bon état</th><th>Abîmé</th><th>En panne</th><th>Prolongations demandées</th><th>Prolongations acceptées</th></tr>
    <tr><td>{{ $r['etats_retour']['BON'] }}</td><td>{{ $r['etats_retour']['ABIME'] }}</td><td>{{ $r['etats_retour']['EN_PANNE'] }}</td><td>{{ $r['prolongations']['demandees'] }}</td><td>{{ $r['prolongations']['acceptees'] }}</td></tr>
</table>

@if($impression)<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });</script>@endif
</body>
</html>
