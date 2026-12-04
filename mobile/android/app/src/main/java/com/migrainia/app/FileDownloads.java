package com.migrainia.app;

import android.app.Activity;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.database.Cursor;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.webkit.CookieManager;
import android.webkit.DownloadListener;
import android.webkit.URLUtil;
import android.widget.Toast;
import androidx.core.content.ContextCompat;
import java.util.HashMap;
import java.util.Map;

/**
 * Téléchargements lancés depuis les pages du serveur (rapport PDF pour le médecin, export JSON).
 *
 * La WebView d'Android ne sait pas télécharger un fichier toute seule : sans ce code, toucher
 * « Rapport PDF » ne fait rien. On confie donc le fichier au gestionnaire de téléchargements
 * du téléphone (notification + dossier Téléchargements), avec le cookie de session de la page
 * pour rester connecté, puis on ouvre le fichier dès qu'il est arrivé.
 */
final class FileDownloads implements DownloadListener {

    private final Activity activity;
    private final DownloadManager manager;
    /** Téléchargements lancés par l'app : identifiant → nom du fichier. */
    private final Map<Long, String> pending = new HashMap<>();
    private boolean registered = false;

    private final BroadcastReceiver completed = new BroadcastReceiver() {
        @Override
        public void onReceive(Context context, Intent intent) {
            long id = intent.getLongExtra(DownloadManager.EXTRA_DOWNLOAD_ID, -1);
            String name = pending.remove(id);
            if (name != null) {
                open(id, name);
            }
        }
    };

    FileDownloads(Activity activity) {
        this.activity = activity;
        this.manager = activity.getSystemService(DownloadManager.class);
    }

    void register() {
        if (registered) return;
        // Diffusion envoyée par le gestionnaire de téléchargements (une autre app système) : "exported".
        // On ne réagit qu'aux identifiants lancés par l'app, vérifiés ensuite auprès du gestionnaire.
        ContextCompat.registerReceiver(
            activity,
            completed,
            new IntentFilter(DownloadManager.ACTION_DOWNLOAD_COMPLETE),
            ContextCompat.RECEIVER_EXPORTED
        );
        registered = true;
    }

    void unregister() {
        if (!registered) return;
        activity.unregisterReceiver(completed);
        registered = false;
    }

    @Override
    public void onDownloadStart(String url, String userAgent, String contentDisposition, String mimeType, long contentLength) {
        if (manager == null || !URLUtil.isNetworkUrl(url)) {
            toast("Ce fichier ne peut pas être téléchargé.");
            return;
        }

        String name = URLUtil.guessFileName(url, contentDisposition, mimeType);
        try {
            DownloadManager.Request request = new DownloadManager.Request(Uri.parse(url))
                .setMimeType(mimeType)
                .setTitle(name)
                .setDescription("Migrainia")
                .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);

            // Même session que la page affichée (les exports demandent d'être connecté).
            String cookies = CookieManager.getInstance().getCookie(url);
            if (cookies != null) request.addRequestHeader("Cookie", cookies);
            if (userAgent != null) request.addRequestHeader("User-Agent", userAgent);

            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                // Android 10+ : dossier Téléchargements public, sans permission.
                request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
            } else {
                // Android 8-9 : dossier de l'app (le dossier public demanderait une permission de stockage).
                request.setDestinationInExternalFilesDir(activity, Environment.DIRECTORY_DOWNLOADS, name);
            }

            pending.put(manager.enqueue(request), name);
            toast("Téléchargement de " + name + "…");
        } catch (RuntimeException e) {
            // Stockage indisponible, adresse refusée… : on le dit plutôt que de ne rien faire.
            toast("Le téléchargement n’a pas pu démarrer.");
        }
    }

    /** Fichier arrivé : on l'ouvre (lecteur PDF du téléphone), sinon on dit où il est. */
    private void open(long id, String name) {
        try (Cursor cursor = manager.query(new DownloadManager.Query().setFilterById(id))) {
            if (cursor == null || !cursor.moveToFirst()) return;
            int status = cursor.getInt(cursor.getColumnIndexOrThrow(DownloadManager.COLUMN_STATUS));
            if (status != DownloadManager.STATUS_SUCCESSFUL) {
                toast("Le téléchargement a échoué. Êtes-vous sur le Wi-Fi de la maison ?");
                return;
            }
        }

        Uri uri = manager.getUriForDownloadedFile(id);
        if (uri == null) return;
        Intent view = new Intent(Intent.ACTION_VIEW)
            .setDataAndType(uri, manager.getMimeTypeForDownloadedFile(id))
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION | Intent.FLAG_ACTIVITY_NEW_TASK);
        try {
            activity.startActivity(view);
        } catch (ActivityNotFoundException e) {
            toast(name + " est dans Téléchargements.");
        }
    }

    private void toast(String message) {
        Toast.makeText(activity, message, Toast.LENGTH_LONG).show();
    }
}
