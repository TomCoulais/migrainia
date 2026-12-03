#!/usr/bin/env bash
# Copie les listes de symptômes / déclencheurs de config/migrainia.php dans l'app mobile
# (utilisées hors-ligne avant la première synchro). Lancé automatiquement par build-apk.sh.
set -euo pipefail
cd "$(dirname "$0")/.."
php -r 'function env($k, $d = null) { return $d; }
$c = require "config/migrainia.php";
echo json_encode(["symptoms" => $c["symptoms"], "triggers" => $c["triggers"]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";' > mobile/src/options.default.json
echo "Listes copiées dans mobile/src/options.default.json"
