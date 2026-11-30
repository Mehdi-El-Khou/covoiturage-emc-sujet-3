@echo off
cd /d "%~dp0"

echo.
echo  Covoiturage EMC — demarrage rapide
echo  ----------------------------------
echo  Utilisez toujours ce script (routeur + OPcache + assets compiles).
echo.

for /f "tokens=5" %%p in ('netstat -ano ^| findstr ":8000" ^| findstr "LISTENING"') do (
  echo  Port 8000 occupe — arret du processus %%p ...
  taskkill /F /PID %%p >nul 2>&1
)

REM Service de prix (IA) : facultatif. S'il n'est pas lance, l'appli propose une estimation au kilometre.
for /f "tokens=5" %%p in ('netstat -ano ^| findstr ":5001" ^| findstr "LISTENING"') do (
  taskkill /F /PID %%p >nul 2>&1
)
if exist "ml\models\price_model.joblib" (
  where python >nul 2>&1
  if not errorlevel 1 (
    echo  Service de prix IA: http://127.0.0.1:5001
    start "EMC - service de prix" /min python ml\serve.py
  ) else (
    echo  Python introuvable: estimation au kilometre utilisee a la place du modele.
  )
) else (
  echo  Modele absent ^(python ml\train.py^): estimation au kilometre utilisee.
)

if not exist "public\assets\manifest.json" (
  echo  Compilation des assets...
  php bin\console asset-map:compile
)

echo  Preparation du cache...
php bin\console cache:warmup --no-optional-warmers >nul 2>&1

echo  Serveur: http://127.0.0.1:8000
echo  Compte demo: passager@demo.ma / demo1234
echo  Ctrl+C pour arreter.
echo.

REM OPcache en CLI : le serveur integre PHP est beaucoup plus rapide avec.
php -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.memory_consumption=128 -d opcache.interned_strings_buffer=16 -d opcache.max_accelerated_files=20000 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=2 -S 127.0.0.1:8000 -t public bin\dev-router.php
