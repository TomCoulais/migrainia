#!/usr/bin/env bash
# Construit l'APK Android de Migrainia : ./build-apk.sh
# Résultat : mobile/migrainia.apk (APK de debug, installable à la main sur le téléphone).
# L'adresse du serveur par défaut est dans src/sync.js (DEFAULT_SERVER) ; elle se change aussi dans l'app.
set -euo pipefail
cd "$(dirname "$0")"

export JAVA_HOME="${JAVA_HOME:-$HOME/.local/share/jdk-21}"
export ANDROID_HOME="${ANDROID_HOME:-$HOME/Android/Sdk}"
export PATH="$JAVA_HOME/bin:$PATH"

npx vitest run                 # la logique hors-ligne (CSV, synchro) doit passer
npm run build                  # écran hors-ligne : src/ → www/
npx cap sync android
(cd android && ./gradlew --no-daemon assembleDebug)

cp android/app/build/outputs/apk/debug/app-debug.apk migrainia.apk
echo "APK prêt : $(pwd)/migrainia.apk"
