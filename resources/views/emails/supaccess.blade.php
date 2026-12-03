@php
    // Couleurs des blocs d'information (alerte, badge, recommandation IA).
    $tons = [
        'blue'   => ['bg' => '#e4eeff', 'bord' => '#bcd3f7', 'txt' => '#0f4db0'],
        'green'  => ['bg' => '#e3f6ec', 'bord' => '#9bdcb9', 'txt' => '#0b6b40'],
        'red'    => ['bg' => '#fdecee', 'bord' => '#f4b4bb', 'txt' => '#a8182a'],
        'amber'  => ['bg' => '#fff0d4', 'bord' => '#f0cf8f', 'txt' => '#8a5200'],
        'purple' => ['bg' => '#f0e8ff', 'bord' => '#cdb4fb', 'txt' => '#5b21c9'],
        'gold'   => ['bg' => '#fff5d1', 'bord' => '#ecd070', 'txt' => '#7a5f00'],
    ];
    $logo = isset($message)
        ? $message->embed(public_path('brand/logo-complet-fond-clair.png'))
        : url('/brand/logo-complet-fond-clair.png');
    $police = "'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $c['objet'] ?? 'SupAccess' }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $theme['fond'] }};font-family:{!! $police !!};color:#0e1b3d;-webkit-text-size-adjust:100%">

{{-- Texte d'aperçu affiché par la boîte de réception, invisible dans le mail --}}
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:{{ $theme['fond'] }};font-size:1px;line-height:1px">
    {{ $c['preheader'] ?? ($c['titre'] ?? '') }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $theme['fond'] }}">
<tr><td align="center" style="padding:28px 12px">

    <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:20px;overflow:hidden;border:1px solid {{ $theme['ligne'] }}">

        {{-- Logo --}}
        <tr><td style="padding:18px 28px;background:#ffffff;border-bottom:1px solid #e2e8f4">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%"><tr>
                <td align="left"><img src="{{ $logo }}" alt="SupAccess, SUPDECO Dakar" height="42" style="display:block;height:42px;width:auto;border:0;font-size:18px;font-weight:700;color:#0b2f78"></td>
                <td align="right" style="font-size:12px;font-weight:700;color:{{ $theme['accent'] }}">
                    <span style="display:inline-block;padding:5px 12px;border-radius:999px;background:{{ $theme['pastille_bg'] }};color:{{ $theme['pastille_txt'] }}">{{ $theme['espace'] }}</span>
                </td>
            </tr></table>
        </td></tr>

        {{-- Bandeau aux couleurs du portail de connexion du rôle --}}
        <tr><td style="padding:34px 28px 32px;background-color:{{ $theme['bande_1'] }};background-image:linear-gradient(160deg,{{ $theme['bande_1'] }} 0%,{{ $theme['bande_2'] }} 100%);border-bottom:4px solid #f6c21c">
            @if(!empty($c['etiquette']))
                <div style="margin:0 0 12px;font-size:12px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#f6c21c">{{ $c['etiquette'] }}</div>
            @endif
            <h1 style="margin:0;font-size:27px;line-height:1.2;font-weight:800;letter-spacing:-.02em;color:#ffffff">{{ $c['titre'] ?? '' }}</h1>
            @if(!empty($c['badge']))
                @php $b = $tons[$c['badge']['ton'] ?? 'blue']; @endphp
                <div style="margin-top:16px"><span style="display:inline-block;padding:6px 14px;border-radius:999px;font-size:13px;font-weight:800;background:{{ $b['bg'] }};color:{{ $b['txt'] }}">{{ $c['badge']['texte'] }}</span></div>
            @endif
        </td></tr>

        {{-- Corps --}}
        <tr><td style="padding:30px 28px 8px">
            <p style="margin:0 0 14px;font-size:16px;font-weight:700;color:#0e1b3d">Bonjour {{ $nom }},</p>
            @foreach((array) ($c['intro'] ?? []) as $p)
                <p style="margin:0 0 14px;font-size:15px;line-height:1.65;color:#2a3757">{{ $p }}</p>
            @endforeach
        </td></tr>

        {{-- Code de vérification (double authentification) --}}
        @if(!empty($c['code']))
            <tr><td align="center" style="padding:6px 28px 14px">
                <div style="display:inline-block;padding:16px 28px;background:#f0e8ff;border:2px dashed #8b5cf6;border-radius:14px;font-family:'Courier New',monospace;font-size:36px;font-weight:800;letter-spacing:.3em;color:#2b1670">{{ $c['code'] }}</div>
            </td></tr>
        @endif

        {{-- Alerte --}}
        @if(!empty($c['alerte']))
            @php $a = $tons[$c['alerte']['ton'] ?? 'blue']; @endphp
            <tr><td style="padding:6px 28px 6px">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $a['bg'] }};border:1px solid {{ $a['bord'] }};border-left:5px solid {{ $a['txt'] }};border-radius:12px">
                    <tr><td style="padding:16px 18px">
                        @if(!empty($c['alerte']['titre']))
                            <div style="margin:0 0 6px;font-size:15px;font-weight:800;color:{{ $a['txt'] }}">{{ $c['alerte']['titre'] }}</div>
                        @endif
                        <div style="font-size:14px;line-height:1.6;color:#2a3757">{{ $c['alerte']['texte'] }}</div>
                    </td></tr>
                </table>
            </td></tr>
        @endif

        {{-- Recommandation de l'IA (mail du gestionnaire) --}}
        @if(!empty($c['ia']))
            @php $i = $tons[$c['ia']['ton'] ?? 'blue']; @endphp
            <tr><td style="padding:14px 28px 6px">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $i['bg'] }};border:1px dashed {{ $i['txt'] }};border-radius:14px">
                    <tr><td style="padding:18px 20px">
                        <div style="margin:0 0 4px;font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:{{ $i['txt'] }}">Recommandation de l'IA</div>
                        <div style="margin:0 0 10px;font-size:20px;font-weight:800;color:#0e1b3d">{{ $c['ia']['libelle'] }}</div>
                        <div style="font-size:14px;line-height:1.65;color:#2a3757">{{ $c['ia']['contenu'] }}</div>
                        @if(!empty($c['ia']['alternative']))
                            <div style="margin-top:12px;padding:10px 12px;background:#ffffff;border-radius:10px;font-size:14px;color:#2a3757">
                                <b style="color:{{ $i['txt'] }}">Alternative suggérée :</b> {{ $c['ia']['alternative'] }}
                            </div>
                        @endif
                        @if(!empty($c['ia']['analyse']))
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin-top:12px">
                                @foreach($c['ia']['analyse'] as $l)
                                    <tr>
                                        <td valign="top" style="padding:5px 12px 5px 0;font-size:13px;color:#5d6c8c;width:55%">{{ $l[0] }}</td>
                                        <td valign="top" style="padding:5px 0;font-size:13px;font-weight:700;color:#0e1b3d">{{ $l[1] }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                        <div style="margin-top:12px;font-size:12px;color:#5d6c8c">L'IA recommande, c'est vous qui décidez.</div>
                    </td></tr>
                </table>
            </td></tr>
        @endif

        {{-- Sections : détails, étapes, listes --}}
        @foreach(($c['sections'] ?? []) as $s)
            <tr><td style="padding:18px 28px 4px">
                <div style="margin:0 0 10px;padding-bottom:8px;border-bottom:2px solid {{ $theme['accent'] }};font-size:13px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:{{ $theme['accent'] }}">{{ $s['titre'] }}</div>

                @if(($s['type'] ?? 'lignes') === 'lignes')
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%">
                        @foreach($s['lignes'] as $idx => $l)
                            <tr style="background:{{ $idx % 2 === 0 ? '#f7f9fe' : '#ffffff' }}">
                                <td valign="top" style="padding:10px 12px;width:38%;font-size:13.5px;color:#5d6c8c">{{ $l[0] }}</td>
                                <td valign="top" style="padding:10px 12px;font-size:14px;font-weight:700;color:#0e1b3d">@if(! empty($l[2]) && is_file($l[2]))<img src="{{ $message->embed($l[2]) }}" alt="" width="44" height="44" style="display:inline-block;vertical-align:middle;margin:0 10px 0 0;width:44px;height:44px;border-radius:8px;border:1px solid #e2e8f4;background:#ffffff;object-fit:contain">@endif<span style="vertical-align:middle">{{ $l[1] }}</span></td>
                            </tr>
                        @endforeach
                    </table>
                @elseif($s['type'] === 'etapes')
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%">
                        @foreach($s['etapes'] as $n => $e)
                            <tr>
                                <td valign="top" style="padding:8px 12px 8px 0;width:36px">
                                    <div style="width:28px;height:28px;line-height:28px;border-radius:50%;background:{{ $theme['accent'] }};color:#ffffff;text-align:center;font-size:13px;font-weight:800">{{ $n + 1 }}</div>
                                </td>
                                <td valign="top" style="padding:8px 0;font-size:14px;line-height:1.6;color:#2a3757">
                                    <b style="color:#0e1b3d">{{ $e[0] }}</b>@if(!empty($e[1]))<br>{{ $e[1] }}@endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                @else
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%">
                        @foreach($s['puces'] as $pt)
                            <tr>
                                <td valign="top" style="padding:6px 10px 6px 0;width:16px;color:{{ $theme['accent'] }};font-size:16px;line-height:1.5">&bull;</td>
                                <td valign="top" style="padding:6px 0;font-size:14px;line-height:1.6;color:#2a3757">{{ $pt }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </td></tr>
        @endforeach

        {{-- Bouton --}}
        @if(!empty($c['cta']))
            <tr><td align="left" style="padding:26px 28px 10px">
                <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                    <td align="center" bgcolor="{{ $theme['bouton'] }}" style="border-radius:12px;background-color:{{ $theme['bouton'] }};background-image:linear-gradient(180deg,{{ $theme['bouton_haut'] }},{{ $theme['bouton'] }})">
                        <a href="{{ $c['cta']['url'] }}" style="display:inline-block;padding:14px 26px;font-size:15px;font-weight:800;color:#ffffff;text-decoration:none;border-radius:12px">{{ $c['cta']['texte'] }} &rarr;</a>
                    </td>
                </tr></table>
                <p style="margin:12px 0 0;font-size:12px;line-height:1.5;color:#7a88a6">Le bouton ne fonctionne pas ? Copiez ce lien dans votre navigateur :<br><span style="color:{{ $theme['accent'] }};word-break:break-all">{{ $c['cta']['url'] }}</span></p>
            </td></tr>
        @endif

        @if(!empty($c['note']))
            <tr><td style="padding:18px 28px 0">
                <div style="padding:12px 14px;background:#f7f9fe;border-radius:10px;font-size:13px;line-height:1.6;color:#5d6c8c">{{ $c['note'] }}</div>
            </td></tr>
        @endif

        <tr><td style="padding:26px 28px 0"><div style="height:1px;background:#e2e8f4;line-height:1px;font-size:1px">&nbsp;</div></td></tr>

        {{-- Pied de page --}}
        <tr><td style="padding:18px 28px 26px">
            <div style="font-size:13px;font-weight:800;color:#0e1b3d">SupAccess</div>
            <div style="margin-top:2px;font-size:12px;line-height:1.6;color:#7a88a6">
                Gestion des équipements partagés &mdash; SUPDECO Dakar.<br>
                Vous recevez ce message parce que vous avez un compte {{ $theme['role_libelle'] }} sur SupAccess.
                Merci de ne pas répondre à cet e-mail : il est envoyé automatiquement.
            </div>
        </td></tr>
    </table>

    <div style="max-width:600px;margin:14px auto 0;font-size:11px;color:#8a96b0;text-align:center">&copy; {{ date('Y') }} SupAccess &middot; SUPDECO Dakar</div>

</td></tr>
</table>
</body>
</html>
