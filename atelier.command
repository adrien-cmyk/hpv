#!/bin/bash
# Lance l'Atelier (CMS) en local sur le site HPV.
# Double-clic depuis le Finder, ou ./atelier.command dans le Terminal.
# Puis : modifier dans le navigateur → Enregistrer → commit + push dans GitHub Desktop.
cd "$(dirname "$0")" || exit 1
PORT="${PORT:-8484}"

if ! command -v php >/dev/null 2>&1; then
  echo "PHP n'est pas installé. Installez-le avec : brew install php"; read -r; exit 1
fi
if ! php -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);'; then
  echo "L'Atelier demande PHP 8.4 ou plus (installé : $(php -r 'echo PHP_VERSION;'))."
  echo "Mettez-le à jour avec : brew upgrade php"; read -r; exit 1
fi

echo "Atelier HPV → http://localhost:$PORT/atelier/   (Ctrl+C pour arrêter)"
( sleep 1; open "http://localhost:$PORT/atelier/" 2>/dev/null ) &
exec php -S "localhost:$PORT" atelier/router.php
