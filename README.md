# Migrainia

Application de suivi des migraines : **un chronomètre démarre au début d'une crise ; à l'arrêt, la migraine (début, fin, durée, intensité) rejoint un calendrier**, avec statistiques et rapport PDF pour le médecin.

- **Serveur** : Laravel 12 + Livewire 4 (Blade), Tailwind v4, SQLite, API Sanctum.
- **App Android** (`mobile/`) : Capacitor. Le chrono fonctionne **hors-ligne** et enregistre les migraines dans un CSV privé du téléphone, synchronisé automatiquement avec le serveur quand le téléphone est sur le réseau de la maison. Le serveur n'est jamais exposé sur Internet.

> Migrainia ne pose aucun diagnostic et ne remplace pas un avis médical.

## Démarrer en local

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed      # compte démo : demo@migrainia.test / password
composer run dev                # http://localhost:8000
```

## Tests

```bash
php artisan test                # serveur (Pest)
./vendor/bin/pint               # style PHP
cd mobile && npm test           # logique hors-ligne de l'app (Vitest)
```

## App Android

Prérequis : Java 21 (`JAVA_HOME`) et le SDK Android (`ANDROID_HOME`, plateforme 37).

```bash
cd mobile && npm install && ./build-apk.sh   # → mobile/migrainia.apk
```

## Serveur

- Installation (une fois, avec sudo) : `deploy/install-server.sh` → application dans `/srv/migrainia`, service systemd `migrainia` sur le port 8080.
- Mises à jour : `./deploy/deploy.sh`.
