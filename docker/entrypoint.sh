#!/bin/bash
set -euo pipefail

echo "[entrypoint] Attente de MySQL…"
for i in $(seq 1 60); do
  if php -r '
    try {
      $u = getenv("DATABASE_URL") ?: "";
      if (!preg_match("#mysql://([^:]+):([^@]*)@([^:]+):(\d+)/([^?]+)#", $u, $m)) exit(1);
      new PDO("mysql:host={$m[3]};port={$m[4]};dbname={$m[5]}", $m[1], $m[2]);
      exit(0);
    } catch (Throwable $e) { exit(1); }
  '; then
    break
  fi
  sleep 2
done

php bin/console doctrine:database:create --if-not-exists --no-interaction || true
php bin/console doctrine:migrations:migrate --no-interaction

# Fixtures une seule fois (table users vide).
USER_COUNT=$(php -r '
  try {
    $u = getenv("DATABASE_URL") ?: "";
    if (!preg_match("#mysql://([^:]+):([^@]*)@([^:]+):(\d+)/([^?]+)#", $u, $m)) { echo 1; exit; }
    $pdo = new PDO("mysql:host={$m[3]};port={$m[4]};dbname={$m[5]}", $m[1], $m[2]);
    echo (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
  } catch (Throwable $e) { echo 1; }
')
if [[ "$USER_COUNT" == "0" ]]; then
  echo "[entrypoint] Chargement des fixtures de démonstration…"
  php bin/console doctrine:fixtures:load --no-interaction || echo "[entrypoint] Fixtures ignorées (erreur)."
fi

php bin/console cache:clear --no-warmup || true
php bin/console cache:warmup || true
# Le conteneur tourne en www-data : le cache (/tmp, Kernel::getCacheDir) lui appartient déjà.

echo "[entrypoint] Apache prêt sur le port 8080."
exec "$@"
