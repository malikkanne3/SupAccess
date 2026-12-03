<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/** Génère la paire de clés VAPID qui identifie le serveur auprès des services de notification des navigateurs. */
class PushGenererCles extends Command
{
    protected $signature = 'push:cles';

    protected $description = 'Génère les clés VAPID des notifications push (à copier dans le fichier .env)';

    public function handle(): int
    {
        $cles = VAPID::createVapidKeys();
        $this->line('Ajoutez ces lignes dans votre fichier .env :');
        $this->newLine();
        $this->line('PUSH_VAPID_PUBLIC_KEY='.$cles['publicKey']);
        $this->line('PUSH_VAPID_PRIVATE_KEY='.$cles['privateKey']);
        $this->line('PUSH_VAPID_SUBJECT=mailto:admin@supdeco.sn');
        $this->newLine();
        $this->warn('La clé privée est secrète. Si vous changez de clés, les utilisateurs devront réactiver les notifications.');

        return self::SUCCESS;
    }
}
