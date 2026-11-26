#!/bin/sh
cd "$(dirname "$0")" || exit 1
python3 app.py --admin
printf '\nAppuie sur Entrée pour fermer.\n'
read -r fin
