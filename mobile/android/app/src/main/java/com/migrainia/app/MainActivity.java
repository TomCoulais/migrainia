package com.migrainia.app;

import android.os.Bundle;
import androidx.activity.EdgeToEdge;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {

    private FileDownloads downloads;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);

        // Rapport PDF / export JSON des pages du serveur : la WebView ne télécharge pas seule.
        if (bridge != null) {
            downloads = new FileDownloads(this);
            downloads.register();
            bridge.getWebView().setDownloadListener(downloads);
        }
    }

    @Override
    public void onDestroy() {
        if (downloads != null) downloads.unregister();
        super.onDestroy();
    }
}
