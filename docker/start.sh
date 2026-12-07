#!/bin/sh
# Démarrage sur Render : prépare Laravel, migre la base, lance le planificateur puis Apache.
set -e
export PORT="${PORT:-10000}"
cd /var/www/html

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

artisan() { runuser -u www-data -- php artisan "$@"; }

# Lien public/storage -> storage/app/public (créé en root : le dossier public n'est pas modifiable par www-data)
ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage
artisan config:cache
artisan route:cache
artisan view:cache
artisan migrate --force

# Données de démonstration (comptes admin/gestionnaire/demandeur + équipements) : RUN_SEED_DEMO=true et DEMO_PASSWORD.
# Sans effet si des comptes existent déjà. Sinon : seul le premier administrateur (ADMIN_EMAIL, ADMIN_PASSWORD, RUN_SEED_ADMIN=true).
if [ "$RUN_SEED_DEMO" = "true" ]; then
    artisan db:seed --force
elif [ "$RUN_SEED_ADMIN" = "true" ]; then
    artisan db:seed --class=AdminInitialSeeder --force
fi

# Tâches planifiées (clôture automatique, rappels, liste d'attente) : remplace le cron
runuser -u www-data -- php artisan schedule:work >/proc/1/fd/1 2>&1 &

exec apache2-foreground
