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

HOST=127.0.0.1
URL="http://$HOST:$PORT/atelier/"
if lsof -nP -iTCP:"$PORT" -sTCP:LISTEN >/dev/null 2>&1; then
  echo "Le port $PORT est déjà utilisé (l'Atelier tourne peut-être déjà) : $URL"
  echo "Sinon, relancez avec un autre port :  PORT=8585 ./atelier.command"
  open "$URL" 2>/dev/null; exit 0
fi

echo "Atelier HPV → $URL   (laissez cette fenêtre ouverte · Ctrl+C pour arrêter)"
# On ouvre le navigateur seulement quand le serveur répond vraiment.
( for _ in $(seq 1 40); do
    curl -s -o /dev/null "$URL" && { open "$URL"; exit 0; }
    sleep 0.25
  done
  echo "Le serveur ne répond pas : voir le message d'erreur ci-dessus." ) &
exec php -S "$HOST:$PORT" atelier/router.php
